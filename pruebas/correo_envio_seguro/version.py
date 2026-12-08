#!/usr/bin/env python3
"""SQL real de destinatarios fiscales con fuentes RO y motor tmpfs dentro de namespace sin red."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,tempfile,signal
HERE=Path(__file__).resolve().parent;ROOT=HERE.parents[1]
r={'estado':'BLOQUEADO_CORREO_ENVIO_SEGURO'};p=None
try:
 engine=Path(os.environ['QA_CSD_ENGINE_ROOT']).resolve(strict=True)
 deps=Path(os.environ.get('QA_CSD_DEPS',ROOT)).resolve(strict=True)
 pins=ROOT/'pruebas/csd_integral/infra/engine-pins.json'
 for name,digest in json.loads(pins.read_text()).items():assert hashlib.sha256((engine/name).read_bytes()).hexdigest()==digest,'Motor no coincide con pins'
 sources=[ROOT/'orm/_correos_cliente.php',ROOT/'orm/com_cliente.php',ROOT/'orm/com_email_cte.php',ROOT/'orm/_email.php',ROOT/'orm/_data_mail.php',ROOT/'orm/fc_receptor_email.php',ROOT/'tools/migrations/_correos_clientes.php',pins]+[x for x in HERE.iterdir()if x.is_file()and x.suffix in ['.py','.php','.json','.md']]
 sources += [ROOT/'orm/_correo_guardia.php',ROOT/'orm/_correo_transporte.php',ROOT/'orm/_correo_notificacion.php',ROOT/'controllers/_base_system_fc.php',ROOT/'tools/migrations/_esquema_correo_seguro.php',ROOT/'tools/migrations/sql/fc_correo_seguro.sql']
 sources += sorted((deps/'vendor/gamboa.martin/administrador/base/orm').glob('*.php'))
 sources += [deps/'vendor/gamboa.martin/comercial/orm/com_email_cte.php',deps/'vendor/gamboa.martin/comercial/orm/com_cliente.php',deps/'vendor/gamboa.martin/comercial/orm/com_sucursal.php',deps/'vendor/gamboa.martin/notificaciones/orm/not_receptor.php',deps/'vendor/gamboa.martin/errores/src/errores.php',ROOT/'pruebas/complemento_orm_real/fixture.php',ROOT/'pruebas/complemento_orm_real/esquema.json']
 hashes={str(x):hashlib.sha256(x.read_bytes()).hexdigest()for x in sources}
 base=Path(os.environ.get('QA_CORREO_EVIDENCIA','/tmp/qa-correo-envio-seguro'));base.mkdir(parents=True,exist_ok=True)
 evidence=Path(tempfile.mkdtemp(prefix='ejecucion-',dir=base));r['evidencia']=str(evidence)
 cmd=['/usr/bin/taskset','-c',','.join(map(str,sorted(os.sched_getaffinity(0))[:2])),'/usr/bin/unshare','--user','--map-root-user','--net','--','/usr/bin/bwrap','--unshare-pid','--unshare-ipc','--unshare-uts','--die-with-parent','--new-session','--cap-drop','ALL','--ro-bind','/usr','/usr','--symlink','usr/lib','/lib','--symlink','usr/lib64','/lib64','--proc','/proc','--dev','/dev','--dir','/etc','--dir','/home','--dir','/var/lib','--dir','/run','--size',str(1024*1024**2),'--tmpfs','/var/lib/mysql','--size',str(4*1024**2),'--tmpfs','/run/mysqld','--size',str(64*1024**2),'--tmpfs','/tmp','--ro-bind',str(engine/'usr/sbin/mariadbd'),'/usr/sbin/mysqld','--ro-bind',str(engine/'usr/share/mysql'),'/usr/share/mysql','--ro-bind',str(HERE),'/tests','--ro-bind',str(pins),'/pins.json','--remount-ro','/dev','--remount-ro','/','/usr/bin/python3','-B','/tests/interior.py']
 at=cmd.index('--remount-ro')
 mounts=['--dir','/var/www/html/facturacion','--ro-bind',str(ROOT/'pruebas/csd_integral/infra/config'),'/var/www/html/facturacion/config','--ro-bind',str(deps/'vendor'),'/var/www/html/facturacion/vendor','--symlink','/tmp/qa-instance-id','/qa-instance-id','--size',str(32*1024**2),'--tmpfs','/var/www/html/facturacion/archivos']
 for name in ['orm','controllers','composer.json','pruebas','tools']:
  mounts += ['--ro-bind',str(ROOT/name),'/var/www/html/facturacion/'+name]
 mounts += ['--dir','/fixtures/smtp','--ro-bind',str(ROOT/'pruebas/phpmailer_integracion/ejecutar.py'),'/fixtures/smtp/ejecutar.py']
 usar_resuelto=os.environ.get('QA_CORREO_USAR_VENDOR_RESUELTO','0')
 assert usar_resuelto in ['0','1'],'Selector de fuente de correo inválido'
 if usar_resuelto=='0':
  resource=Path(os.environ['QA_CORREO_PHPMAILER_612']).resolve(strict=True)
  expected_mail=json.loads((HERE/'phpmailer612-pins.json').read_text())
  for file,digest in expected_mail.items():assert hashlib.sha256((resource/file).read_bytes()).hexdigest()==digest,'PHPMailer6.12 no coincide con pins'
  sources += [resource/file for file in expected_mail]
  hashes={str(x):hashlib.sha256(x.read_bytes()).hexdigest()for x in sources}
  mounts += ['--ro-bind',str(resource),'/mailer612']
  if os.environ['QA_CORREO_VERSION']=='7.4.1':
   resource741=Path(os.environ['QA_CORREO_PHPMAILER_741']).resolve(strict=True)
   pins741=json.loads((HERE/'phpmailer741-pins.json').read_text())
   for file,digest in pins741.items():assert hashlib.sha256((resource741/file).read_bytes()).hexdigest()==digest,'PHPMailer7.4.1 no coincide con pins'
   sources += [resource741/file for file in pins741]
   hashes={str(x):hashlib.sha256(x.read_bytes()).hexdigest()for x in sources}
   mounts += ['--ro-bind',str(resource741),'/mailer741']
 cmd[at:at]=mounts
 ns=cmd.index('/usr/bin/bwrap');cmd[ns:ns]=['/usr/bin/python3',str(HERE/'arranque_namespace.py')]
 p=subprocess.Popen(cmd,env={'PATH':'/usr/bin:/usr/sbin','HOME':'/tmp','LANG':'C','QA_CORREO_VERSION':os.environ['QA_CORREO_VERSION'],'QA_CORREO_USAR_VENDOR_RESUELTO':usar_resuelto,'QA_OUTER_NET':os.readlink('/proc/self/ns/net'),'QA_HOST_NET_NS':os.readlink('/proc/self/ns/net')},stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,start_new_session=True)
 out,err=p.communicate(timeout=180);(evidence/'stdout.json').write_text(out);(evidence/'stderr.log').write_text(err)
 assert not err.strip(),'stderr del laboratorio'
 inner=json.loads(out);r.update(inner);r['fuentes_sha256']=hashes
 assert p.returncode==0 and inner['estado']=='PASS_CORREO_ENVIO_VERSION',inner.get('error','Fallaron casos SQL')
 expected=json.loads((HERE/'casos-version.json').read_text())
 assert inner['resultados']['casos']==expected['casos'] and inner['casos_ejecutados']==len(expected['casos']),'Identidades SQL distintas al registro'
 assert inner['motor_detenido']and inner['shutdown_identidad_verificada']and inner['motor_exit']==0,'Cierre no verificado'
 assert all(hashlib.sha256(Path(x).read_bytes()).hexdigest()==h for x,h in hashes.items()),'Fuentes modificadas durante ejecucion'
 r['fuentes_sin_cambios']=True;r['config_privada_cargada']=False;r['pac_llamadas']=0;r['escrituras_fuera_motor_efimero']=0
except Exception as e:r['estado']='BLOQUEADO_CORREO_ENVIO_SEGURO';r['error']=str(e)
finally:
 if p is not None and p.poll()is None:
  os.killpg(p.pid,signal.SIGTERM)
  try:p.wait(timeout=5)
  except subprocess.TimeoutExpired:os.killpg(p.pid,signal.SIGKILL);p.wait(timeout=5)
 if 'evidencia'in r:Path(r['evidencia'],'resumen.json').write_text(json.dumps(r,ensure_ascii=False,indent=2))
 print(json.dumps(r,ensure_ascii=False));sys.exit(0 if r['estado']=='PASS_CORREO_ENVIO_VERSION'else 1)
