#!/usr/bin/env python3
"""Contrato de emisión por HTTP y MySQL aislados, sin PAC, SMTP ni escrituras fiscales."""
import json
from pathlib import Path
import runpy
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
LAB = runpy.run_path(str(BASE.parent / 'clientes_api' / 'ejecutar.py'))


def prueba(origen, sql):
    verificadas = 0

    def pide(ruta, esperado=200, metodo='GET', datos=None, sesion='a', **headers):
        nonlocal verificadas
        if sesion is not None:
            headers['Authorization'] = f'Bearer api-{sesion * 64}'
        cuerpo = None
        if datos is not None:
            headers['Content-Type'] = 'application/json'
            cuerpo = json.dumps(datos).encode()
        req = Request(origen + '/api/v1/' + ruta, data=cuerpo, method=metodo, headers=headers)
        try:
            resp = urlopen(req, timeout=10)
        except HTTPError as exc:
            resp = exc
        with resp:
            resultado = json.load(resp)
            assert resp.status == esperado, (ruta, resp.status, esperado, resultado)
            assert resultado['exito'] == (esperado < 300), resultado
            assert resp.headers.get('Cache-Control') == 'no-store'
            verificadas += 1
            return resultado, resp.headers

    pide('facturas/capacidades', 401, sesion=None)
    pide('facturas/capacidades', 401, sesion='c')
    pide('facturas/capacidades', 403, sesion='b')
    caps, _ = pide('facturas/capacidades')
    assert caps['capacidades']['guardar_borrador'] and caps['capacidades']['timbrar'] and caps['acl_fiscal']['timbrar']
    assert caps['multimoneda'] and not caps['vista_previa']
    catalogo, _ = pide('facturas/catalogos/monedas?limite=1')
    assert catalogo['registros'][0]['codigo'] == 'MXN' and catalogo['siguiente'] == 1
    tipos, _ = pide('facturas/catalogos/tipos-relacion')
    assert tipos['registros'][0]['codigo'] == '04'
    pide('facturas/catalogos/tabla-privada', 404)
    pide('facturas/catalogos/monedas?otro=1', 400)
    pide('facturas/validar', 405)
    parcial, _ = pide('facturas/validar', metodo='POST', datos={'operacion': 'alta', 'datos': {}})
    assert not parcial['listo_para_guardar'] and len(parcial['faltantes']) == 7
    legacy, original = pide('facturas/3')
    assert legacy['registro']['uuid'] is None and 'version' not in legacy and 'ETag' not in original
    contrato = {'X-Contrato-Emision': '1'}
    nueva, cab = pide('facturas/3', **contrato)
    assert nueva['registro'] == legacy['registro'] and cab['ETag'] == f'"{nueva["version"]}"'
    pide('facturas/5', 404, **contrato)
    pide('facturas/3', 412, metodo='DELETE', **{**contrato, 'Idempotency-Key': 'fixture-1'})
    pide('facturas/3', 400, metodo='DELETE', **{**contrato, 'If-Match': cab['ETag']})
    borrador, _ = pide('facturas/3/timbrados')
    assert borrador['estado'] == 'ALTA'
    pide('facturas/3/timbrados', 400, metodo='POST', datos={'referencia_revision':'ficticia'}, **contrato)
    intento, _ = pide('timbrados/TIM-3-' + '9' * 32)
    assert intento['estado'] == 'ENVIADO' and intento['uuid'] is None
    pide('timbrados/TIM-3-' + '7' * 32, 404)
    pide('facturas/3', 409, metodo='DELETE', **{**contrato, 'If-Match': cab['ETag'], 'Idempotency-Key': 'fixture-2'})
    pide('cancelaciones/CAN-' + '0' * 32 + '/acuse', 403)
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api') == '0'

    _, consulta = pide('facturas/21', **contrato)
    modificacion = {**contrato, 'If-Match': consulta['ETag'], 'Idempotency-Key': 'relacion-ficticia'}
    relacion = {'cat_sat_tipo_relacion_id': 1, 'documento_relacionado_id': 1}
    guardada, modificada = pide('facturas/21/relaciones', 201, metodo='POST', datos=relacion, **modificacion)
    assert guardada['factura_id'] == 21 and modificada['ETag'] != consulta['ETag']
    repetida, _ = pide('facturas/21/relaciones', 201, metodo='POST', datos=relacion, **modificacion)
    assert repetida == guardada
    otra = {**relacion, 'documento_relacionado_id': 2}
    conflicto, _ = pide('facturas/21/relaciones', 409, metodo='POST', datos=otra, **modificacion)
    assert conflicto['codigo'] == 'IDEMPOTENCIA_CONFLICTO'
    obsoleta, _ = pide('facturas/21/relaciones', 412, metodo='POST', datos=otra,
                       **{**modificacion, 'Idempotency-Key': 'intento-obsoleto'})
    assert obsoleta['codigo'] == 'VERSION_DESACTUALIZADA'
    historial, _ = pide('facturas/21/historial?accion=fc_relacion_alta_bd')
    assert historial['registros'][0]['version_nueva'] == guardada['version']
    assert sql('SELECT COUNT(*) FROM fc_emision_operacion_api') == '1'
    assert sql('SELECT COUNT(*) FROM fc_relacion') == '1'
    assert sql('SELECT COUNT(*) FROM fc_factura') == '18'
    pre, etag = pide('facturas/22/prevalidar', metodo='POST', datos={})
    assert pre['listo_para_timbrar'], pre
    sello = {'referencia_revision': pre['referencia_revision']}
    http = {**contrato, 'If-Match': etag['ETag'], 'Idempotency-Key': 'timbre-ficticio'}
    emitida, _ = pide('facturas/22/timbrados', metodo='POST', datos=sello, **http)
    assert emitida['estado'] == 'TIMBRADO' and emitida['uuid'], emitida
    duplicada, _ = pide('facturas/22/timbrados', metodo='POST', datos=sello, **http)
    assert duplicada == emitida
    pide('facturas/22/timbrados', 409, metodo='POST', datos={'referencia_revision':'0'*64}, **http)
    assert sql('SELECT COUNT(*) FROM emision_pac_simulado') == '1'

    remitida, etag = pide('facturas/23/prevalidar', metodo='POST', datos={})
    assert remitida['listo_para_timbrar'], remitida
    sello = {'referencia_revision': remitida['referencia_revision']}
    http = {**contrato, 'If-Match': etag['ETag'], 'Idempotency-Key': 'timbre-incierto',
            'X-QA-Resultado-PAC': 'incierto'}
    incierta, cabeceras = pide('facturas/23/timbrados', 202, metodo='POST', datos=sello, **http)
    assert incierta['estado'] == 'POR_VERIFICAR' and incierta['uuid'] is None
    assert cabeceras['Location'].endswith(incierta['operacion_id'])
    pide('facturas/23/timbrados', 202, metodo='POST', datos=sello, **http)
    assert sql('SELECT COUNT(*) FROM emision_pac_simulado') == '2'
    retenida, etag = pide('facturas/24/prevalidar', metodo='POST', datos={})
    assert retenida['listo_para_timbrar'], retenida
    sello = {'referencia_revision': retenida['referencia_revision']}
    fallo, _ = pide('facturas/24/timbrados', 409, metodo='POST', datos=sello,
                    **{**contrato, 'If-Match': etag['ETag'], 'Idempotency-Key':'timbre-incongruente',
                       'X-QA-Resultado-PAC':'contenido-distinto'})
    assert fallo['codigo'] == 'ENVIO_NO_CONFIRMADO'
    assert sql('SELECT COUNT(*) FROM emision_pac_simulado') == '2'
    sigue, _ = pide('facturas/24/timbrados', **contrato)
    assert sigue['estado'] == 'ERROR' and sigue['uuid'] is None
    print(f'PASS_EMISION_API {verificadas} peticiones HTTP contra MySQL ficticio')


if __name__ == '__main__':
    LAB['main'](BASE, prueba, ('fc_emision_operacion_api.sql',))
