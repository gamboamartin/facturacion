#!/usr/bin/env python3
"""Ejercita HTTP, ACL, SQL de consulta e idempotencia con una BD efímera."""
import json
import os
from pathlib import Path
import runpy
import signal
import socket
import subprocess
import tempfile
from concurrent.futures import ThreadPoolExecutor
from threading import Barrier, Lock
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
RAIZ = BASE.parents[1]
BUSQUEDA = BASE.parent / 'busqueda_facturas_api'
LAB = runpy.run_path(str(BUSQUEDA / 'ejecutar.py'))


def prueba(origen, sql):
    verificadas = 0
    contador = Lock()

    def pide(ruta='', estado=200, sesion='a', metodo='GET', datos=None, prefijo='/api/v1/clientes', **cabeceras):
        nonlocal verificadas
        headers = {'Accept': 'application/json', **cabeceras}
        if sesion is not None:
            headers['Authorization'] = 'Bearer api-' + sesion * 64
        cuerpo = None
        if datos is not None:
            headers['Content-Type'] = 'application/json'
            cuerpo = json.dumps(datos).encode()
        req = Request(origen + prefijo + ruta, method=metodo, headers=headers, data=cuerpo)
        try:
            res = urlopen(req, timeout=10)
        except HTTPError as e:
            res = e
        with res:
            salida = json.load(res)
            assert res.status == estado, (ruta, metodo, estado, salida)
            assert res.headers['Cache-Control'] == 'no-store'
            assert res.headers.get('Set-Cookie') is None
            assert salida['exito'] is (estado < 300)
            if estado >= 400:
                assert salida['codigo'] and salida['mensaje'], salida
            with contador:
                verificadas += 1
            return salida, res.headers

    for sesion in [None, 'z', 'c', 'd', 'e']:
        pide(estado=401, sesion=sesion)
    pide(estado=403, sesion='f')
    assert pide('/1', sesion='b')[0]['registro']['correos'] == []
    pide('/2', estado=404, sesion='b')
    pide('/1/estado', estado=403, sesion='b', metodo='PATCH', datos={'status':'inactivo'})

    assert [r['id'] for r in pide('?rfc=ABC010101AB1')[0]['registros']] == [1]
    assert [r['id'] for r in pide('?q=alterno&cp=01000')[0]['registros']] == [1]
    assert [r['id'] for r in pide('?rfc_prefijo=AB&estado_id=1&status=activo')[0]['registros']] == [1, 2]
    pide('?correo=alterno', estado=403, sesion='b')
    assert pide('?q=alterno', sesion='b')[0]['registros'] == []
    assert pide('?status=inactivo&cp=01000')[0]['registros'][0]['id'] == 3
    assert pide('?id=99')[0]['registros'] == []
    pide('?columna_desconocida=foo', estado=400)
    pide('?orden=aleatorio', estado=400)
    pide('?limite=101', estado=400)
    a,_ = pide('?q=volumen&orden=nombre_asc&limite=5')
    b,_ = pide('?q=volumen&orden=nombre_asc&limite=5&offset=5')
    assert a['siguiente'] == 5 and b['siguiente'] == 10
    assert [r['id'] for r in a['registros'] + b['registros']] == list(range(100,110))

    c,_ = pide('/catalogos/codigos-postales?cp=01000')
    assert c['cp'] == '01000' and c['municipios'][0]['id'] == 1 and c['colonias'][0]['id'] == 1
    pide('/catalogos/adm_usuario', estado=404)
    pide('/validar', estado=405)
    pide('/leer-cif', metodo='POST', datos={'documento':'x'}, estado=415)

    registro, h = pide('/1')
    inicial = h['ETag']
    assert inicial == '"' + registro['registro']['version'] + '"'
    assert len(registro['registro']['correos']) == 2
    assert not registro['acciones_disponibles']['eliminar']
    impacto,_ = pide('/1?incluir=impacto_eliminacion')
    assert not impacto['puede_eliminar'] and impacto['dependencias']['facturas'] > 0
    pide('/1', metodo='DELETE', datos={'confirmar':True}, estado=400, **{'If-Match':inicial})
    pide('/1', metodo='DELETE', estado=409, **{'If-Match':inicial})

    # Misma clave, misma operación. Tras revocar la ACL tampoco se devuelve una repetición.
    baja = {'status':'inactivo'}
    h_baja = {'If-Match':inicial, 'Idempotency-Key':'baja-1', 'X-Correlation-ID':'correlacion-pruebas'}
    primero,_ = pide('/1/estado', metodo='PATCH', datos=baja, **h_baja)
    assert primero['status_anterior'] == 'activo' and primero['status'] == 'inactivo'
    segundo,_ = pide('/1/estado', metodo='PATCH', datos=baja, **h_baja)
    assert primero == segundo
    pide('/1/estado', metodo='PATCH', datos={'status':'activo'}, estado=409, **h_baja)
    r,_ = pide('/1/estado', metodo='PATCH', datos=baja)
    assert r['status_anterior'] == 'inactivo' and r['status'] == 'inactivo'
    pide('/1/estado', metodo='PATCH', datos={'status':'activo'}, estado=412, **{'If-Match':inicial})
    sql("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_grupo_id=1 AND adm_accion_id=14")
    pide('/1/estado', metodo='PATCH', datos=baja, estado=403, **h_baja)
    sql("UPDATE adm_accion_grupo SET status='activo' WHERE adm_grupo_id=1 AND adm_accion_id=14")
    pide('/1/estado', metodo='PATCH', datos={'status':'activo'})
    assert sql("SELECT COUNT(*) FROM com_cliente_operacion_api WHERE correlacion='correlacion-pruebas'") == '1'
    r,_ = pide('/2/estado', metodo='PATCH', datos=baja, estado=500, **{
        'X-QA-Termina':'1', 'X-Correlation-ID':'error-controlado',
    })
    assert r['codigo'] == 'ERROR_INTERNO' and 'diagnostico interno' not in json.dumps(r)
    assert sql('SELECT status FROM com_cliente WHERE id=2') == 'activo'
    assert sql("SELECT COUNT(*) FROM com_cliente_operacion_api WHERE correlacion='error-controlado'") == '0'

    _,h = pide('/2')
    barrera = Barrier(2, timeout=3)

    def concurrente():
        barrera.wait()
        return pide('/2/estado', metodo='PATCH', datos=baja, **{
            'If-Match':h['ETag'], 'Idempotency-Key':'baja-concurrente-2',
            'X-Correlation-ID':'baja-concurrente', 'X-QA-Desfase':'1',
        })[0]

    with ThreadPoolExecutor(max_workers=2) as pares:
        solicitudes = [pares.submit(concurrente), pares.submit(concurrente)]
        primero, segundo = [solicitud.result() for solicitud in solicitudes]
    assert primero == segundo and primero['status_anterior'] == 'activo'
    assert sql("SELECT COUNT(*) FROM com_cliente_operacion_api WHERE correlacion='baja-concurrente'") == '1'

    # El permiso histórico sigue funcionando. En una instalación sin ese permiso se usa la acción REST.
    pide('/1/correos/999', metodo='DELETE', estado=404)
    sql("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_grupo_id=1 AND adm_accion_id=17")
    pide('/1/correos/2', metodo='DELETE', estado=403)
    sql("INSERT INTO adm_accion_grupo VALUES (1,18,'activo'),(2,15,'activo')")
    pide('/1/correos/2', metodo='DELETE', sesion='b', estado=403)
    pide('/2/correos/2', metodo='DELETE', estado=404)
    bloqueo,_ = pide('/1/correos/1', metodo='DELETE', estado=409)
    assert bloqueo['codigo'] == 'CORREO_CON_DEPENDENCIAS'
    eliminado,_ = pide('/1/correos/2', metodo='DELETE')
    assert eliminado['correo_id'] == 2 and sql('SELECT id FROM com_email_cte ORDER BY id') == '1'
    pide('/index.php?seccion=com_cliente&accion=elimina_correo_api', prefijo='', estado=404)

    _,h = pide('/3')
    pide('/3', metodo='DELETE', estado=412)
    h_borra = {'If-Match':h['ETag'], 'Idempotency-Key':'borra-3'}
    primero,_ = pide('/3', metodo='DELETE', **h_borra)
    segundo,_ = pide('/3', metodo='DELETE', **h_borra)
    assert primero == segundo and sql('SELECT COUNT(*) FROM com_cliente WHERE id=3') == '0'
    pide('/3', estado=404)
    assert sql("SELECT COUNT(*) FROM com_cliente_operacion_api WHERE http_estado IS NULL") == '0'
    assert sql('SELECT COUNT(*) FROM com_cliente') == '5002'
    esperadas = json.loads((BASE / 'registro.json').read_text())['peticiones_esperadas']
    assert verificadas == esperadas, (verificadas, esperadas)
    print(f'PASS_CLIENTES_API {verificadas} peticiones, 5002 clientes sintéticos al cierre')


