#!/usr/bin/env python3
"""Descarte lógico desde HTTP y reserva del folio con MySQL efímero."""
import json
from pathlib import Path
import runpy
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
LAB = runpy.run_path(str(BASE.parent / 'clientes_api' / 'ejecutar.py'))


def prueba(origen, sql):
    def pide(ruta, http=200, metodo='GET', cabeceras=None, sesion='a', datos=None, contrato=True):
        cuerpo = None if datos is None else json.dumps(datos).encode()
        req = Request(origen + '/api/v1/' + ruta, method=metodo, data=cuerpo, headers={
            'Content-Type': 'application/json',
            'Authorization': 'Bearer api-' + sesion * 64,
            **({'X-Contrato-Emision': '1'} if contrato else {}), **(cabeceras or {}),
        })
        try:
            respuesta = urlopen(req, timeout=10)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            salida = json.load(respuesta)
            assert respuesta.status == http, (ruta, http, respuesta.status, salida)
            return salida, respuesta.headers

    def confirmacion(id):
        _, cabeceras = pide(f'facturas/{id}')
        return {'If-Match':cabeceras['ETag'], 'Idempotency-Key':f'descartar-{id}', 'X-Confirmar-Descarte':'1'}

    sql("UPDATE fc_factura SET folio='PAG-999999' WHERE id=21")
    sql('INSERT INTO com_producto VALUES (99821,NULL)')
    sql('INSERT INTO fc_partida (id,fc_factura_id,com_producto_id) VALUES (99821,21,99821)')
    solicitud = confirmacion(21)
    no_confirmada, _ = pide('facturas/21', 428, 'DELETE', {k:v for k,v in solicitud.items()
                             if k != 'X-Confirmar-Descarte'})
    assert no_confirmada['codigo'] == 'CONFIRMACION_REQUERIDA'
    pide('facturas/21',403,'DELETE',solicitud,sesion='b')
    pide('facturas/21',412,'DELETE',{**solicitud,'If-Match':'"' + '0'*64 + '"'})
    intento, _ = pide('facturas/3',409,'DELETE',confirmacion(3))
    assert intento['codigo'] == 'TIMBRADO_POR_VERIFICAR'
    sql("INSERT INTO fc_cfdi_sellado VALUES (999,22,'00000000-0000-4000-8000-000000000099')")
    con_sello, _ = pide('facturas/22',409,'DELETE',confirmacion(22))
    assert con_sello['codigo'] == 'BORRADOR_CON_TIMBRE'
    con_prefactura, _ = pide('facturas/23',409,'DELETE',confirmacion(23))
    assert con_prefactura['codigo'] == 'BORRADOR_VINCULADO'

    anterior = sql('SELECT MAX(folio) FROM fc_factura WHERE fc_csd_id=1')
    assert anterior == 'PAG-999999'
    descartado, nueva = pide('facturas/21',200,'DELETE',solicitud)
    repetido, _ = pide('facturas/21',200,'DELETE',solicitud)
    assert descartado == repetido and descartado['folio'] == anterior
    assert descartado['estado'] == 'DESCARTADO' and descartado['folio_reservado']
    assert nueva['ETag'] != solicitud['If-Match']
    assert sql('SELECT status FROM fc_factura WHERE id=21') == 'inactivo'
    assert sql('SELECT MAX(folio) FROM fc_factura WHERE fc_csd_id=1') == anterior
    assert sql('SELECT COUNT(*) FROM fc_partida WHERE fc_factura_id=21 AND com_producto_id=99821') == '1'
    assert sql('SELECT COUNT(*) FROM com_producto WHERE id=99821') == '1'
    assert sql('SELECT COUNT(*) FROM com_cliente WHERE id=1') == '1'
    assert sql("SELECT COUNT(*) FROM fc_emision_operacion_api WHERE factura_id=21 AND operacion='descartar'") == '1'
    assert sql('SELECT COUNT(*) FROM fc_cancelacion_api') == '0'
    protege_relaciones(pide, sql)
    print('PASS_EMISION_DESCARTE')


