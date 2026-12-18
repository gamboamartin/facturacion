#!/usr/bin/env python3
"""Ejercita el router y SQL reales con un MySQL desechable y sesiones ficticias."""
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
RUTA = '/api/v1/facturas'


def puerto():
    with socket.socket() as servidor:
        servidor.bind(('127.0.0.1', 0))
        return servidor.getsockname()[1]


def espera(proceso, verificacion):
    for _ in range(75):
        if proceso.poll() is not None:
            raise RuntimeError('Un proceso del laboratorio terminó prematuramente')
        if verificacion():
            return
        time.sleep(.2)
    raise RuntimeError('El laboratorio local no inició')


def pruebas(origen, mysql):
    def pide(path=RUTA, parametros=None, estado=200, sesion='a'):
        if parametros is not None:
            path += '?' + urlencode(parametros)
        headers = {'Accept': 'application/json'}
        if sesion:
            headers['Authorization'] = 'Bearer api-' + sesion * 64
        try:
            respuesta = urlopen(Request(origen + path, headers=headers), timeout=8)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            body = respuesta.read()
            assert respuesta.status == estado, (path, respuesta.status, estado, body)
            assert respuesta.headers['Cache-Control'] == 'no-store'
            assert 'Set-Cookie' not in respuesta.headers
            if estado == 401:
                assert respuesta.headers['WWW-Authenticate'] == 'Bearer'
            datos = json.loads(body)
            assert datos.get('exito', not datos.get('error')) == (estado == 200)
            return datos

    def ids(**filtros):
        return [r['id'] for r in pide(parametros=filtros)['registros']]

    assert len(ids()) == 17
    registro = pide(RUTA + '/3')['registro']
    assert registro['uuid'] is None and registro['moneda'] == 'USD'
    assert registro['id'] == 3 and isinstance(registro['total'], str)
    assert set(registro) == {'id','serie','folio','uuid','fecha_emision','emisor','receptor',
                             'subtotal','impuestos','total','moneda','etapa','status'}
    assert ids(folio='A-000169') == [1]
    assert ids(folio_parcial='169') == [1, 2, 3, 4]
    assert ids(folio_parcial='000169') == [1, 3]
    assert ids(folio_parcial='%_!') == [6]
    assert ids(uuid='00000000-0000-4000-8000-000000000001') == [1]
    assert ids(cliente=' ÑÚÑEZ & ') == [1, 2, 6] + list(range(21,33))
    assert ids(cliente='100%_') == [1, 2, 6] + list(range(21,33))
    assert ids(cliente_id='1')[:3] == [1, 2, 6]
    assert ids(rfc=' abc ') == ids(rfc='ABC010101AB1') == ids(cliente_id='1')
    assert ids(serie='B') == [3, 4]
    assert ids(fecha_desde='2027-01-01') == [4]
    assert ids(fecha_hasta='2026-11-30') == [6]
    assert ids(fecha_desde='2026-12-31', fecha_hasta='2026-12-31') == [2, 3]
    assert ids(total_min='5800.0001') == [2]
    assert ids(total_max='100') == [6] + list(range(21,33))
    assert ids(total_min='5800',total_max='5800.0000') == [1,4]
    assert ids(etapa='TIMBRADO') == [1,2,4]
    assert ids(cliente='garcia', folio_parcial='169', fecha_desde='2026-12-01', fecha_hasta='2026-12-31',
               total_min='5000', etapa='TIMBRADO', serie='A', orden='fecha_desc') == [2,1]
    assert ids(serie='PAG', orden='id_desc') == list(range(32,20,-1))
    assert ids(serie='PAG', orden='fecha_asc') == list(range(21,33))

    vistos = []
    for offset, longitud, siguiente in [(0,5,5), (5,5,10), (10,2,None)]:
        pagina = pide(parametros={'serie':'PAG','orden':'fecha_desc','limite':5,'offset':offset})
        assert len(pagina['registros']) == longitud and pagina['siguiente'] == siguiente and pagina['offset'] == offset
        vistos.extend(r['id'] for r in pagina['registros'])
    assert vistos == list(range(32,20,-1)) and len(set(vistos)) == 12
    assert pide(parametros={'folio':'INEXISTENTE'}) == {'exito':True,'registros':[],'offset':0,'siguiente':None}

    for parametros in [
        {'folio':'x','folio_parcial':'x'}, {'fecha_desde':'2026-02-30'}, {'fecha_hasta':'31/12/2026'},
        {'fecha_desde':'2026-12-31','fecha_hasta':'2026-12-01'}, {'total_min':'-1'}, {'total_max':'1,25'},
        {'total_min':'5','total_max':'1'}, {'foo':'x'}, {'orden':'fecha'}, {'etapa':'NO_EXISTE'},
        {'etapa':'DESHABILITADO'}, {'limite':0}, {'limite':101}, {'offset':-1}, {'offset':100001},
        {'cliente':''}, {'folio':'a'*256}, {'serie[]':'A'}, {'cliente_id':'-2'}, {'uuid':'SIN UUID'},
    ]:
        pide(parametros=parametros, estado=400)
    pide(RUTA + '?folio=AB&folio=CD', estado=400)
    pide(RUTA + '?folio.parcial=169', estado=400)
    pide(RUTA + '/0', estado=400)
    pide(RUTA + '/9999999999999999999999', estado=400)
    pide(RUTA + '/5', estado=404)
    pide(RUTA + '/9999', estado=404)
    for sesion in ('', 'c', 'd', 'e'):
        pide(estado=401,sesion=sesion)
    for sesion in ('b','f'):
        pide(parametros={'cliente_id':1},estado=403,sesion=sesion)
        pide(RUTA + '/1',estado=403,sesion=sesion)
    # Un permiso de notas no concede acceso a facturas.
    assert pide('/api/v1/notas-credito',sesion='b')['registros'][0]['id'] == 1
    assert pide('/api/v1/notas-credito',parametros={'folio_parcial':'x'})['registros'][0]['id'] == 1
    assert pide('/api/v1/complementos-pago',parametros={'folio':'A-000169'})['registros'][0]['id'] == 1
    assert pide('/api/facturas',parametros={'id':1})['factura']['folio'] == 'A-000169'
    assert pide('/api/facturas',parametros={'folio':'A-000169'})['factura']['id'] == 1
    pide('/api/facturas',parametros={'id':1},estado=403,sesion='b')

    # Garantiza error JSON controlado si la consulta falla, solo en el esquema ficticio.
    mysql('RENAME TABLE fc_factura TO fc_factura_temporal')
    try:
        assert pide(estado=500) == {'exito':False,'mensaje':'Servicio no disponible'}
    finally:
        mysql('RENAME TABLE fc_factura_temporal TO fc_factura')
    print('PASS búsquedas, paginación 5/5/2, aislamiento ACL y regresión HTTP', flush=True)

    mysql("""INSERT INTO fc_factura
        SELECT id+10000*n,fc_csd_id,com_sucursal_id,cat_sat_moneda_id,'CARGA',CONCAT(folio,n),folio_fiscal,
        DATE_SUB(fecha, INTERVAL n DAY),etapa,sub_total,total_traslados,total_retenciones,total,es_plantilla,status
        FROM fc_factura JOIN (SELECT 1 n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4
          UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10) nums""")
    mysql("""INSERT INTO fc_factura
        SELECT id+1000000*n,fc_csd_id,com_sucursal_id,cat_sat_moneda_id,'CARGA',CONCAT(folio,n),folio_fiscal,
        DATE_SUB(fecha, INTERVAL n DAY),etapa,sub_total,total_traslados,total_retenciones,total,es_plantilla,status
        FROM fc_factura JOIN (SELECT a.n*10+b.n+1 n FROM
          (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5
           UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a
          CROSS JOIN (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4
           UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) b) nums""")
    joins = """FROM fc_factura f JOIN fc_csd sd ON sd.id=f.fc_csd_id JOIN org_sucursal os ON os.id=sd.org_sucursal_id
       JOIN org_empresa e ON e.id=os.org_empresa_id JOIN com_sucursal cs ON cs.id=f.com_sucursal_id
       JOIN com_cliente c ON c.id=cs.com_cliente_id JOIN cat_sat_moneda m ON m.id=f.cat_sat_moneda_id"""
    print('MySQL sintético, filas:', mysql('SELECT COUNT(*) FROM fc_factura').strip())
    casos = [
        ('página ID', {'limite':5}, '1=1','f.id'),
        ('fecha y cliente', {'cliente_id':1,'fecha_desde':'2026-12-01','orden':'fecha_desc','limite':5},
         "cs.com_cliente_id=1 AND f.fecha>='2026-12-01 00:00:00'", 'f.fecha DESC,f.id DESC'),
        ('folio parcial y fecha', {'folio_parcial':'169','orden':'fecha_desc','limite':5},
         "f.folio LIKE '%169%' ESCAPE '!'", 'f.fecha DESC,f.id DESC'),
    ]
    for caso, params, condicion, orden in casos:
        tiempos = []
        for _ in range(5):
            inicio = time.perf_counter()
            assert len(pide(parametros=params)['registros']) == 5
            tiempos.append((time.perf_counter()-inicio)*1000)
        plan = mysql(f"EXPLAIN SELECT f.id,f.folio,c.rfc,e.razon_social,m.codigo {joins} "
                     f"WHERE COALESCE(f.es_plantilla,'inactivo')<>'activo' AND {condicion} ORDER BY {orden} LIMIT 6")
        print(f'{caso} · mediana HTTP {sorted(tiempos)[2]:.2f} ms\n{plan}', flush=True)


