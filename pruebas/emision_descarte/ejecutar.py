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
    def pide(ruta, http=200, metodo='GET', cabeceras=None, sesion='a'):
        req = Request(origen + '/api/v1/' + ruta, method=metodo, headers={
            'Authorization': 'Bearer api-' + sesion * 64,
            'X-Contrato-Emision': '1', **(cabeceras or {}),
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
    sql('CREATE TABLE fc_prefactura_factura (id INT PRIMARY KEY,factura_id INT NOT NULL,INDEX(factura_id))')
    sql('INSERT INTO fc_prefactura_factura VALUES (1,23)')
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
    print('PASS_EMISION_DESCARTE')


if __name__ == '__main__':
    LAB['main'](BASE, prueba, (
        '../../../pruebas/emision_api/fixture.sql','fc_emision_operacion_api.sql','fc_cancelacion_api.sql',
    ))
