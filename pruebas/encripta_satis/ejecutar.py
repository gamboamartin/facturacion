#!/usr/bin/env python3
"""Contratos reales de encripta, con configuración sintética y sin configuración de aplicación."""
import hashlib,json,os,re,subprocess,sys,tempfile
from pathlib import Path
HERE=Path(__file__).resolve().parent
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
try:
    if not os.environ.get('FUENTE_VENDOR'):raise RuntimeError('FUENTE_VENDOR explícito requerido, sin fallback.')
    vendor=Path(os.environ['FUENTE_VENDOR']).resolve(strict=True);r=json.loads((HERE/'registro.json').read_text())
    for package in ['encripta','errores','validacion']:
        if json.loads((vendor/'gamboa.martin'/package/'composer.json').read_text()).get('name')!='gamboa.martin/'+package:raise RuntimeError('Manifiesto de paquete inesperado.')
    for file,expected in r['fuentes_sha256'].items():
        if sha(vendor/file)!=expected:raise RuntimeError('Fuente distinta del baseline: '+file)
    files=[vendor/p for p in r['fuentes_sha256']]+[vendor/'composer/ClassLoader.php',vendor/'composer/autoload_psr4.php']+list(HERE.glob('*.php'))+[HERE/'ejecutar.py',HERE/'registro.json',HERE/'README.md']
    before={str(p):sha(p)for p in files}
    blocked=','.join(['shell_exec','exec','system','passthru','proc_open','popen','fsockopen','pfsockopen','stream_socket_client','curl_exec','curl_multi_exec','socket_create','socket_connect','ftp_connect','session_start'])
    cmd=['php','-n','-d','extension=mbstring','-d','display_errors=stderr','-d','log_errors=0','-d','allow_url_fopen=0','-d','allow_url_include=0','-d','disable_functions='+blocked]
    env={'PATH':os.environ.get('PATH','/usr/bin:/bin'),'HOME':'/tmp','LANG':'C.UTF-8'}
    modes=['limpio','previo','faltante','deshabilitado'];ids=['constructor_limpio_completa','constructor_previo_exit_legacy','constructor_config_faltante_exit_legacy','constructor_deshabilitado_completa']
    if r['constructor_casos']!=ids or r['casos_totales_previstos']!=r['casos_previstos']+len(ids):raise RuntimeError('Registro de constructores inconsistente.')
    base=Path(os.environ.get('QA_OUTPUT',HERE.parent/'resultados/encripta-satis-constructor')).resolve();base.mkdir(mode=0o700,parents=True,exist_ok=True);evidence=Path(tempfile.mkdtemp(prefix='ejecucion-',dir=base));evidence.chmod(0o700)
    def save(name,text):
        with os.fdopen(os.open(evidence/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8')as f:f.write(text)
    for mode,case in zip(modes,ids):
        p=subprocess.run(cmd+[str(HERE/'constructor_aislado.php'),str(vendor),mode],cwd=HERE,env=env,capture_output=True,text=True,timeout=45,check=False)
        save(mode+'-stdout.log',p.stdout);save(mode+'-stderr.log',p.stderr)
        if p.returncode or p.stderr:raise RuntimeError('Constructor falló; evidencia privada: '+str(evidence))
        clean=mode in ['limpio','deshabilitado'];prefix='ANTES\n'+('DESPUES\n'if clean else'');parts=p.stdout.rsplit('OBSERVADOR=',1)
        if len(parts)!=2 or not p.stdout.startswith(prefix):raise RuntimeError('Sentinelas incompletos; evidencia: '+str(evidence))
        report=json.loads(parts[1]);dump=parts[0][len(prefix):]
        message=None if clean else('Error al inicializar regex'if mode=='previo'else'Error al generar base')
        expected={'despues':clean,'instancia_valida':clean,'estado_error':not clean,'mensaje_legacy':message,'salida_legacy_sha256':hashlib.sha256(dump.encode()).hexdigest(),'fuentes_sha256':r['fuentes_sha256'],'solo_fuentes_permitidas':True,'config_solo_fixture':True,'sin_database':True,'sin_sesion_php':True,'sin_extensiones_bd':True,'ultimo_error_php':None}
        if report!=expected or (clean and dump) or (not clean and('DESPUES\n'in p.stdout or not dump.startswith('Array\n(\n'))):raise RuntimeError('Constructor difiere del contrato; evidencia: '+str(evidence))
        if mode=='faltante' and not dump.endswith('Error'):raise RuntimeError('Falta terminación die original.')
        if mode=='previo' and not dump.endswith(')\n'):raise RuntimeError('Dump original inesperado.')
        print('PASS_CONSTRUCTOR: '+case)
    print('EVIDENCIA_CONSTRUCTOR: '+str(evidence))
    p=subprocess.run(cmd+[str(HERE/'probar_contrato.php'),str(vendor)],cwd=HERE,env=env,capture_output=True,text=True,timeout=45,check=False)
    print(p.stdout,end='');print(p.stderr,end='',file=sys.stderr)
    if p.returncode or p.stderr:raise RuntimeError('Contrato falló; detener integración y discutir expectativas.')
    cases=re.findall(r'^PASS: (\S+) \(\d+ assertions\)$',p.stdout,re.M);end=re.findall(r'^PASS encripta_satis: (\d+) casos, (\d+) assertions\.$',p.stdout,re.M)
    if cases!=r['casos'] or len(end)!=1 or int(end[0][0])!=r['casos_previstos']:raise RuntimeError('Identidad o conteo incompleto.')
    if before!={str(p):sha(p)for p in files}:raise RuntimeError('Fuentes cambiaron durante la ejecución.')
    print('PASS_FUENTES_INMUTABLES_ENCRIPTA_SATIS');print('PASS_ENCRIPTA_SATIS_TOTAL: '+str(r['casos_totales_previstos']))
except (OSError,ValueError,RuntimeError,subprocess.TimeoutExpired)as e:
    print('Contrato encripta bloqueado: '+str(e),file=sys.stderr);sys.exit(1)