def main(base=BASE, casos=prueba, migraciones=('com_cliente_operacion_api.sql',)):
    if not __debug__:
        raise RuntimeError('Este ejecutor requiere aserciones de Python.')
    with tempfile.TemporaryDirectory(prefix='clientes-api-qa-') as temporal:
        carpeta = Path(temporal)
        (carpeta / 'qa-clientes-api').touch()
        db_port, http_port = LAB['puerto'](), LAB['puerto']()
        while http_port == db_port:
            http_port = LAB['puerto']()
        sock = carpeta / 'mysql.sock'
        mysql = ['mysql', '--no-defaults', f'--socket={sock}', '-u', 'root', '--default-character-set=utf8mb4']
        admin = ['mysqladmin', '--no-defaults', f'--socket={sock}', '-u', 'root']
        with (carpeta/'mysql.log').open('w+') as sql_log, (carpeta/'php.log').open('w+') as php_log:
            subprocess.run(['mysqld','--no-defaults','--initialize-insecure',f'--datadir={carpeta/"db"}'],
                           check=True, stdout=sql_log, stderr=sql_log, timeout=35)
            db = subprocess.Popen([
                'mysqld','--no-defaults',f'--datadir={carpeta/"db"}',f'--socket={sock}',f'--port={db_port}',
                '--bind-address=127.0.0.1','--mysqlx=OFF',f'--pid-file={carpeta/"mysql.pid"}',
            ], stdout=sql_log, stderr=sql_log)
            php = None
            try:
                LAB['espera'](db, lambda: subprocess.run([*admin,'ping'], capture_output=True).returncode == 0)
                archivos_sql = [BUSQUEDA/'fixture.sql', base/'fixture.sql']
                archivos_sql.extend(RAIZ/'tools/migrations/sql'/nombre for nombre in migraciones)
                esquema = '\n'.join(p.read_text() for p in archivos_sql)
                subprocess.run(mysql, input=esquema, text=True, check=True, timeout=15)
                php = subprocess.Popen(
                    ['php','-d',f'sys_temp_dir={carpeta}','-d','allow_url_fopen=0',
                     '-d','disable_functions=mail,curl_exec,fsockopen,stream_socket_client',
                     '-S',f'127.0.0.1:{http_port}',str(base/'router.php')],
                    env={**os.environ,'CLIENTES_QA_MYSQL_PORT':str(db_port),'PHP_CLI_SERVER_WORKERS':'2'},
                    stdout=php_log,stderr=php_log,start_new_session=True)

                def disponible():
                    try:
                        with socket.create_connection(('127.0.0.1',http_port),timeout=.2):
                            return True
                    except OSError:
                        return False

                def sql(sentencia):
                    return subprocess.check_output([*mysql,'-N','-B','busqueda_ficticia','-e',sentencia],
                                                   text=True, timeout=10).strip()

                LAB['espera'](php, disponible)
                casos(f'http://127.0.0.1:{http_port}',sql)
            except Exception:
                php_log.seek(0)
                print(php_log.read()[-2200:])
                raise
            finally:
                if php is not None:
                    try:
                        os.killpg(php.pid, signal.SIGTERM)
                    except ProcessLookupError:
                        pass
                    php.wait(timeout=10)
                if db.poll() is None:
                    subprocess.run([*admin,'shutdown'],capture_output=True,timeout=15)
                    db.wait(timeout=15)


if __name__ == '__main__':
    main()
