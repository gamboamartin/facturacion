#!/usr/bin/env python3
"""Contrato completo, dos PHPMailer; cada versión arranca su propio motor aislado."""
from pathlib import Path
import json,os,subprocess,sys
here=Path(__file__).resolve().parent
report={'estado':'BLOQUEADO_CORREO_ENVIO_SEGURO','versiones':{},'casos':[]}
try:
 registry=json.loads((here/'registro.json').read_text())
 for version in ['6.12.0','7.4.1']:
  env=dict(os.environ,QA_CORREO_VERSION=version)
  r=subprocess.run([sys.executable,str(here/'version.py')],env=env,capture_output=True,text=True,timeout=180)
  assert not r.stderr.strip(),'stderr del ejecutor de versión'
  result=json.loads(r.stdout);report['versiones'][version]=result
  assert r.returncode==0 and result['estado']=='PASS_CORREO_ENVIO_VERSION',result.get('error','Falló versión '+version)
  assert all(x['version_mailer']==version for x in result['fases']),'Versión distinta de la solicitada'
  report['casos'] += [version+':'+x for x in result['resultados']['casos']]
 assert report['casos']==registry['casos'],'Identidades distintas al registro'
 report['casos_ejecutados']=len(report['casos']);report['estado']='PASS_CORREO_ENVIO_SEGURO'
except Exception as e:report['error']=str(e)
print(json.dumps(report,ensure_ascii=False));sys.exit(0 if report['estado']=='PASS_CORREO_ENVIO_SEGURO'else 1)
