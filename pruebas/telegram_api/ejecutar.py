#!/usr/bin/env python3
"""Prueba HTTP de delegación con MySQL efímero, sin operaciones fiscales."""
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
from pathlib import Path
import runpy
from urllib.error import HTTPError
from urllib.request import Request, urlopen

BASE = Path(__file__).resolve().parent
LAB = runpy.run_path(str(BASE.parent / 'clientes_api' / 'ejecutar.py'))
BASE_API = '/api/v1/'
ADMIN = 'api-' + 'a' * 64
LECTURA = 'api-' + 'b' * 64
TELEGRAM = '9223372036854775808'
OTRO = '99'
VINCULO = f'telegram/vinculos/{TELEGRAM}'
USUARIOS = 'telegram/usuarios'


def prueba(origen, sql, interfaz, token_otro):
    sql(f"INSERT INTO fc_telegram_config VALUES (1,'{interfaz}')")
    sql('INSERT INTO fc_telegram_alcance VALUES (1,2,1),(1,7,1),(1,8,1),(1,10,1)')

    def pide(ruta, esperado=200, metodo='GET', cuerpo=None, token=ADMIN, hdr=None):
        cabeceras = dict(hdr or {})
        if token is not None:
            cabeceras['Authorization'] = f'Bearer {token}'
        datos = None
        if cuerpo is not None:
            cabeceras['Content-Type'] = 'application/json'
            datos = json.dumps(cuerpo).encode()
        req = Request(origen + (ruta if ruta.startswith('/') else BASE_API + ruta), data=datos, headers=cabeceras, method=metodo)
        try:
            resp = urlopen(req, timeout=10)
        except HTTPError as error:
            resp = error
        with resp:
            resultado = json.load(resp)
            assert resp.status == esperado, (ruta, resp.status, esperado, resultado)
            assert resp.headers['Cache-Control'] == 'no-store'
            assert resultado.get('exito') == (esperado < 300), (ruta, resultado)
            return resultado, resp.headers

    pide(USUARIOS,401,token=None)
    pide(USUARIOS,401,token='api-'+'c'*64)
    pide(USUARIOS,403,token=LECTURA)
    pide('facturas',403,token='api-'+'9'*64)
    if token_otro:
        pide('facturas',401,token=token_otro)
    lista, _ = pide(USUARIOS+'?limite=1')
    assert lista['interfaz'] == interfaz and lista['registros'][0]['id']=='2' and lista['pagina_siguiente']==2
    pagina2, _ = pide(USUARIOS+'?limite=1&pagina=2')
    assert pagina2['registros'][0]['id']=='7' and pagina2['pagina_siguiente'] is None
    sin_coincidencia, _ = pide(USUARIOS+'?q=%25')
    assert sin_coincidencia['registros']==[]
    pide(USUARIOS+'/8/permisos',404)
    pide(USUARIOS+'/10/permisos',404)
    permisos, _ = pide(USUARIOS+'/2/permisos')
    assert 'facturas.consultar' in permisos['permisos'] and 'facturas.timbrar' not in permisos['permisos']
    alta = {'alta_id':'125','usuario_id':'2','revision_permisos':permisos['revision_permisos']}
    hdr_alta = {'If-None-Match':'*','Idempotency-Key':'alta-ficticia'}
    with ThreadPoolExecutor(max_workers=2) as pool:
        operaciones = list(pool.map(lambda _: pide(VINCULO,metodo='PUT',cuerpo=alta,hdr=hdr_alta),range(2)))
    vinculada, h = operaciones[0]
    assert vinculada == operaciones[1][0]
    assert vinculada['telegram_id']==TELEGRAM and vinculada['interfaz']==interfaz
    assert vinculada['usuario']['id']=='2' and h['ETag']==vinculada['etag']
    assert sql('SELECT COUNT(*) FROM fc_telegram_operacion')=='1'
    pide(VINCULO,409,metodo='PUT',cuerpo={**alta,'alta_id':'999'},hdr=hdr_alta)
    leida, _ = pide(VINCULO)
    assert leida['revision']==vinculada['revision'] and leida['usuario']['id']=='2'

    def sesion(datos, tel):
        cuerpo={'telegram_id':tel,'alta_id':datos['alta_id'],'revision':datos['revision']}
        r, _ = pide(f"telegram/vinculos/{datos['vinculo_id']}/sesiones",201,metodo='POST',cuerpo=cuerpo)
        assert r['interfaz']==interfaz and r['expira_en'].endswith('Z')
        return r['session_id']

    otra_vinculada, _ = pide('telegram/vinculos/'+OTRO,metodo='PUT',cuerpo=alta,
        hdr={**hdr_alta,'Idempotency-Key':'otro-titular-ficticio'})
    t1=sesion(vinculada,TELEGRAM)
    permisos_amplios, _ = pide(USUARIOS+'/7/permisos')
    actualizada, _ = pide('telegram/vinculos/'+OTRO,metodo='PUT',
        cuerpo={**alta,'usuario_id':'7','revision_permisos':permisos_amplios['revision_permisos']},
        hdr={'If-Match':otra_vinculada['etag'],'Idempotency-Key':'operador-amplio-ficticio'})
    t2=sesion(actualizada,OTRO)
    assert t1 != t2 and t1.startswith('dlg-') and len(t1)==68
    assert {'facturas.timbrar','facturas.cancelar'}.issubset(permisos_amplios['permisos'])
    assert sql(f"SELECT COUNT(*) FROM fc_telegram_sesion WHERE token_hash='{hashlib.sha256(t1.encode()).hexdigest()}'")=='1'
    assert sql("SELECT COUNT(*) FROM adm_session WHERE name LIKE 'dlg-%'")=='0'
    pide(USUARIOS,403,token=t1)
    pide('/api/sesion',403,metodo='POST',token=t1,cuerpo={'user':'dato ficticio','password':'dato ficticio'})
    pide('/index.php?ws=1&seccion=fc_factura&accion=lista',403,token=t1)
    pide('telegram/vinculos/'+actualizada['vinculo_id']+'/sesiones',403,metodo='POST',cuerpo={},token=t1)
    pide('notas-credito',403,token=t1)
    pide('facturas?session_id=ignorame',401,token=t1)
    for token, actor in [(t1,2),(t2,7)]:
        _, aut = pide('facturas/1',token=token,hdr={'X-Usuario-Id':'1'})
        aud=aut['X-Audit-Id']
        assert sql(f"SELECT CONCAT(usuario_id,':',integrador_id,':',http_estado) FROM fc_telegram_uso WHERE id='{aud}'")==f'{actor}:1:200'
    cancelacion = 'CAN-' + 'a' * 32
    sql("INSERT INTO fc_cancelacion_api (id,fc_factura_id,adm_usuario_id,uuid,motivo_id,motivo,estado,consultada_en) "
        f"VALUES ('{cancelacion}',1,7,'00000000-0000-4000-8000-000000000001',1,'02','PENDIENTE',NOW())")
    canc, _ = pide('cancelaciones/'+cancelacion,token=t2)
    assert canc['estado']=='PENDIENTE'
    pide('cancelaciones/'+cancelacion,403,token=t1)
    sql('UPDATE adm_accion_grupo SET status="inactivo" WHERE adm_grupo_id=7 AND adm_accion_id=22')
    pide('cancelaciones/'+cancelacion,403,token=t2)

    hdr_fiscal={'X-Contrato-Emision':'1','Idempotency-Key':'lectura-no-emite','If-Match':'"'+'0'*64+'"'}
    pide('facturas/3/timbrados',403,metodo='POST',token=t1,hdr=hdr_fiscal,cuerpo={'referencia_revision':'0'*64})
    pide('facturas/1/cancelaciones',403,metodo='POST',token=t1,hdr=hdr_fiscal,
        cuerpo={'motivo':'02','uuid':'00000000-0000-4000-8000-000000000001','uuid_sustitucion':None,
                'version':'v1','confirmar':True,'referencia_confirmacion':'0'*64})

    sql('UPDATE adm_accion_grupo SET status="inactivo" WHERE adm_grupo_id=7 AND adm_accion_id=4')
    vigentes, _ = pide(USUARIOS+'/7/permisos')
    assert vigentes['revision_permisos'] != permisos_amplios['revision_permisos'] and 'facturas.timbrar' not in vigentes['permisos']
    pide('facturas/3/timbrados',403,metodo='POST',token=t2,hdr=hdr_fiscal,cuerpo={'referencia_revision':'0'*64})
    sql('UPDATE adm_usuario SET adm_grupo_id=2 WHERE id=7')
    nuevas, _ = pide(USUARIOS+'/7/permisos')
    assert nuevas['grupo']['id']=='2' and nuevas['revision_permisos']!=permisos_amplios['revision_permisos']
    pide('facturas/1',token=t2)
    sql('UPDATE adm_usuario SET status="inactivo" WHERE id=7')
    pide('facturas/1',401,token=t2)

    r, _ = pide(VINCULO,metodo='DELETE',hdr={'If-Match':vinculada['etag'],'Idempotency-Key':'baja-ficticia'})
    assert r['estado']=='revocado'
    pide('facturas/1',401,token=t1)
    pide(VINCULO,412,metodo='DELETE',hdr={'If-Match':vinculada['etag'],'Idempotency-Key':'baja-obsoleta'})
    reingreso, _ = pide(VINCULO,metodo='PUT',cuerpo={**alta,'alta_id':'126'},
        hdr={**hdr_alta,'Idempotency-Key':'alta-nueva-ficticia'})
    assert reingreso['vinculo_id']!=vinculada['vinculo_id']
    t3=sesion(reingreso,TELEGRAM)
    pide('facturas/1',token=t3)
    sql('UPDATE fc_telegram_sesion SET expira_en=UTC_TIMESTAMP(6)')
    pide('facturas/1',401,token=t3)
    assert sql("SELECT COUNT(*) FROM fc_telegram_vinculo WHERE telegram_id='"+TELEGRAM+"'")=='2'
    reciente=sesion(reingreso,TELEGRAM)
    pide('facturas/1',token=reciente)
    otra_interfaz = 'k3' if interfaz == 'ivitec' else 'ivitec'
    sql(f"UPDATE fc_telegram_config SET interfaz='{otra_interfaz}'")
    pide('facturas/1',401,token=reciente)
    sql(f"UPDATE fc_telegram_config SET interfaz='{interfaz}'")
    pide('facturas/1',token=reciente)
    print(f'PASS_TELEGRAM_API {interfaz}: alcance, roles, replay, auditoría, cambio de grupo, revocación y expiración')
    return reciente


if __name__ == '__main__':
    assert __debug__, 'La suite requiere aserciones.'
    tokens=[]
    for instalacion in ('ivitec','k3'):
        LAB['main'](BASE, lambda http, sql: tokens.append(prueba(http,sql,instalacion,tokens[0] if tokens else None)),
                    ('fc_telegram_delegacion_api.sql','fc_cancelacion_api.sql'))
