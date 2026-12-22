#!/usr/bin/env python3
"""Recorre la API real y la entrega RF‑04 con MySQL y archivos ficticios privados."""
import base64
from contextlib import contextmanager
import hashlib
from http.server import BaseHTTPRequestHandler
import json
import os
from pathlib import Path
import socket
from socketserver import UnixStreamServer
import subprocess
import sys
import tempfile
from threading import Thread
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen


BASE = Path(__file__).resolve().parent
ROOT = BASE.parents[1]
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql


def php(script, *argumentos):
    datos = subprocess.check_output(['php', str(BASE / script), *map(str, argumentos)], text=True, timeout=45)
    return json.loads(datos)


@contextmanager
def servidor(socket_mysql, privado):
    with socket.socket() as seleccion:
        seleccion.bind(('127.0.0.1', 0))
        puerto = seleccion.getsockname()[1]
    medicion, expediente, raiz_web = (privado / nombre for nombre in ('medicion', 'expediente', 'web'))
    for ruta in (medicion, expediente, raiz_web):
        ruta.mkdir(mode=0o700)
    entorno = {**os.environ, 'QA_AGUABAN_HTTP': '1', 'AGUABAN_MEDICION_STORAGE': str(medicion),
               'QA_AGUABAN_EXPEDIENTE': str(expediente), 'AGUABAN_OCR_ENABLED': '1',
               'AGUABAN_OCR_REVIEW_ENABLED': '1', 'AGUABAN_OCR_SOCKET': str(privado / 'motor.sock')}
    comando = ['php', '-d', f'pdo_mysql.default_socket={socket_mysql}', '-d', 'allow_url_fopen=0',
               '-S', f'127.0.0.1:{puerto}', '-t', str(raiz_web), str(BASE / 'router.php')]
    with (privado / 'servidor.log').open('w+') as log:
        proceso = subprocess.Popen(comando, env=entorno, stdout=log, stderr=log)
        try:
            base = f'http://127.0.0.1:{puerto}/api/v1/aguaban'
            for _ in range(50):
                try:
                    peticion(base + '/puntos', 401)
                    break
                except URLError:
                    time.sleep(0.1)
            else:
                raise RuntimeError('El servidor local de pruebas no inició.')
            yield base, expediente
        finally:
            proceso.terminate()
            proceso.wait(timeout=10)


def peticion(url, esperado, token=None, metodo='GET', datos=None, tipo='application/json', binario=False):
    cabeceras = {'Content-Type': tipo}
    if token:
        cabeceras['Authorization'] = f'Bearer {token}'
    cuerpo = json.dumps(datos).encode('utf-8') if isinstance(datos, dict) else datos
    solicitud = Request(url, headers=cabeceras, method=metodo, data=cuerpo)
    try:
        with urlopen(solicitud, timeout=8) as respuesta:
            codigo, salida = respuesta.status, respuesta.read()
    except HTTPError as error:
        codigo, salida = error.code, error.read()
    if codigo != esperado:
        raise AssertionError(f'{metodo} {url.split("/aguaban")[-1]}: esperado {esperado}, llegó {codigo} {salida[:500]!r}')
    return salida if binario else json.loads(salida)


def envio_archivo(url, token, nombre, contenido, esperado=201, campos=None, campo_archivo='archivo'):
    limite = b'aguaban-operacion-qa-multipart'
    prefijo = b''.join(b'--' + limite + f'\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
                       for k, v in (campos or {}).items())
    cuerpo = (prefijo + b'--' + limite + f'\r\nContent-Disposition: form-data; name="{campo_archivo}"; filename="'.encode()
              + nombre.encode('ascii') + b'"\r\nContent-Type: application/octet-stream\r\n\r\n'
              + contenido + b'\r\n--' + limite + b'--\r\n')
    return peticion(url, esperado, token, 'POST', cuerpo, 'multipart/form-data; boundary=' + limite.decode('ascii'))