def protege_relaciones(pide, sql):
    sql("UPDATE fc_factura_revision_config SET politica_origen='propuesta' WHERE id=1")
    sql("""INSERT INTO fc_prefactura_validacion_proceso
           (id,codigo,version,activo,configuracion,usuario_alta_id) VALUES (1,'QA',1,1,'{}',1)""")
    sql("""INSERT INTO fc_prefactura_validacion_solicitud
           (id,prefactura_id,proceso_id,revision_prefactura,huella_prefactura,factura_id,
            tipo_documento,snapshot,estado,solicitante_id)
           VALUES (1,231,1,1,REPEAT('0',64),23,'prefactura','{}','aprobada',1)""")
    sql("""INSERT INTO fc_prefactura_validacion_evento (solicitud_id,usuario_id,tipo,datos)
           VALUES (1,1,'decision',JSON_OBJECT('estado','aprobada'))""")
    sql("INSERT INTO fc_relacion (id,fc_factura_id,cat_sat_tipo_relacion_id,status) VALUES (231,23,1,'activo')")
    sql("INSERT INTO fc_factura_relacionada (fc_relacion_id,fc_factura_id,status) VALUES (231,1,'activo')")
    relacion = {'cat_sat_tipo_relacion_id': 1, 'documento_relacionado_id': 1}
    _, aprobada = pide('facturas/23')
    cabeceras = {'If-Match': aprobada['ETag'], 'Idempotency-Key': 'rf04-relacion-alta'}

    rechazada = registra_bloqueos(sql, lambda: pide('facturas/23/relaciones', 409, 'POST',
                                                    cabeceras, datos=relacion))
    assert rechazada['codigo'] == 'PROPUESTA_REQUERIDA'

    baja, _ = pide('facturas/23/relaciones/231', 409, 'DELETE',
                   {**cabeceras, 'Idempotency-Key': 'rf04-relacion-baja'})
    assert baja['codigo'] == 'PROPUESTA_REQUERIDA'
    legado = registra_bloqueos(sql, lambda: pide('facturas/23/relaciones', 409, 'POST',
                                                datos=relacion, contrato=False))
    assert legado['mensaje'] == rechazada['mensaje']
    baja_legado, _ = pide('facturas/23/relaciones/231', 409, 'DELETE', contrato=False)
    assert baja_legado['mensaje'] == baja['mensaje']
    assert sql('SELECT id FROM fc_relacion WHERE fc_factura_id=23') == '231'
    assert sql('SELECT fc_factura_id FROM fc_factura_relacionada WHERE fc_relacion_id=231') == '1'
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api WHERE factura_id=23') == '0'
    _, sin_cambios = pide('facturas/23')
    assert sin_cambios['ETag'] == aprobada['ETag']

    _, libre = pide('facturas/24')
    guardada, nueva = pide('facturas/24/relaciones', 201, 'POST',
                           {'If-Match': libre['ETag'], 'Idempotency-Key': 'rf04-relacion-libre'},
                           datos=relacion)
    assert guardada['factura_id'] == 24 and nueva['ETag'] != libre['ETag']
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api WHERE factura_id=24') == '1'


def registra_bloqueos(sql, solicita):
    # El laboratorio MySQL y su registro sólo reciben datos sintéticos.
    sql("SET GLOBAL log_output='TABLE'; TRUNCATE mysql.general_log; SET GLOBAL general_log=ON")
    try:
        respuesta, _ = solicita()
    finally:
        sql('SET GLOBAL general_log=OFF')
    orden = sql("""SELECT CASE WHEN argument LIKE '%FROM fc_prefactura_validacion_config%'
                    THEN 'politica' ELSE 'factura' END
                  FROM mysql.general_log WHERE command_type='Execute'
                    AND argument LIKE '%FOR UPDATE'
                    AND (argument LIKE '%FROM fc_prefactura_validacion_config %'
                         OR argument REGEXP 'FROM fc_factura (f )?WHERE (f[.])?id=')
                  ORDER BY event_time""").splitlines()
    assert orden and orden[0] == 'politica' and 'factura' in orden, orden
    return respuesta


if __name__ == '__main__':
    LAB['main'](BASE, prueba, (
        '../../../pruebas/emision_api/fixture.sql','fc_emision_operacion_api.sql','fc_cancelacion_api.sql',
        'fc_prefactura_validacion.sql','fc_factura_revision.sql',
    ))
