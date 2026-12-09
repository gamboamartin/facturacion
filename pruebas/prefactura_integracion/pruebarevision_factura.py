#!/usr/bin/env python3
"""Revisión de factura real en motor aislado; conserva y vuelve a verificar el baseline completo."""
from pathlib import Path
import hashlib,json,os,signal,subprocess,sys,tempfile
ROOT=Path(__file__).resolve().parents[2];HERE=Path(__file__).resolve().parent
r={'estado':'BLOQUEADO_FACTURA_REVISION_SQL'};p=None
try:
 engine=Path(os.environ['QA_CSD_ENGINE_ROOT']).resolve(strict=True)
 deps=Path(os.environ.get('QA_CSD_DEPS',ROOT)).resolve(strict=True)
 pins=ROOT/'pruebas/csd_integral/infra/engine-pins.json'
 for n,h in json.loads(pins.read_text()).items():
  assert hashlib.sha256((engine/n).read_bytes()).hexdigest()==h,'Motor distinto al verificado'
 reg=json.loads((HERE/'factura_revision_registro.json').read_text())
 baseline=json.loads((HERE/'registro.json').read_text())
 sources=[ROOT/n for n in baseline['fuentes']]+[pins,ROOT/'pruebas/complemento_orm_real/fixture.php',ROOT/'pruebas/complemento_orm_real/esquema.json']
 sources += [f for f in HERE.iterdir() if f.is_file()]
 sources += list((ROOT/'orm').glob('*.php'))
 sources += list((deps/'vendor/gamboa.martin/administrador/base/orm').glob('*.php'))
 sources += list((deps/'vendor/gamboa.martin/comercial/orm').glob('*.php'))
 sources += [deps/'vendor/gamboa.martin/errores/src/errores.php']
 sources += [f for f in (ROOT/'tools/migrations').rglob('*')if f.is_file()and f.suffix in {'.php','.sql'}]
 hashes={str(f):hashlib.sha256(f.read_bytes()).hexdigest() for f in sources}
 base=Path(os.environ.get('QA_FACTURA_REVISION_OUTPUT',ROOT/'pruebas/resultados/factura-revision-sql'));base.mkdir(parents=True,exist_ok=True)
 evidence=Path(tempfile.mkdtemp(prefix='ejecucion-',dir=base));r['evidencia']=str(evidence)
 original=(HERE/'interior.py').read_text();assert original.count('/tests/escenario.php')==1
 interior=evidence/'interior.py';interior.write_text(original.replace('/tests/escenario.php','/qa/factura_revision_escenarios.php'))
 cmd=['/usr/bin/taskset','-c',','.join(map(str,sorted(os.sched_getaffinity(0))[:2])),
  '/usr/bin/unshare','--user','--map-current-user','--net','--','/usr/bin/bwrap',
  '--unshare-pid','--unshare-ipc','--unshare-uts','--die-with-parent','--new-session','--cap-drop','ALL',
  '--ro-bind','/usr','/usr','--symlink','usr/lib','/lib','--symlink','usr/lib64','/lib64','--proc','/proc','--dev','/dev',
  '--dir','/etc','--dir','/home','--dir','/var/lib','--dir','/run',
  '--size',str(1024*1024**2),'--tmpfs','/var/lib/mysql','--size',str(4*1024**2),'--tmpfs','/run/mysqld',
  '--size',str(64*1024**2),'--tmpfs','/tmp',
  '--ro-bind',str(engine/'usr/sbin/mariadbd'),'/usr/sbin/mysqld',
  '--ro-bind',str(engine/'usr/share/mysql'),'/usr/share/mysql',
  '--ro-bind',str(HERE),'/tests','--ro-bind',str(pins),'/pins.json',
  '--ro-bind',str(HERE/'identidad.txt'),'/qa-instance-id',
  '--dir','/var/www/html/facturacion',
  '--ro-bind',str(ROOT/'pruebas/csd_integral/infra/config'),'/var/www/html/facturacion/config',
  '--ro-bind',str(ROOT/'pruebas/csd_integral/infra/bootstrap.php'),'/qa/bootstrap.php',
  '--ro-bind',str(deps/'vendor'),'/var/www/html/facturacion/vendor',
  '--size',str(32*1024**2),'--tmpfs','/var/www/html/facturacion/archivos']
 for n in ['orm','controllers','composer.json','pruebas','tools']:
  cmd += ['--ro-bind',str(ROOT/n),'/var/www/html/facturacion/'+n]
 cmd += ['--ro-bind',str(HERE/'factura_revision_escenarios.php'),'/qa/factura_revision_escenarios.php',
  '--ro-bind',str(interior),'/qa/revision-interior.py']
 cmd += ['--remount-ro','/dev','--remount-ro','/','/usr/bin/python3','-B','/qa/revision-interior.py']
 p=subprocess.Popen(cmd,env={'PATH':'/usr/bin:/usr/sbin','HOME':'/tmp','LANG':'C',
  'QA_OUTER_NET':os.readlink('/proc/self/ns/net'),'QA_HOST_NET_NS':os.readlink('/proc/self/ns/net')},
  stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,start_new_session=True)
 out,err=p.communicate(timeout=180)
 (evidence/'stdout.json').write_text(out);(evidence/'stderr.log').write_text(err)
 assert not err.strip(),'stderr del laboratorio'
 inner=json.loads(out);r.update(inner);r['fuentes_sha256']=hashes
 assert p.returncode==0 and inner['estado']=='PASS_PREFACTURA_INTEGRACION',inner.get('error','Escenario incompleto')
 assert inner['resultados']['casos']==reg['casos'],'Casos distintos del registro'
 for clase,fuente in inner['resultados']['clases_reales'].items():
  relativo=Path(fuente['archivo']).relative_to('/var/www/html/facturacion')
  local=(deps if relativo.parts[0]=='vendor' else ROOT)/relativo
  assert hashes.get(str(local))==fuente['sha256'],'Fuente real no coincide: '+clase
 assert inner['motor_detenido'] and inner['shutdown_identidad_verificada'] and inner['motor_exit']==0,'Cierre no verificado'
 assert all(hashlib.sha256(Path(f).read_bytes()).hexdigest()==h for f,h in hashes.items()),'Fuentes cambiaron durante ejecución'
 r['estado']='PASS_FACTURA_REVISION_INTEGRACION'
 r.update(fuentes_sin_cambios=True,config_privada_cargada=False,pac_llamadas=0,escrituras_fuera_motor_efimero=0)
except Exception as e:r['estado']='BLOQUEADO_FACTURA_REVISION_SQL';r['error']=str(e)
finally:
 if p is not None and p.poll() is None:
  os.killpg(p.pid,signal.SIGTERM)
  try:p.wait(timeout=5)
  except subprocess.TimeoutExpired:os.killpg(p.pid,signal.SIGKILL);p.wait(timeout=5)
 if 'evidencia' in r:Path(r['evidencia'],'resumen.json').write_text(json.dumps(r,ensure_ascii=False,indent=2))
 print(json.dumps(r,ensure_ascii=False));sys.exit(0 if r['estado']=='PASS_FACTURA_REVISION_INTEGRACION' else 1)
