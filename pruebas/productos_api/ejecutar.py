#!/usr/bin/env python3
"""Contrato HTTP de productos sobre MySQL aislado y datos ficticios."""
import json
from pathlib import Path
import runpy
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
LAB = runpy.run_path(str(BASE.parent / 'clientes_api' / 'ejecutar.py'))


def prueba(origen, sql):
    total = 0

    def pide(ruta='', estado=200, metodo='GET', datos=None, sesion='a', **headers):
        nonlocal total
        headers['Accept'] = 'application/json'
        if sesion is not None:
            headers['Authorization'] = f'Bearer api-{"".join([sesion] * 64)}'
        cuerpo = None
        if datos is not None:
            headers['Content-Type'] = 'application/json'
            cuerpo = json.dumps(datos).encode()
        solicitud = Request(origen + '/api/v1/productos' + ruta, data=cuerpo, method=metodo, headers=headers)
        try:
            respuesta = urlopen(solicitud, timeout=15)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            contenido = json.load(respuesta)
            assert respuesta.status == estado, (ruta, estado, respuesta.status, contenido)
            assert contenido['exito'] == (estado < 300), (ruta, contenido)
            assert respuesta.headers['Cache-Control'] == 'no-store'
            if estado >= 400:
                assert contenido['codigo'] and contenido['mensaje'], contenido
            total += 1
            return contenido, respuesta.headers

    pide(sesion=None, estado=401)
    pide(sesion='c', estado=401)
    pide('/1/estado', metodo='PATCH', estado=403, sesion='b', datos={'status':'inactivo'})
    caps,_ = pide('/capacidades', sesion='b')
    assert caps['capacidades']['buscar'] and not caps['capacidades']['desactivar']
    pide('?descripccion=servicio', estado=400)
    pide('?precio_min=-1', estado=400)
    lista,_ = pide('?descripcion=soporte&status=activo&precio_min=100&limite=5&offset=0')
    assert [r['id'] for r in lista['registros']] == [1] and lista['siguiente'] is None
    lista,_ = pide('?precio_cero=1&status=inactivo')
    assert [r['id'] for r in lista['registros']] == [3]
    lista,_ = pide('?q=SERV&orden=precio_desc&limite=1')
    assert lista['registros'][0]['id'] == 1 and lista['siguiente'] == 1
    lista,_ = pide('?q=SERV&orden=precio_desc&limite=1&offset=1')
    assert lista['registros'][0]['id'] == 2
    catalogo,_ = pide('/catalogos/claves-sat?q=Soporte')
    assert catalogo['registros'][0]['codigo'] == '81111800'
    pide('/catalogos/tabla-privada', estado=404)
    validar,_ = pide('/validar', metodo='POST', datos={'operacion':'alta','datos':{}})
    assert not validar['listo_para_guardar'] and 'codigo' in validar['faltantes']
    assert sql('SELECT COUNT(*) FROM com_producto') == '3'
    _,h1 = pide('/1')
    impacto,_ = pide('/1?incluir=impacto_eliminacion')
    assert not impacto['puede_eliminar'] and impacto['dependencias']['facturas'] == 1
    pide('/1', metodo='DELETE', estado=409, **{'If-Match':h1['ETag']})
    pide('/2', metodo='DELETE', estado=412)
    _,h2 = pide('/2')
    etag = h2['ETag']
    pide('/2/estado', metodo='PATCH', estado=412, datos={'status':'inactivo'})
    cambio,h = pide('/2/estado', metodo='PATCH', datos={'status':'inactivo'}, **{
        'If-Match':etag,'Idempotency-Key':'pedido-baja-2'})
    assert cambio['status'] == 'inactivo' and h['ETag'] != etag
    repetido,_ = pide('/2/estado', metodo='PATCH', datos={'status':'inactivo'}, **{
        'If-Match':etag,'Idempotency-Key':'pedido-baja-2'})
    assert cambio == repetido
    pide('/2/estado', metodo='PATCH', estado=409, datos={'status':'activo'}, **{
        'If-Match':etag,'Idempotency-Key':'pedido-baja-2'})
    pide('/2/estado', metodo='PATCH', estado=412, datos={'status':'activo'}, **{'If-Match':etag})
    _,h = pide('/2/estado', metodo='PATCH', datos={'status':'activo'}, **{'If-Match':h['ETag']})
    pide('/2', metodo='DELETE', **{'If-Match':h['ETag']})
    pide('/2', estado=404)
    historial,_ = pide('/2/historial')
    assert [r['operacion'] for r in historial['registros']] == ['eliminacion','reactivacion','baja']
    pide('/1/precios', sesion='b', estado=403)
    precios,_ = pide('/1/precios')
    assert [r['id'] for r in precios['registros']] == ['base']
    precio,h = pide('/1/precios/base')
    assert precio['registro']['precio'] == '100.50' and h['ETag']
    pide('/1/precios/base/estado', metodo='GET', estado=405)
    pide('/1/precios/cliente%3A999', estado=404)
    simulado,_ = pide('/1/precios/validar', metodo='POST', datos={
        'operacion':'alta','tipo':'general_vigencia','precio':'98.00','fecha_inicio':'2030-01-01',
    })
    assert simulado['listo_para_guardar'] and simulado['precio_propuesto'] == '98.00'
    assert simulado['precio_resultante'] == '98.00' and simulado['diferencia'] == '-2.50'
    assert sql('SELECT COUNT(*) FROM com_precio_producto_vigencia') == '0'
    pide('/1/precios?desconocido=1', estado=400)
    futuro = {'tipo':'general_vigencia','precio':'98.00','fecha_inicio':'2030-01-01','fecha_fin':'2030-03-31'}
    pide('/1/precios', metodo='POST', estado=403, sesion='b', datos=futuro)
    alta,_ = pide('/1/precios', metodo='POST', estado=201, datos=futuro, **{'Idempotency-Key':'programar-precio-1'})
    ruta = '/1/precios/' + alta['registro']['id']
    assert alta['registro']['estado_vigencia'] == 'programado'
    repetido,_ = pide('/1/precios', metodo='POST', estado=201, datos=futuro, **{'Idempotency-Key':'programar-precio-1'})
    assert repetido == alta and sql('SELECT COUNT(*) FROM com_precio_producto_vigencia') == '1'
    pide('/1/precios', metodo='POST', estado=409, datos=futuro)
    invalido,_ = pide('/1/precios/validar', metodo='POST', datos=futuro)
    assert not invalido['listo_para_guardar'] and invalido['conflictos'][0]['codigo'] == 'VIGENCIA_SOLAPADA'
    detalle,h = pide(ruta)
    assert detalle['registro']['id'] == alta['registro']['id'] and h['ETag']
    modificado,h = pide(ruta, metodo='PATCH', datos={'precio':'93.00'}, **{'If-Match':h['ETag']})
    assert modificado['registro']['precio'] == '93.00'
    pide(ruta + '/estado', metodo='PATCH', estado=412, datos={'status':'inactivo'})
    anterior = h['ETag']
    desactivado,h = pide(ruta + '/estado', metodo='PATCH', datos={'status':'inactivo'}, **{'If-Match':anterior})
    assert desactivado['registro']['estado_vigencia'] == 'inactivo'
    pide(ruta + '/estado', metodo='PATCH', estado=412, datos={'status':'activo'}, **{'If-Match':anterior})
    inactivos,_ = pide('/1/precios?estado_vigencia=inactivo')
    assert [r['id'] for r in inactivos['registros']] == [alta['registro']['id']]
    reactivado,_ = pide(ruta + '/estado', metodo='PATCH', datos={'status':'activo'}, **{'If-Match':h['ETag']})
    assert reactivado['registro']['estado_vigencia'] == 'programado'
    sql("INSERT INTO cat_sat_traslado_conf VALUES (100,1,1,1,1,'activo')")
    simulacion,_ = pide('/1/precio-aplicable?fecha=2030-03-31&cantidad=2')
    assert simulacion['origen_precio'] == 'general_vigencia'
    assert (simulacion['precio_aplicable'], simulacion['subtotal'], simulacion['impuestos_trasladados'], simulacion['total']) == (
        '93.00', '186.00', '29.76', '215.76')
    historico,_ = pide('/1/precio-aplicable?fecha=2000-01-01&cantidad=1.0099')
    assert historico['historico_reconstruido'] is False and historico['advertencias']
    assert (historico['subtotal'], historico['impuestos_trasladados'], historico['total']) == ('101.50', '16.24', '117.74')
    pide('/1/precio-aplicable?cantidad=0', estado=400)
    sql('DELETE FROM cat_sat_traslado_conf WHERE id=100')
    solicitud_individual = {**futuro, 'tipo':'cliente_vigencia', 'com_cliente_id':1, 'precio':'85.00'}
    individual,_ = pide('/1/precios', metodo='POST', estado=201, datos=solicitud_individual,
        **{'Idempotency-Key':'precio-individual-1'})
    ruta_individual = '/1/precios/' + individual['registro']['id']
    sql("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_grupo_id=1 AND adm_accion_id=19")
    visibles,_ = pide('/1/precios')
    assert all(r['com_cliente_id'] is None for r in visibles['registros'])
    pide(ruta_individual, estado=403)
    pide('/1/precio-aplicable?com_cliente_id=1&fecha=2030-01-02', estado=403)
    pide('/1/precios?com_cliente_id=1', estado=403)
    pide('/1/precios', metodo='POST', estado=403, datos=solicitud_individual,
        **{'Idempotency-Key':'precio-individual-1'})
    historial,_ = pide('/1/historial')
    assert all(not (r['nuevo'] or {}).get('com_cliente_id') for r in historial['registros'])
    sql("UPDATE adm_accion_grupo SET status='activo' WHERE adm_grupo_id=1 AND adm_accion_id=19")
    _,h = pide('/1/impuestos')
    assert sql('SELECT COUNT(*) FROM fc_partida WHERE com_producto_id=1') == '1'

    alta_datos = {'codigo':'SERV-NUEVO','descripcion':'Producto nuevo ficticio','precio':'130.00'}
    alta,h = pide(metodo='POST', estado=201, datos=alta_datos)
    ruta_nueva = '/' + str(alta['id'])
    assert alta['registro']['codigo_sat'] == '81111800'
    pide(metodo='POST', estado=409, datos=alta_datos)
    etag = h['ETag']
    cambio,h = pide(ruta_nueva, metodo='PATCH', datos={'descripcion':'Producto revisado ficticio'}, **{'If-Match':etag})
    assert cambio['registro']['precio'] == '130.00' and h['ETag'] != etag
    pide(ruta_nueva, metodo='PATCH', datos={'precio':'1.00'}, estado=412, **{'If-Match':etag})
    cambio,h = pide(ruta_nueva, metodo='PUT', datos={'codigo':'SERV-ACTUALIZADO'})
    assert cambio['registro']['descripcion'] == 'Producto revisado ficticio'
    configuracion = {'cat_sat_obj_imp_id':2,'cat_sat_conf_imps_id':2}
    preview,_ = pide(ruta_nueva + '/impuestos/validar', metodo='POST', datos=configuracion)
    assert preview['listo_para_guardar'] and len(preview['agregar']['traslados']) == 1
    assert sql(f"SELECT cat_sat_conf_imps_id FROM com_producto WHERE id={alta['id']}") == '1'
    actualizado,h = pide(ruta_nueva + '/impuestos', metodo='PATCH', datos=configuracion, **{'If-Match':h['ETag']})
    assert actualizado['configuracion_impuestos']['id'] == 2
    sql(f"INSERT INTO fc_conf_aut_producto VALUES (50,{alta['id']},1,1,'activo')")
    pide(ruta_nueva + '/estado', metodo='PATCH', datos={'status':'inactivo'}, estado=409, **{'If-Match':h['ETag']})

    registro = json.loads((BASE / 'registro.json').read_text())
    assert total == registro['peticiones_esperadas'], (total, registro)
    print(f'PASS_PRODUCTOS_API {total} peticiones con datos ficticios')


if __name__ == '__main__':
    LAB['main'](BASE, prueba, ('com_producto_operacion_api.sql','precios_producto_vigencia.sql','com_producto_precio_estado.sql'))