def main():
    with tempfile.TemporaryDirectory(prefix='busqueda-facturas-api-') as temporal:
        tmp = Path(temporal)
        db_port, http_port = puerto(), puerto()
        while http_port == db_port:
            http_port = puerto()
        socket_path = tmp/'mysql.sock'
        with (tmp/'mysql.log').open('w+') as sql_log, (tmp/'php.log').open('w+') as php_log:
            subprocess.run(['mysqld','--no-defaults','--initialize-insecure',f'--datadir={tmp/"db"}'],
                           check=True, stdout=sql_log, stderr=sql_log)
            motor = subprocess.Popen(['mysqld','--no-defaults',f'--datadir={tmp/"db"}',f'--socket={socket_path}',
                                      f'--port={db_port}','--bind-address=127.0.0.1','--mysqlx=OFF',
                                      f'--pid-file={tmp/"mysql.pid"}'], stdout=sql_log, stderr=sql_log)
            php = None
            cliente = ['mysql','--no-defaults',f'--socket={socket_path}','-u','root','--default-character-set=utf8mb4']
            admin = ['mysqladmin','--no-defaults',f'--socket={socket_path}','-u','root']
            try:
                espera(motor, lambda: subprocess.run([*admin,'ping'], stdout=subprocess.DEVNULL,
                                                      stderr=subprocess.DEVNULL).returncode == 0)
                subprocess.run(cliente, input=(BASE/'fixture.sql').read_text(), text=True, check=True)
                def mysql(sql):
                    return subprocess.check_output([*cliente,'-N','-B','busqueda_ficticia','-e',sql], text=True)

                php = subprocess.Popen(['php','-S',f'127.0.0.1:{http_port}',str(BASE/'router.php')],
                                       cwd=BASE, env={**os.environ,'BUSQUEDA_API_MYSQL_PORT':str(db_port)},
                                       stdout=php_log, stderr=php_log)
                def listo():
                    try:
                        with socket.create_connection(('127.0.0.1',http_port), timeout=.2):
                            return True
                    except OSError:
                        return False
                espera(php, listo)
                pruebas(f'http://127.0.0.1:{http_port}', mysql)
            except Exception:
                for log in (php_log, sql_log):
                    log.seek(0)
                    print(log.read()[-3000:])
                raise
            finally:
                if php is not None:
                    php.terminate()
                    php.wait(timeout=10)
                if motor.poll() is None:
                    subprocess.run([*admin,'shutdown'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=15)
                    motor.wait(timeout=15)


if __name__ == '__main__':
    main()