@contextmanager
def motor_ficticio(ruta):
    recibidas = []

    class Motor(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def do_POST(self):
            imagen = self.rfile.read(int(self.headers['Content-Length']))
            recibidas.append((self.path, self.headers['X-OCR-Review'], imagen))
            respuesta = json.dumps({'candidatos': [
                {'origen': 'principal', 'texto': '00107', 'confianza': 0.98},
                {'origen': 'revision', 'texto': '00107', 'confianza': 0.93},
            ]}).encode()
            self.send_response(200)
            self.send_header('Content-Length', str(len(respuesta)))
            self.end_headers()
            self.wfile.write(respuesta)

    with UnixStreamServer(str(ruta), Motor) as servidor_ocr:
        hilo = Thread(target=servidor_ocr.serve_forever, daemon=True)
        hilo.start()
        try:
            yield recibidas
        finally:
            servidor_ocr.shutdown()
            hilo.join()


def verificar_ocr(base, tokens, socket_mysql, recibidas):
    foto = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aB1sAAAAASUVORK5CYII=')
    url = base + '/puntos/901/ocr'
    antes = php('inspeccionar.php', socket_mysql, 'lecturas_y_evidencias')
    formulario = {'medidor_id': '901'}
    envio_archivo(url, tokens['sin_ruta'], 'visor.png', foto, 403, formulario)
    envio_archivo(url, tokens['operador'], 'visor.png', foto, 404, {'medidor_id': '99999'})
    envio_archivo(url, tokens['operador'], 'visor.txt', b'no es una imagen', 415, formulario)
    assert recibidas == []
    sugerencia = envio_archivo(url, tokens['operador'], 'visor.png', foto, 200, formulario)
    assert sugerencia['estado'] == 'coincide' and sugerencia['lectura'] == '00107'
    assert recibidas == [('/v1/lectura', '1', foto)]
    assert php('inspeccionar.php', socket_mysql, 'lecturas_y_evidencias') == antes

    # El operador corrigió la sugerencia. La lectura guardada es la que confirmó.
    captura = {'uuid': '10000000-0000-4000-8000-000000000301', 'medidor_id': '901',
               'fecha_programada': '2026-12-18', 'fecha_lectura_campo': '2026-12-18T08:00',
               'turno': 'manana', 'lectura_actual': '108'}
    url_guardar = base + '/puntos/901/lecturas'
    envio_archivo(url_guardar, tokens['operador'], 'visor.txt', b'archivo incorrecto', 415, captura, 'foto_lectura')
    assert php('inspeccionar.php', socket_mysql, 'lecturas_y_evidencias') == antes
    assert php('inspeccionar.php', socket_mysql, 'activar_falla_foto')['ok']
    envio_archivo(url_guardar, tokens['operador'], 'visor.png', foto, 500, captura, 'foto_lectura')
    assert php('inspeccionar.php', socket_mysql, 'retirar_falla_foto')['ok']
    assert php('inspeccionar.php', socket_mysql, 'lecturas_y_evidencias') == antes
    guardada = envio_archivo(url_guardar, tokens['operador'], 'visor.png', foto, 201, captura, 'foto_lectura')
    assert guardada['lectura_actual'] == '108.000'
    repetida = envio_archivo(url_guardar, tokens['operador'], 'visor.png', foto, 200, captura, 'foto_lectura')
    assert repetida['evidencia']['id'] == guardada['evidencia']['id']
    envio_archivo(url_guardar, tokens['operador'], 'otra.png', foto + b'otra foto', 409, captura, 'foto_lectura')
    assert php('inspeccionar.php', socket_mysql, 'lecturas_y_evidencias') == {
        'lecturas': antes['lecturas'] + 1, 'evidencias': antes['evidencias'] + 1,
    }


def lectura(base, operador, dia, valor, ultimo, esperado=201):
    return peticion(base + '/puntos/901/lecturas', esperado, operador, 'POST', {
        'uuid': f'10000000-0000-4000-8000-{ultimo:012}',
        'medidor_id': 901, 'fecha_programada': dia, 'fecha_lectura_campo': dia + 'T16:00',
        'turno': 'tarde', 'lectura_actual': str(valor),
    })


def evidencia(base, operador):
    lectura(base, operador, '2026-12-16', 100, 1)
    registro = lectura(base, operador, '2026-12-17', 110, 2)
    assert lectura(base, operador, '2026-12-17', 110, 2, 200)['id'] == registro['id']
    url = base + f'/lecturas/{registro["id"]}/evidencias'
    foto = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aB1sAAAAASUVORK5CYII=')
    video = base64.b64decode((BASE.parent / 'aguaban_captura/fixture_mp4.b64').read_bytes())
    archivos = []
    for nombre, contenido in [('campo.png', foto), ('campo.mp4', video)]:
        alta = envio_archivo(url, operador, nombre, contenido)
        assert peticion(url + f'/{alta["id"]}', 200, operador, binario=True) == contenido
        assert envio_archivo(url, operador, nombre, contenido, 200)['id'] == alta['id']
        archivos.append((alta['id'], hashlib.sha256(contenido).hexdigest()))
    return archivos


def captura_borrador(sucursal):
    campos = ['fc_csd_id', 'dp_calle_pertenece_id', 'cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id',
              'cat_sat_moneda_id', 'com_tipo_cambio_id', 'cat_sat_uso_cfdi_id', 'cat_sat_tipo_de_comprobante_id',
              'cat_sat_regimen_fiscal_id']
    encabezado = {campo: 1 for campo in campos}
    encabezado.update(com_sucursal_id=sucursal, fecha='2026-12-17', exportacion='01')
    return {'captura': {'cabecera': encabezado,
                        'partidas': [{'com_producto_id': 1, 'cantidad': '333.000', 'valor_unitario': '25.00'}]}}


def verificar_hojas_reportes(socket_mysql):
    hojas = php('inspeccionar.php', socket_mysql, 'hojas_reportes_lecturas')
    assert hojas['denegado']
    dia = hojas['diario']['filas'][0]
    assert dia['celdas']['aguaban_manana'] is None and dia['celdas']['aguaban_tarde'] == '110.000'
    assert dia['celdas']['cliente_manana'] is None and dia['celdas']['consumo'] is None
    assert 'revision' in {alerta['nivel'] for alerta in dia['alertas'].values()}
    semana = hojas['semanal']
    assert semana['offset'] == 0 and semana['filas'][0]['celdas']['cierre_2026-12-17'] == '110.000'
    assert semana['resumen']['dias'][0]['consumo_m3'] == '10.000'
    mes = next(fila['celdas'] for fila in hojas['mensual']['filas'] if fila['celdas']['codigo'] == 'QA-OP')
    assert (mes['anterior'], mes['actual'], mes['consumo'], mes['precio']) == ('100.000', '110.000', '10.000', None)
    descenso = hojas['descenso']['filas'][0]
    assert descenso['celdas']['consumo'] is None
    assert any(alerta['nivel'] == 'critico' and 'menor' in alerta['motivo'] for alerta in descenso['alertas'].values())


def prueba(socket_mysql, privado):
    tokens = php('preparar.php', socket_mysql)
    operador = tokens['operador']
    configuracion = php('inspeccionar.php', socket_mysql, 'configuracion_del_punto')
    assert configuracion['inicial'] == {'aguaban': 'QA-CONTROL', 'cliente': 'QA-CONTRASTE'}
    assert configuracion['activos'] == ['aguaban'] and configuracion['punto_para_alta'] == []
    assert configuracion['punto_actual']['QA-OP'] == 'inactivo'
    assert 'QA-OP' not in configuracion['otros_puntos'] and configuracion['otros_puntos']['T-021'] == 'activo'
    casos = ['configuracion_conserva_el_punto_inactivo_y_distingue_roles_activos']
    with motor_ficticio(privado / 'motor.sock') as recibidas, servidor(socket_mysql, privado) as (base, expediente):
        assert peticion(base + '/puntos?limite=1&q=QA-OP', 200, operador)['registros'][0]['id'] == 901
        assert peticion(base + '/puntos', 200, tokens['sin_ruta'])['registros'] == []
        peticion(base + '/puntos/901', 404, tokens['sin_ruta'])
        peticion(base + '/puntos?desconocido=1', 400, operador)
        peticion(base + '/puntos', 405, operador, 'DELETE')
        casos.append('ruta_bearer_lista_y_alcance')

        archivos = evidencia(base, operador)
        casos.append('lectura_idempotente_y_evidencias_multipart')
        verificar_hojas_reportes(socket_mysql)
        casos.append('reporte_tres_formatos_aplica_acl_y_distingue_amarillo_rojo_y_vacio')

        fecha = '2026-12-17'
        concentrado = peticion(base + f'/puntos/901/concentrado?desde={fecha}&hasta={fecha}&modo=mensual', 200, operador)
        assert concentrado['total_m3'] == '10.000' and concentrado['pendientes'] == 0
        reporte_url = base + f'/concentrados?desde={fecha}&hasta={fecha}&modo=mensual&q=QA-OP&limite=1'
        reporte = peticion(reporte_url, 200, operador)
        assert reporte['total_pagina_m3'] == '10.000' and reporte['registros'][0]['punto_id'] == 901
        peticion(reporte_url, 403, tokens['sin_ruta'])
        cierre = peticion(base + '/puntos/901/cierres', 201, operador, 'POST', {'desde': fecha, 'hasta': fecha})
        assert peticion(base + '/puntos/901/cierres', 200, operador, 'POST',
                       {'desde': fecha, 'hasta': fecha})['id'] == cierre['id']
        lectura(base, operador, fecha, 112, 3, 409)
        casos.append('concentrado_cierre_y_congelacion_de_lectura')

        url = base + f'/cierres/{cierre["id"]}'
        for invalida in (2, 3):
            peticion(url + '/prefactura', 409, operador, 'POST', {'prefactura_id': invalida, 'partida': 1})
        casos.append('asociacion_valida_receptor_y_volumen')

        antes = php('inspeccionar.php', socket_mysql, 'borradores')
        peticion(url + '/prefactura', 409, operador, 'POST', captura_borrador(2))
        assert php('inspeccionar.php', socket_mysql, 'borradores') == antes
        borrador = peticion(url + '/prefactura', 201, operador, 'POST', captura_borrador(1))
        assert borrador['creada'] and borrador['partida'] == 1
        prefactura_id = borrador['prefactura_id']
        catalogo = peticion(base + '/puntos/901/prefacturas', 200, operador)['registros']
        creada = next(fila for fila in catalogo if fila['id'] == prefactura_id)
        assert creada['partidas'][0]['cantidad'] == '10.000000'
        assert php('inspeccionar.php', socket_mysql, 'borradores') == {
            'cantidad': antes['cantidad'] + 1, 'folio_siguiente': antes['folio_siguiente'] + 1,
        }
        casos.append('borrador_nativo_impone_cantidad_y_revierte_receptor_ajeno')

        nativo = php('inspeccionar.php', socket_mysql, 'envio_nativo', prefactura_id)
        assert nativo['rechazo'] == 409 and 'cierre de Medición' in nativo['mensaje']
        opciones = peticion(url + '/prefactura', 200, operador)
        assert [registro['id'] for registro in opciones['evidencias']] == [fila[0] for fila in archivos]
        casos.append('envio_nativo_dirige_la_evidencia_al_expediente')

        peticion(url + '/solicitud', 404, operador, 'POST', {'asignaciones': {'999': {'etapa': 'OPS'}}})
        datos = {'asignaciones': {str(archivo): {'etapa': 'OPS'} for archivo, _ in archivos}}
        assert php('inspeccionar.php', socket_mysql, 'activar_falla')['ok']
        peticion(url + '/solicitud', 500, operador, 'POST', datos)
        assert php('inspeccionar.php', socket_mysql, 'retirar_falla') == {'solicitudes': 0, 'archivos': 0}
        assert not list(expediente.iterdir())
        casos.append('reversion_completa_si_falla_el_registro_del_origen')

        solicitud = peticion(url + '/solicitud', 201, operador, 'POST', datos)['solicitud_id']
        assert peticion(url + '/solicitud', 200, operador, 'POST', datos)['solicitud_id'] == solicitud
        verificacion = php('inspeccionar.php', socket_mysql, 'expediente', solicitud, expediente)
        assert verificacion == {'mime': ['image/png', 'video/mp4'], 'huellas': [fila[1] for fila in archivos],
                                'solicitudes': 1, 'facturas': 0}
        casos.append('rechazo_de_evidencia_ajena_y_reenvio_idempotente')

        assert php('inspeccionar.php', socket_mysql, 'devolver', solicitud, expediente)['estado'] == 'devuelta'
        assert peticion(url + '/prefactura', 200, operador)['solicitud_estado'] == 'devuelta'
        reenvio = peticion(url + '/solicitud', 201, operador, 'POST', datos)['solicitud_id']
        assert reenvio != solicitud
        assert php('inspeccionar.php', socket_mysql, 'aprobaciones', reenvio, expediente) == {
            'contabilidad_antes': False, 'contabilidad_despues': True, 'estado': 'aprobada',
        }
        casos.append('devolucion_reenvio_y_aprobacion_por_orden')
        verificar_ocr(base, tokens, socket_mysql, recibidas)
        casos.append('ocr_solo_sugiere_y_foto_se_guarda_con_lectura_confirmada')
    return casos


if __name__ == '__main__':
    with laboratorio_mysql() as conexion, tempfile.TemporaryDirectory(prefix='aguaban-operacion-qa-') as carpeta:
        completados = prueba(conexion, Path(carpeta))
    assert completados == json.loads((BASE / 'registro.json').read_text())['casos']
    print(f'PASS_AGUABAN_OPERACION {len(completados)} escenarios HTTP y expediente RF-04 aislado')
