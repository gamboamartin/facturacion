#!/usr/bin/env python3
"""Prueba el enlace con el laboratorio privado de Medición y el expediente RF-04."""
import base64
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import subprocess
import sys
import tempfile

BASE = Path(__file__).resolve().parent
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql
from aguaban_operacion.ejecutar import captura_borrador, php, servidor, lectura, envio_archivo, peticion


def dominio(socket, fase, *argumentos):
    salida = subprocess.check_output(['php', str(BASE / 'probar.php'), str(socket), fase,
                                      *map(str, argumentos)], text=True, timeout=60)
    return json.loads(salida)


def cierre_con_evidencia(base, token):
    lecturas = [('2026-11-30', 1000), ('2026-12-01', 1024), ('2026-12-02', 1040)]
    for numero, (fecha, acumulado) in enumerate(lecturas, 1):
        registro = lectura(base, token, fecha, acumulado, numero)
    url = base + f'/lecturas/{registro["id"]}/evidencias'
    foto = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aB1sAAAAASUVORK5CYII=')
    video = base64.b64decode((BASE.parent / 'aguaban_captura/fixture_mp4.b64').read_bytes())
    archivos = [envio_archivo(url, token, nombre, contenido)['id']
                for nombre, contenido in [('campo.png', foto), ('campo.mp4', video)]]
    cierre = peticion(base + '/puntos/901/cierres', 201, token, 'POST',
                      {'desde': '2026-12-01', 'hasta': '2026-12-02'})
    assert cierre['volumen_m3'] == '40.000'
    assert len(cierre['snapshot']['registros']) == 2
    assert [e['id'] for e in cierre['snapshot']['evidencias']] == archivos
    return cierre['id'], archivos


def revisar(base, token, socket, expediente, cierre, prefactura, archivos):
    url = base + f'/cierres/{cierre}'
    opciones = peticion(url + '/prefactura', 200, token)
    assert opciones['prefactura_id'] == prefactura
    assert [e['id'] for e in opciones['evidencias']] == archivos
    datos = {'asignaciones': {str(archivo): {'etapa': 'OPS'} for archivo in archivos}}
    peticion(url + '/solicitud', 404, token, 'POST', {'asignaciones': {'999': {'etapa': 'OPS'}}})
    primero = peticion(url + '/solicitud', 201, token, 'POST', datos)['solicitud_id']
    assert php('inspeccionar.php', socket, 'devolver', primero, expediente)['estado'] == 'devuelta'
    assert peticion(url + '/prefactura', 200, token)['solicitud_estado'] == 'devuelta'
    segundo = peticion(url + '/solicitud', 201, token, 'POST', datos)['solicitud_id']
    assert segundo != primero
    assert php('inspeccionar.php', socket, 'aprobaciones', segundo, expediente) == {
        'contabilidad_antes': False, 'contabilidad_despues': True, 'estado': 'aprobada',
    }
    assert peticion(url + '/prefactura', 200, token)['solicitud_estado'] == 'aprobada'


def comprobar_tarifa_futura_y_captura_manual(base, token, socket):
    fecha = '2026-12-03'
    lectura(base, token, fecha, '1041.234', 4)
    cierre = peticion(base + '/puntos/901/cierres', 201, token, 'POST', {'desde': fecha, 'hasta': fecha})
    assert cierre['volumen_m3'] == '1.234'
    vista = dominio(socket, 'futura', cierre['id'])
    assert vista['fecha_tarifa'] == fecha and vista['regla']['precio_m3'] == '2.345678'
    assert vista['importe_servicio'] == '2.8946'
    partida = vista['captura']['partidas'][0]
    assert partida['cantidad'] == '1.000000' and partida['valor_unitario'] == '2.894600'
    # La captura anterior sigue tomando el volumen de la medición, aun con el enlace instalado.
    datos = captura_borrador(1)
    datos['captura']['partidas'][0]['com_producto_id'] = 2
    url = base + f'/cierres/{cierre["id"]}/prefactura'
    manual = peticion(url, 201, token, 'POST', datos)
    catalogo = peticion(base + '/puntos/901/prefacturas', 200, token)['registros']
    creada = next(fila for fila in catalogo if fila['id'] == manual['prefactura_id'])
    assert creada['partidas'][0]['cantidad'] == '1.234000'
    fecha = '2026-12-04'
    lectura(base, token, fecha, '1041.235', 5)
    cierre = peticion(base + '/puntos/901/cierres', 201, token, 'POST', {'desde': fecha, 'hasta': fecha})
    assert cierre['volumen_m3'] == '0.001' and dominio(socket, 'minima', cierre['id'])


def prueba(socket, privado):
    tokens = php('preparar.php', socket)
    casos = dominio(socket, 'configurar')
    with servidor(socket, privado) as (base, expediente):
        cierre, archivos = cierre_con_evidencia(base, tokens['operador'])
        casos.append('cierre_de_dos_intervalos_con_soportes')
        huella = dominio(socket, 'previsualizar', cierre)
        with ThreadPoolExecutor(max_workers=2) as agentes:
            peticiones = [agentes.submit(dominio, socket, 'generar', cierre, huella) for _ in range(2)]
            altas = [tarea.result() for tarea in peticiones]
        assert sorted(alta['reutilizado'] for alta in altas) == [False, True]
        assert altas[0]['prefactura_id'] == altas[1]['prefactura_id']
        datos = dominio(socket, 'comprobar', cierre, huella)
        casos.extend(datos['casos'])
        revisar(base, tokens['operador'], socket, expediente, cierre, datos['prefactura'], archivos)
        casos.append('rf04_rechazo_reenvio_y_aprobacion')
        comprobar_tarifa_futura_y_captura_manual(base, tokens['operador'], socket)
        casos.extend(dominio(socket, 'factura', cierre, datos['prefactura']))
    return casos


if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('La prueba requiere aserciones activas.')
    with laboratorio_mysql() as conexion, tempfile.TemporaryDirectory(prefix='aguaban-enlace-qa-') as carpeta:
        realizados = prueba(conexion, Path(carpeta))
    esperados = json.loads((BASE / 'registro.json').read_text())['casos']
    if realizados != esperados:
        raise RuntimeError('Identidades de la prueba de enlace distintas al registro.')
    print(f'PASS_AGUABAN_ENLACE {len(realizados)} casos en MySQL efímero y RF-04 local')
