#!/usr/bin/env python3
"""Prueba de cancelación confirmada por HTTP, con MySQL desechable y un doble de PAC."""
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import runpy
from threading import Barrier
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
LAB = runpy.run_path(str(BASE.parent / 'clientes_api' / 'ejecutar.py'))


def prueba(origen, sql):
    def pide(ruta, http=200, datos=None, cabeceras=None, sesion='a', xml=False):
        headers = {'X-Contrato-Emision': '1', 'Authorization': 'Bearer api-' + sesion * 64}
        headers.update(cabeceras or {})
        cuerpo = None
        if datos is not None:
            headers['Content-Type'] = 'application/json'
            cuerpo = json.dumps(datos).encode()
        solicitud = Request(origen + '/api/v1/' + ruta, data=cuerpo, headers=headers)
        try:
            respuesta = urlopen(solicitud, timeout=10)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            salida = respuesta.read() if xml else json.load(respuesta)
            assert respuesta.status == http, (ruta, http, respuesta.status, salida)
            return salida, respuesta.headers

    def valida(id):
        d, h = pide(f'facturas/{id}/cancelaciones/validar', datos={'motivo': '02'})
        assert d['listo_para_solicitar'] and d['referencia_confirmacion'] and d['uuid']
        assert h['ETag'] == '"' + d['version'] + '"'
        return {
            'version':'v1', 'motivo': d['motivo'], 'uuid':d['uuid'], 'uuid_sustitucion':None,
            'referencia_confirmacion':d['referencia_confirmacion'], 'confirmar':True,
        }, {'If-Match': h['ETag'], 'Idempotency-Key': f'prueba-cancelacion-{id}'}

    solicitud, encabezados = valida(1)
    ruta = 'facturas/1/cancelaciones'
    assert sql('SELECT COUNT(*) FROM fc_cancelacion_api') == '0'
    invalida, _ = pide(ruta, 422, {**solicitud, 'confirmar':False}, encabezados)
    assert invalida['codigo'] == 'CONFIRMACION_REQUERIDA'
    pide(ruta, 403, solicitud, encabezados, sesion='b')
    desfasada, _ = pide(ruta, 412, solicitud, {**encabezados, 'If-Match': '"' + '0'*64 + '"'})
    assert desfasada['codigo'] == 'VERSION_DESACTUALIZADA'
    sin_prueba, _ = pide(ruta, 409, {**solicitud, 'motivo':'03'}, encabezados)
    assert sin_prueba['codigo'] == 'CONFIRMACION_NO_COINCIDE'
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api') == '0'

    barrera = Barrier(2, timeout=4)

    def concurrente():
        barrera.wait()
        return pide(ruta, 202, solicitud, encabezados)

    with ThreadPoolExecutor(max_workers=2) as worker:
        a, b = [worker.submit(concurrente) for _ in range(2)]
        (primera, h1), (segunda, _) = a.result(), b.result()
    id = primera['operacion_id']
    assert id == segunda['operacion_id'] and primera['estado'] in ['ENVIANDO', 'PENDIENTE']
    assert h1['Location'] == '/api/v1/cancelaciones/' + id
    assert sql('SELECT SUM(llamadas) FROM qa_envio_cancelacion') == '1'
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api') == '1'
    vista, _ = pide('facturas/1/cancelaciones/validar', datos={'motivo':'02'})
    assert not vista['listo_para_solicitar'] and vista['operacion_pendiente']['operacion_id'] == id
    repetida, _ = pide(ruta, 202, solicitud, encabezados)
    assert repetida['operacion_id'] == id and repetida['estado'] == 'PENDIENTE'
    distinta, _ = pide(ruta, 409, {**solicitud, 'motivo':'03'}, encabezados)
    assert distinta['codigo'] == 'IDEMPOTENCIA_CONFLICTO'

    estado, _ = pide('cancelaciones/' + id)
    assert estado['estado'] == 'CANCELADA' and sql('SELECT etapa FROM fc_factura WHERE id=1') == 'CANCELADO'
    final, _ = pide(ruta, 200, solicitud, encabezados)
    assert final['operacion_id'] == id and final['estado'] == 'CANCELADA'
    acuse, h = pide('cancelaciones/' + id + '/acuse', xml=True)
    assert h['Content-Type'].startswith('application/xml') and solicitud['uuid'].encode() in acuse
    historial, _ = pide('facturas/1/cancelaciones')
    assert historial['registros'][0]['operacion_id'] == id

    incierta, cabeceras = valida(2)
    res, _ = pide('facturas/2/cancelaciones', 202, incierta, cabeceras)
    otra, _ = pide('facturas/2/cancelaciones', 202, incierta, cabeceras)
    assert res['operacion_id'] == otra['operacion_id'] and res['estado'] == otra['estado'] == 'POR_VERIFICAR'
    assert sql('SELECT SUM(llamadas) FROM qa_envio_cancelacion') == '2'
    assert sql('SELECT etapa FROM fc_factura WHERE id=2') == 'TIMBRADO'

    alta, h4 = valida(4)
    sql('RENAME TABLE fc_cancelacion_api TO qa_cancelacion_temporal')
    incompleta, _ = pide('facturas/4/cancelaciones', 503, alta, h4)
    assert incompleta['codigo'] == 'CANCELACION_NO_DISPONIBLE'
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api') == '2'
    sql('RENAME TABLE qa_cancelacion_temporal TO fc_cancelacion_api')
    sql('DROP TABLE fc_emision_operacion_api')
    no_instalada, _ = pide('facturas/4/cancelaciones', 503, alta, h4)
    assert no_instalada['codigo'] == 'AUDITORIA_NO_DISPONIBLE'
    assert sql('SELECT COUNT(*) FROM fc_cancelacion_api') == '2'
    print('PASS_EMISION_CANCELACION_CONFIRMADA')


if __name__ == '__main__':
    LAB['main'](BASE, prueba, ('fc_emision_operacion_api.sql', 'fc_cancelacion_api.sql'))
