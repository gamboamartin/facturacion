#!/usr/bin/env python3
"""Caracterización de generadores JS y dependencias reales. Vendor QA explícito, sin instalaciones ni red."""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

try:
    if not os.environ.get('FUENTE_VENDOR'):
        raise RuntimeError('Falta FUENTE_VENDOR: no se permite sustituirlo por un vendor implícito.')
    vendor = Path(os.environ['FUENTE_VENDOR']).resolve(strict=True)
    registro = json.loads((HERE / 'registro.json').read_text())
    fuentes = [vendor / p for p in registro['fuentes_sha256']]
    for paquete in ['js_base', 'validacion', 'errores']:
        manifiesto = json.loads((vendor / 'gamboa.martin' / paquete / 'composer.json').read_text())
        if manifiesto.get('name') != 'gamboa.martin/' + paquete:
            raise RuntimeError('El manifiesto no corresponde al paquete: ' + paquete)
    for archivo, esperado in registro['fuentes_sha256'].items():
        if sha(vendor / archivo) != esperado:
            raise RuntimeError('Fuente distinta del baseline acordado: ' + archivo)
    fuentes += [vendor / 'composer/ClassLoader.php', vendor / 'composer/autoload_psr4.php']
    fuentes += [HERE / n for n in ['ejecutar.py', 'probar_contrato.php', 'constructor_aislado.php', 'probar_navegador.js', 'registro.json', 'README.md']]
    antes = {str(p): sha(p) for p in fuentes}
    bloqueadas = ','.join(['shell_exec', 'exec', 'system', 'passthru', 'proc_open', 'popen',
                           'fsockopen', 'pfsockopen', 'stream_socket_client', 'curl_exec',
                           'curl_multi_exec', 'socket_create', 'socket_connect', 'ftp_connect', 'session_start'])
    php = ['php', '-n', '-d', 'extension=mbstring', '-d', 'display_errors=stderr',
           '-d', 'log_errors=0', '-d', 'allow_url_fopen=0', '-d', 'allow_url_include=0',
           '-d', 'disable_functions=' + bloqueadas]
    entorno = {'PATH': os.environ.get('PATH', '/usr/bin:/bin'), 'HOME': '/tmp', 'LANG': 'C.UTF-8'}
    salida_base = Path(os.environ.get('QA_OUTPUT', HERE.parents[0] / 'resultados/js-base-satis-constructor')).resolve()
    salida_base.mkdir(mode=0o700, parents=True, exist_ok=True)
    evidencia = Path(tempfile.mkdtemp(prefix='ejecucion-', dir=salida_base))
    evidencia.chmod(0o700)

    def guardar(nombre, contenido):
        archivo = evidencia / nombre
        descriptor = os.open(archivo, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(descriptor, 'w', encoding='utf-8') as archivo_salida:
            archivo_salida.write(contenido)
        return archivo

    ids_constructor = [c['id'] for c in registro['constructor_casos']]
    if ids_constructor != ['constructor_aislado_limpio_completa_instancia_real',
                           'constructor_aislado_error_previo_exit_legado_acreditado']:
        raise RuntimeError('Identidad o conteo de casos aislados distinto del contrato.')
    if registro['casos_totales_previstos'] != registro['casos_previstos'] + len(ids_constructor) + len(registro['navegador_casos']):
        raise RuntimeError('Total registrado de contratos y constructores incoherente.')
    constructor_reportes = []
    for modo, caso_constructor in zip(['limpio', 'previo'], registro['constructor_casos']):
        hijo = subprocess.run(php + [str(HERE / 'constructor_aislado.php'), str(vendor), modo],
                              cwd=HERE, env=entorno, timeout=45, check=False, capture_output=True, text=True)
        guardar(modo + '-stdout.log', hijo.stdout)
        guardar(modo + '-stderr.log', hijo.stderr)
        # Un exit 0 anticipado NUNCA basta: prefijo, marcador final y reporte deben coincidir.
        if hijo.returncode != 0 or hijo.stderr:
            raise RuntimeError('Constructor aislado falló; evidencia: ' + str(evidencia))
        prefijo = 'ANTES\nESTADO_PREVIO=' + ('0' if modo == 'limpio' else '1') + '\n'
        if modo == 'limpio':
            prefijo += 'DESPUES\n'
        partes = hijo.stdout.rsplit('OBSERVADOR=', 1)
        if len(partes) != 2 or not hijo.stdout.startswith(prefijo) or not partes[1].endswith('\n'):
            raise RuntimeError('Sentinelas del constructor incompletos; evidencia: ' + str(evidencia))
        observador = json.loads(partes[1])
        if partes[1] != json.dumps(observador, separators=(',', ':'), ensure_ascii=False) + '\n':
            raise RuntimeError('Salida adicional o reporte no determinista del constructor.')
        dump = partes[0][len(prefijo):]
        esperado = {
            'despues': modo == 'limpio', 'instancia_valida': modo == 'limpio',
            'estado_error': modo == 'previo',
            'mensaje_legacy': None if modo == 'limpio' else 'Error al inicializar regex',
            'salida_legacy_sha256': hashlib.sha256(dump.encode()).hexdigest(),
            'fuentes_sha256': {p: registro['fuentes_sha256'][p] for p in [
                'gamboa.martin/js_base/src/valida.php', 'gamboa.martin/errores/src/errores.php', 'gamboa.martin/validacion/src/validacion.php',
                'gamboa.martin/validacion/src/_codigos.php']},
            'solo_fuentes_permitidas': True, 'sin_configuracion': True,
            'sin_sesion_php': True, 'sin_extensiones_bd': True, 'ultimo_error_php': None,
        }
        if observador != esperado:
            raise RuntimeError('Conducta del constructor distinta; evidencia: ' + str(evidencia))
        if modo == 'limpio' and dump != '':
            raise RuntimeError('Constructor limpio emitió salida inesperada.')
        if modo == 'previo':
            inicio_error = ('Array\n(\n    [error] => 1\n'
                            '    [mensaje] => <b><span style="color:red">Error al inicializar regex</span></b>\n'
                            '    [mensaje_limpio] => Error al inicializar regex\n')
            if not dump.startswith(inicio_error) or not dump.endswith(')\n') or 'DESPUES\n' in hijo.stdout:
                raise RuntimeError('No se acreditó el dump original del exit legado; evidencia: ' + str(evidencia))
        constructor_reportes.append({'caso': caso_constructor['id'], 'modo': modo,
                                     'stdout_sha256': hashlib.sha256(hijo.stdout.encode()).hexdigest(),
                                     'stderr_sha256': hashlib.sha256(hijo.stderr.encode()).hexdigest(),
                                     'observador': observador})
        print('PASS_CONSTRUCTOR: ' + caso_constructor['id'])
    resumen_constructor = guardar('constructor-resumen.json', json.dumps(constructor_reportes, ensure_ascii=False, indent=2) + '\n')
    print('EVIDENCIA_CONSTRUCTOR_SHA256: ' + sha(resumen_constructor))
    print('EVIDENCIA_CONSTRUCTOR: ' + str(evidencia))
    proceso = subprocess.run(php + [str(HERE / 'probar_contrato.php'), str(vendor)],
                             cwd=HERE, env=entorno, timeout=45, check=False, capture_output=True, text=True)
    print('\n'.join(x for x in proceso.stdout.splitlines() if not x.startswith('JS_GENERADO=')))
    print(proceso.stderr, end='', file=sys.stderr)
    if proceso.returncode != 0 or proceso.stderr.strip():
        raise RuntimeError('La prueba falló o emitió diagnósticos; detener integración y despliegue.')
    casos = re.findall(r'^PASS: (\S+) \(\d+ assertions\)$', proceso.stdout, re.MULTILINE)
    cierre = re.findall(r'^PASS js_base_satis: (\d+) casos, (\d+) assertions\.$', proceso.stdout, re.MULTILINE)
    if casos != registro['casos'] or len(cierre) != 1 or int(cierre[0][0]) != registro['casos_previstos']:
        raise RuntimeError('No se acreditaron todos los casos y el cierre registrado.')
    artefactos = re.findall(r'^JS_GENERADO=(.+)$', proceso.stdout, re.MULTILINE)
    if len(artefactos) != 1:
        raise RuntimeError('Faltan scripts PHP reales para navegador.')
    node = os.environ.get('NODE_BIN', '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node')
    navegador = subprocess.run([node, str(HERE / 'probar_navegador.js'), str(vendor)], input=artefactos[0], capture_output=True, text=True, timeout=90, check=False)
    print(navegador.stdout, end='')
    if navegador.returncode or navegador.stderr.strip():
        raise RuntimeError('Navegador aislado falló: '+navegador.stderr)
    ids_navegador = re.findall(r'^PASS_NAVEGADOR: (\S+)$', navegador.stdout, re.MULTILINE)
    if ids_navegador != registro['navegador_casos']:
        raise RuntimeError('Identidad o conteo de navegador distinto del registro.')
    despues = {str(p): sha(p) for p in fuentes}
    if antes != despues:
        raise RuntimeError('Una fuente cambió durante la ejecución.')
    print('PASS_FUENTES_INMUTABLES_JS_BASE_SATIS')
    print('PASS_JS_BASE_SATIS_TOTAL: ' + str(registro['casos_totales_previstos']))
except (OSError, ValueError, RuntimeError, subprocess.TimeoutExpired) as error:
    print(f'Contrato js_base bloqueado: {error}', file=sys.stderr)
    sys.exit(1)
