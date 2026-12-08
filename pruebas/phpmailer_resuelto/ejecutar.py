#!/usr/bin/env python3
"""Mismos doce contratos SMTP/TLS/MIME con un release instalado y registrado explícitamente."""
from pathlib import Path
import hashlib,importlib.util,json,os,sys
HERE=Path(__file__).resolve().parent;ROOT=HERE.parents[1]
report={'estado':'BLOQUEADO_PHPMAILER_RESUELTO'}
try:
 deps=Path(os.environ.get('QA_CSD_DEPS',ROOT)).resolve(strict=True)
 vendor=deps/'vendor';lock=deps/'composer.lock';installed=vendor/'composer/installed.json'
 registry=json.loads((HERE/'registro.json').read_text())
 package=next(p for p in json.loads(lock.read_text())['packages']if p['name']=='phpmailer/phpmailer')
 deployed=next(p for p in json.loads(installed.read_text())['packages']if p['name']=='phpmailer/phpmailer')
 reference=lambda p:p.get('dist',{}).get('reference')or p.get('source',{}).get('reference')
 assert package['version'].lstrip('v')==registry['version']==deployed['version'].lstrip('v'),'Versión instalada distinta del release registrado'
 assert reference(package)==registry['release_commit']==reference(deployed),'Referencia instalada distinta del release registrado'
 source=vendor/'phpmailer/phpmailer/src'
 for name,digest in registry['release_source_sha256'].items():
  assert hashlib.sha256((source/name).read_bytes()).hexdigest()==digest,'Fuente instalada distinta del release oficial registrado'
 files=[lock,installed,HERE/'registro.json',HERE/'ejecutar.py',ROOT/'pruebas/phpmailer_integracion/ejecutar.py',ROOT/'pruebas/phpmailer_integracion/enviar.php']
 before={str(p):hashlib.sha256(p.read_bytes()).hexdigest()for p in files}
 spec=importlib.util.spec_from_file_location('smtp_release_tests',ROOT/'pruebas/phpmailer_integracion/ejecutar.py')
 module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
 report=module.main(registry_path=HERE/'registro.json',vendor=vendor,mailer_source=source,output_name='phpmailer_resuelto.json',emit_report=False)
 assert all(hashlib.sha256(Path(p).read_bytes()).hexdigest()==h for p,h in before.items()),'Metadatos o pruebas cambiaron durante ejecución'
 report['release_commit']=registry['release_commit'];report['lock_instalacion_coinciden']=True;report['metadata_sha256']=before
except Exception as error:report={'estado':'BLOQUEADO_PHPMAILER_RESUELTO','error':str(error)}
out=ROOT/'pruebas/resultados/phpmailer_resuelto.json';out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(report,ensure_ascii=False));sys.exit(0 if report['estado']=='PASS_PHPMAILER_RESUELTO'else 1)
