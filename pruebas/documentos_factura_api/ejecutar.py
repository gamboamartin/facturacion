#!/usr/bin/env python3
"""Comprueba las rutas API con MySQL local, archivos ficticios y envío simulado."""
import hashlib
import json
import os
from pathlib import Path
import runpy
import socket
import subprocess
import tempfile
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
ROOT = BASE.parents[1]
BUSQUEDA = BASE.parent / 'busqueda_facturas_api'
LABORATORIO = runpy.run_path(str(BUSQUEDA / 'ejecutar.py'))
RUTA = '/api/v1/facturas'


def pdf_sintetico():
    """Genera una página mínima con tabla de referencias y EOF válidos."""
    objetos = [
        b'<< /Type /Catalog /Pages 2 0 R >>',
        b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> >>',
    ]
    pdf = bytearray(b'%PDF-1.4\n')
    offsets = [0]
    for numero, objeto in enumerate(objetos, 1):
        offsets.append(len(pdf))
        pdf.extend(f'{numero} 0 obj\n'.encode() + objeto + b'\nendobj\n')
    xref = len(pdf)
    pdf.extend(f'xref\n0 {len(offsets)}\n0000000000 65535 f \n'.encode())
    for offset in offsets[1:]:
        pdf.extend(f'{offset:010} 00000 n \n'.encode())
    pdf.extend(f'trailer\n<< /Size {len(offsets)} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode())
    return bytes(pdf)


def xml_sintetico(uuid):
    timbre = f'<cfdi:Complemento><tfd:TimbreFiscalDigital UUID="{uuid}"/></cfdi:Complemento>' if uuid else ''
    return (f'<?xml version="1.0" encoding="UTF-8"?>\n'
            f'<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" '
            f'xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital">{timbre}</cfdi:Comprobante>\n').encode()


def prueba_http(origen, carpeta, consulta_sql):
    peticiones = 0

    def pide(ruta, estado=200, sesion='a', metodo='GET', tipo='application/json', ampliado=False):
        nonlocal peticiones
        peticiones += 1
        headers = {'Accept': tipo}
        if ampliado:
            headers['X-Contrato-Emision'] = '1'
        if sesion:
            headers['Authorization'] = 'Bearer api-' + sesion * 64
        request = Request(origen + RUTA + ruta, method=metodo, headers=headers)
        try:
            respuesta = urlopen(request, timeout=8)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            contenido = respuesta.read()
            assert respuesta.status == estado, (metodo, ruta, respuesta.status, estado, contenido[:400])
            assert respuesta.headers['Cache-Control'] == 'no-store'
            assert respuesta.headers.get('Set-Cookie') is None
            if respuesta.status == 401:
                assert respuesta.headers['WWW-Authenticate'] == 'Bearer'
            if tipo == 'application/json':
                assert respuesta.headers.get_content_type() == tipo
                datos = json.loads(contenido)
                assert datos.get('exito') is (respuesta.status == 200), (ruta, datos)
                if respuesta.status != 200:
                    assert isinstance(datos.get('mensaje'), str) and datos['mensaje']
                return datos
            assert respuesta.headers.get_content_type() == tipo
            assert respuesta.headers['X-Content-Type-Options'] == 'nosniff'
            assert respuesta.headers['Content-Disposition'] == 'attachment; filename="fc_factura-1.' + ruta.split('/')[-1] + '"'
            return contenido

    for recurso in ('pdf', 'xml', 'correos'):
        for sesion in (None, 'c'):
            pide(f'/1/{recurso}', estado=401, sesion=sesion)

    for recurso in ('pdf', 'xml'):
        pide(f'/1/{recurso}', estado=403, sesion='b')  # permiso de formato sin lista
        pide(f'/1/{recurso}', estado=403, sesion='f')  # lista sin permiso de formato
        pide(f'/4/{recurso}', estado=404)  # restricción simulada por visibilidad del modelo
        pide(f'/5/{recurso}', estado=404)  # plantilla excluida
        pide(f'/1/{recurso}', estado=405, metodo='POST')

    pdf = (carpeta / 'qa.pdf').read_bytes()
    xml = (carpeta / 'archivos' / '1.xml').read_bytes()
    assert pide('/1/pdf', tipo='application/pdf') == pdf
    assert pide('/1/pdf', tipo='application/pdf') == pdf
    assert pide('/1/xml', tipo='application/xml') == xml
    assert pide('/1/pdf', tipo='application/pdf', ampliado=True) == pdf
    assert pide('/1/xml', tipo='application/xml', ampliado=True) == xml
    pide('/2/xml', estado=404)  # XML con timbre de otra factura
    pide('/3/xml', estado=409)  # CFDI sin timbrar con XML válido de borrador
    pide('/6/xml', estado=404)  # falta XML de un CFDI con UUID
    pide('/7/xml', estado=404)  # archivo válido situado fuera de archivos/
    pide('/8/xml', estado=404)  # DOCTYPE en un comprobante por lo demás válido
    pide('/32/pdf', estado=404)  # excepción al renderizar
    assert not list(carpeta.glob('fc-api-doc-*')), 'La descarga dejó directorios temporales'
    assert not list(carpeta.rglob('.render-*.pdf')), 'La descarga dejó un render huérfano'
    assert not list(carpeta.rglob('persistido-*.pdf')), 'GET PDF persistió un documento'

    pide('/1/correos', estado=403, sesion='b')
    pide('/1/correos', estado=403, sesion='f', metodo='POST')
    pide('/4/correos', estado=404)
    pide('/4/correos', estado=404, metodo='POST')

    consulta_sql("INSERT INTO fc_correo_intento(receptor_id,mensaje_id,entidad,registro_id,intento,estado,codigo,usuario_id)"
                 " VALUES(34,34,'fc_factura',34,REPEAT('a',32),'revision_requerida','RESULTADO_INCIERTO',1)")
    antes = consulta_sql('SELECT COUNT(*) FROM fc_correo_intento')
    assert pide('/1/correos') == {
        'exito': True, 'factura_id': 1, 'destinatarios': [{'correo': 'controlado@example.test'}], 'puede_enviar': True
    }
    assert pide('/2/correos') == {
        'exito': True, 'factura_id': 2, 'destinatarios': [], 'puede_enviar': False
    }
    assert not pide('/3/correos')['puede_enviar']
    pide('/31/correos', estado=409)  # relación ajena al cliente de la factura
    pide('/32/correos', estado=409)  # dirección inválida en registro activo
    pide('/33/correos', estado=409, metodo='POST')  # destinatario válido pero falta XML timbrado
    assert not pide('/33/correos')['puede_enviar']
    assert not pide('/34/correos')['puede_enviar']  # un intento incierto bloquea el reenvío
    pide('/34/correos', estado=409, metodo='POST')
    pide('/2/correos', estado=409, metodo='POST')
    pide('/3/correos', estado=409, metodo='POST')
    assert not (carpeta / 'entregas').exists(), 'GET o una petición rechazada intentó enviar'
    assert consulta_sql('SELECT COUNT(*) FROM fc_correo_intento') == antes
    assert pide('/1/correos', metodo='POST') == {'exito': True, 'id': 1}
    assert pide('/1/correos', metodo='POST', ampliado=True) == {'exito': True, 'id': 1}
    assert not pide('/1/correos')['puede_enviar']
    assert (carpeta / 'entregas').read_text().splitlines() == [
        '1', hashlib.sha256(xml).hexdigest(), hashlib.sha256(pdf).hexdigest()
    ]
    assert consulta_sql("SELECT estado FROM fc_correo_intento WHERE entidad='fc_factura' AND registro_id=1") == 'completo'
    assert consulta_sql("SELECT COUNT(*) FROM fc_correo_evento WHERE receptor_id=1") == '4'
    entregas = (carpeta / 'entregas').read_text()

    for id_factura in (35, 36):
        xml_pendiente, pdf_pendiente = prepara_reintento(carpeta / 'archivos', id_factura, pdf, consulta_sql)
        if id_factura == 35:
            pide('/35/correos', estado=409, metodo='POST')
            assert (carpeta / 'entregas').read_text() == entregas
            assert consulta_sql('SELECT estado FROM fc_correo_intento WHERE receptor_id=35') == 'no_enviado'
            continue
        assert pide('/36/correos', metodo='POST') == {'exito': True, 'id': 36}
        assert pide('/36/correos', metodo='POST') == {'exito': True, 'id': 36}
        assert (carpeta / 'entregas').read_text() == entregas + f'36\n{xml_pendiente}\n{pdf_pendiente}\n'
        assert consulta_sql('SELECT estado FROM fc_correo_intento WHERE receptor_id=36') == 'completo'
    esperadas = json.loads((BASE / 'registro.json').read_text())['peticiones_esperadas']
    if peticiones != esperadas:
        raise RuntimeError(f'Se ejecutaron {peticiones} peticiones de las {esperadas} registradas')
    print(f'PASS API de documentos y correo, {peticiones} peticiones y dos entregas distintas simuladas')


def prepara_reintento(archivos, id_factura, pdf, consulta_sql):
    xml = xml_sintetico(f'00000000-0000-4000-8000-{id_factura:012}')
    archivo_xml = archivos / f'{id_factura}.xml'
    archivo_pdf = archivos / f'persistido-{id_factura}.pdf'
    archivo_xml.write_bytes(xml)
    archivo_pdf.write_bytes(pdf)
    hash_xml, hash_pdf = (hashlib.sha256(x).hexdigest() for x in (xml, pdf))
    id_xml, id_pdf = id_factura * 10 + 1, id_factura * 10 + 2
    consulta_sql(f"""
        INSERT INTO fc_notificacion(fc_factura_id,not_mensaje_id,status) VALUES({id_factura},{id_factura},'activo');
        INSERT INTO not_mensaje_etapa(not_mensaje_id,pr_etapa_proceso_id) VALUES({id_factura},1);
        INSERT INTO not_rel_mensaje(id,not_mensaje_id,not_receptor_id) VALUES({id_factura},{id_factura},1);
        INSERT INTO not_rel_mensaje_etapa(not_rel_mensaje_id,pr_etapa_proceso_id) VALUES({id_factura},1);
        INSERT INTO fc_correo_intento(receptor_id,mensaje_id,entidad,registro_id,intento,estado,codigo,usuario_id)
            VALUES({id_factura},{id_factura},'fc_factura',{id_factura},REPEAT('{id_factura}',16),
                   'no_enviado','RECHAZO_PREVIO_A_DATA',1);
        INSERT INTO doc_documento VALUES({id_xml},1,'{archivo_xml}'),({id_pdf},2,'{archivo_pdf}');
        INSERT INTO not_adjunto(not_mensaje_id,doc_documento_id,huella)
            VALUES({id_factura},{id_xml},'{hash_xml}'),({id_factura},{id_pdf},'{hash_pdf}');
    """)
    if id_factura == 35:
        extra = archivos / '35-historico.xml'
        contenido = xml_sintetico('00000000-0000-4000-8000-000000000099')
        extra.write_bytes(contenido)
        consulta_sql(f"""
            INSERT INTO doc_documento VALUES(353,1,'{extra}');
            INSERT INTO not_adjunto(not_mensaje_id,doc_documento_id,huella)
                VALUES(35,353,'{hashlib.sha256(contenido).hexdigest()}');
        """)
    return hash_xml, hash_pdf


def main():
    if not __debug__:
        raise RuntimeError('Ejecuta la prueba HTTP con las aserciones de Python habilitadas')
    with tempfile.TemporaryDirectory(prefix='factura-documentos-api-') as temporal:
        carpeta = Path(temporal)
        (carpeta / 'qa-documentos-api').touch()
        (carpeta / 'qa.pdf').write_bytes(pdf_sintetico())
        archivos = carpeta / 'archivos'
        archivos.mkdir()
        (archivos / '1.xml').write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000001'))
        (archivos / '1-historico.xml').write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000099'))
        (archivos / '1-historico.pdf').write_bytes(b'PDF anterior incorrecto')
        (archivos / '2.xml').write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000001'))
        (archivos / '3.xml').write_bytes(xml_sintetico(None))
        xml_fuera = carpeta / 'fuera.xml'
        xml_fuera.write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000007'))
        (archivos / '7.xml').symlink_to(xml_fuera)
        (archivos / '8.xml').write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000008')
            .replace(b'?>', b'?>\n<!DOCTYPE cfdi:Comprobante>', 1))
        (archivos / '34.xml').write_bytes(xml_sintetico('00000000-0000-4000-8000-000000000034'))
        puerto = LABORATORIO['puerto']
        espera = LABORATORIO['espera']
        db_port, http_port = puerto(), puerto()
        while db_port == http_port:
            db_port, http_port = puerto(), puerto()
        socket_path = carpeta / 'mysql.sock'
        mysql = ['mysql', '--no-defaults', f'--socket={socket_path}', '-u', 'root', '--default-character-set=utf8mb4']
        admin = ['mysqladmin', '--no-defaults', f'--socket={socket_path}', '-u', 'root']
        with (carpeta / 'mysql.log').open('w+') as sql_log, (carpeta / 'php.log').open('w+') as php_log:
            subprocess.run(['mysqld', '--no-defaults', '--initialize-insecure', f'--datadir={carpeta / "db"}'],
                           check=True, stdout=sql_log, stderr=sql_log)
            motor = subprocess.Popen([
                'mysqld', '--no-defaults', f'--datadir={carpeta / "db"}', f'--socket={socket_path}',
                f'--port={db_port}', '--bind-address=127.0.0.1', '--mysqlx=OFF', f'--pid-file={carpeta / "mysql.pid"}',
            ], stdout=sql_log, stderr=sql_log)
            php = None
            try:
                espera(motor, lambda: subprocess.run([*admin, 'ping'], capture_output=True).returncode == 0)
                declaracion = '\n'.join(p.read_text() for p in (
                    BUSQUEDA / 'fixture.sql', BASE / 'fixture.sql',
                    ROOT / 'tools/migrations/sql/fc_correo_seguro.sql',
                ))
                subprocess.run(mysql, input=declaracion, text=True, check=True)
                php = subprocess.Popen([
                    'php', '-d', f'sys_temp_dir={carpeta}', '-d', 'allow_url_fopen=0',
                    '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec',
                    '-S', f'127.0.0.1:{http_port}', str(BASE / 'router.php'),
                ], env={**os.environ, 'DOCUMENTOS_QA_MYSQL_PORT': str(db_port)}, stdout=php_log, stderr=php_log)

                def listo():
                    try:
                        with socket.create_connection(('127.0.0.1', http_port), timeout=.2):
                            return True
                    except OSError:
                        return False

                def consulta_sql(sql):
                    return subprocess.check_output([*mysql, '-N', '-B', 'busqueda_ficticia', '-e', sql], text=True).strip()

                espera(php, listo)
                prueba_http(f'http://127.0.0.1:{http_port}', carpeta, consulta_sql)
            except Exception:
                php_log.seek(0)
                print(php_log.read()[-2500:])
                raise
            finally:
                if php is not None:
                    php.terminate()
                    php.wait(timeout=10)
                if motor.poll() is None:
                    subprocess.run([*admin, 'shutdown'], capture_output=True, timeout=15)
                    motor.wait(timeout=15)


if __name__ == '__main__':
    main()
