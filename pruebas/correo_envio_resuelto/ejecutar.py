#!/usr/bin/env python3
"""Contratos existentes de correo, repetidos sin cambios contra el lock instalado."""
from pathlib import Path
import hashlib,json,os,subprocess,sys
HERE=Path(__file__).resolve().parent;ROOT=HERE.parents[1]
report={'estado':'BLOQUEADO_CORREO_ENVIO_RESUELTO','casos':[]}
try:
 deps=Path(os.environ.get('QA_CSD_DEPS',ROOT)).resolve(strict=True)
 lock=deps/'composer.lock';installed=deps/'vendor/composer/installed.json'
 locked=json.loads(lock.read_text());metadata=json.loads(installed.read_text())
 package=next(p for p in locked['packages']if p['name']=='phpmailer/phpmailer')
 deployed=next(p for p in metadata['packages']if p['name']=='phpmailer/phpmailer')
 version=package['version'].lstrip('v')
 assert version==deployed['version'].lstrip('v'),'Versión instalada distinta del lock'
 reference=lambda p:p.get('dist',{}).get('reference')or p.get('source',{}).get('reference')
 assert reference(package) and reference(package)==reference(deployed),'Referencia instalada distinta del lock'
 files=[lock,installed]+sorted((deps/'vendor/phpmailer/phpmailer/src').glob('*.php'))+[p for p in HERE.iterdir()if p.is_file()]
 assert len(list((deps/'vendor/phpmailer/phpmailer/src').glob('*.php')))>=7,'Fuentes PHPMailer incompletas'
 before={str(p):hashlib.sha256(p.read_bytes()).hexdigest()for p in files}
 env=dict(os.environ,QA_CORREO_VERSION=version,QA_CORREO_USAR_VENDOR_RESUELTO='1')
 run=subprocess.run([sys.executable,str(ROOT/'pruebas/correo_envio_seguro/version.py')],env=env,capture_output=True,text=True,timeout=180)
 assert not run.stderr.strip(),'stderr del laboratorio de correo'
 result=json.loads(run.stdout);report['laboratorio']=result
 assert run.returncode==0 and result['estado']=='PASS_CORREO_ENVIO_VERSION',result.get('error','Contratos de correo fallidos')
 assert result['fases'] and all(x['version_mailer']==version for x in result['fases']),'PHPMailer ejecutado distinto del lock'
 assert all(x['archivo_mailer']=='/var/www/html/facturacion/vendor/phpmailer/phpmailer/src/PHPMailer.php' for x in result['fases']),'Se ejecutó una fuente histórica en lugar del vendor resuelto'
 report['casos']=['resuelto:'+x for x in result['resultados']['casos']]
 registry=json.loads((HERE/'registro.json').read_text());assert report['casos']==registry['casos'],'Casos diferentes al registro'
 assert all(hashlib.sha256(Path(p).read_bytes()).hexdigest()==h for p,h in before.items()),'Fuentes cambiaron durante prueba'
 report.update(estado='PASS_CORREO_ENVIO_RESUELTO',version=version,reference=reference(package),casos_ejecutados=len(report['casos']),fuentes_sha256=before)
except Exception as error:report['error']=str(error)
print(json.dumps(report,ensure_ascii=False));sys.exit(0 if report['estado']=='PASS_CORREO_ENVIO_RESUELTO'else 1)
