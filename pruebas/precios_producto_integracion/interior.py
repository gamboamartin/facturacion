"""Motor efímero y escenarios SQL reales dentro del namespace sin red."""
import hashlib,json,os,pathlib,subprocess,time
report={'estado':'BLOQUEADO_PRECIOS_PRODUCTO_SQL'};server=None
php=['/usr/bin/php8.3','-n','-d','extension=mysqlnd','-d','extension=pdo','-d','extension=pdo_mysql','-d','extension=mbstring','-d','allow_url_fopen=0','-d','allow_url_include=0','-d','memory_limit=128M']
client=['/usr/bin/mysql','--no-defaults','--socket=/run/mysqld/mysqld.sock','--user=root','--batch','--skip-column-names']
def call(cmd,**kwargs):return subprocess.run(cmd,capture_output=True,text=True,check=True,timeout=60,**kwargs)
def wait_file(path,processes):
 end=time.monotonic()+15
 while time.monotonic()<end:
  if path.exists():return
  if any(p.poll()is not None for p in processes):raise RuntimeError('Worker termino antes de barrera')
  time.sleep(.02)
 raise RuntimeError('Timeout barrera concurrencia')
try:
 assert os.readlink('/proc/self/ns/net')!=os.environ['QA_OUTER_NET']
 assert len(pathlib.Path('/proc/net/route').read_text().splitlines())<=1
 assert not pathlib.Path('/etc/mysql').exists() and not pathlib.Path('/var/www').exists()
 assert 'CapEff:\t0000000000000000' in pathlib.Path('/proc/self/status').read_text()
 for d in ['/var/lib/mysql','/run/mysqld','/tmp/mysql-temp','/tmp/empty-plugins','/tmp/no-export']:pathlib.Path(d).mkdir(parents=True,exist_ok=True)
 os.chmod('/var/lib/mysql',0o700);os.chmod('/run/mysqld',0o700);os.chmod('/tmp/no-export',0)
 common=['/usr/sbin/mysqld','--no-defaults','--datadir=/var/lib/mysql','--socket=/run/mysqld/mysqld.sock','--pid-file=/run/mysqld/mysqld.pid','--tmpdir=/tmp/mysql-temp','--skip-networking','--skip-log-bin','--event-scheduler=OFF','--performance-schema=OFF','--local-infile=OFF','--secure-file-priv=/tmp/no-export','--innodb-use-native-aio=OFF','--max-connections=12','--open-files-limit=256','--table-open-cache=32','--innodb-buffer-pool-size=67108864','--key-buffer-size=16777216','--aria-pagecache-buffer-size=16777216','--innodb-log-file-size=67108864','--basedir=/usr','--lc-messages-dir=/usr/share/mysql','--plugin-dir=/tmp/empty-plugins','--server-id=918273']
 sql='CREATE DATABASE mysql;\nUSE mysql;\nSET @auth_root_socket=NULL;\n'+'\n'.join(pathlib.Path('/usr/share/mysql',n).read_text()for n in ['mysql_system_tables.sql','mysql_performance_tables.sql','mysql_system_tables_data.sql','fill_help_tables.sql','maria_add_gis_sp_bootstrap.sql','mysql_sys_schema.sql'])
 call(common+['--bootstrap'],input=sql)
 log=open('/tmp/motor.log','wb');server=subprocess.Popen(common,stdout=log,stderr=log)
 end=time.monotonic()+20
 while time.monotonic()<end:
  assert server.poll()is None
  if pathlib.Path('/run/mysqld/mysqld.sock').exists() and subprocess.run(client+['-e','SELECT 1'],capture_output=True,timeout=2).returncode==0:break
  time.sleep(.1)
 else:raise RuntimeError('Motor sin socket')
 identity=call(client+['-e','SELECT @@skip_networking,@@local_infile,@@event_scheduler,@@server_id']).stdout.strip()
 assert identity=='1\t0\tOFF\t918273'
 call(client,input=pathlib.Path('/tests/esquema.sql').read_text())
 call(client+['qa_precios'],input=pathlib.Path('/schema-precios.sql').read_text())
 result=call(php+['/tests/escenario.php']);assert result.stderr=='',result.stderr
 cases=json.loads(result.stdout);assert cases['estado']=='PASS_PRECIOS_PRODUCTO_SQL_CASOS',cases
 report['resultados']=cases;report['concurrencia']=[]
 for product,mode,scope in [(40,'writer-b','global'),(41,'writer-b-snapshot','global'),(42,'writer-b-snapshot','cliente')]:
  directory=pathlib.Path('/tmp/concurrencia-'+str(product));directory.mkdir()
  first=subprocess.Popen(php+['/tests/escenario.php','writer-a',str(product),str(directory),scope],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
  second=None
  try:
   wait_file(directory/'insertado',[first])
   second=subprocess.Popen(php+['/tests/escenario.php',mode,str(product),str(directory),scope],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
   wait_file(directory/'snapshot',[first,second]);time.sleep(.2)
   assert first.poll()is None and second.poll()is None,'Escritor no espera bloqueo producto'
   (directory/'liberar').write_text('1')
   out_a,err_a=first.communicate(timeout=15);out_b,err_b=second.communicate(timeout=15)
   assert first.returncode==0 and second.returncode==0 and err_a==err_b==''
   a,b=json.loads(out_a),json.loads(out_b)
   rows=call(client+['qa_precios','-e','SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id='+str(product)]).stdout.strip()
   entry={'caso':'concurrencia_'+('snapshot_'if mode.endswith('snapshot')else'propia_')+scope,'primero':a,'segundo':b,'filas':int(rows)}
   report['concurrencia'].append(entry)
   assert a['estado']=='INSERTADO' and b['estado']=='RECHAZADO' and b['solapamiento'] and rows=='1',entry
  finally:
   (directory/'liberar').touch()
   for p in [first,second]:
    if p is not None and p.poll()is None:p.terminate();p.wait(timeout=5)
 report['aislamiento_sin_red']=True;report['casos_ejecutados']=cases['casos_ejecutados']+len(report['concurrencia']);report['estado']='PASS_PRECIOS_PRODUCTO_INTEGRACION'
except Exception as e:
 report['error']=str(e)
 if isinstance(e,subprocess.CalledProcessError):
  report['salida_fallo']=e.stdout;report['stderr_fallo']=e.stderr
finally:
 if server is not None:
  try:
   assert os.readlink('/proc/'+str(server.pid)+'/ns/net')==os.readlink('/proc/self/ns/net')
   assert pathlib.Path('/run/mysqld/mysqld.pid').read_text().strip()==str(server.pid)
   expected=json.loads(pathlib.Path('/pins.json').read_text())['usr/sbin/mariadbd']
   assert hashlib.sha256(pathlib.Path('/proc/'+str(server.pid)+'/exe').read_bytes()).hexdigest()==expected
   identity=call(client+['-e','SELECT @@server_id,@@datadir,@@socket']).stdout.strip();assert identity=='918273\t/var/lib/mysql/\t/run/mysqld/mysqld.sock'
   call(client+['-e','SHUTDOWN']);server.wait(timeout=15)
   report['shutdown_identidad_verificada']=True;report['motor_exit']=server.returncode;report['motor_detenido']=server.returncode==0
  except Exception as e:report['estado']='BLOQUEADO_PRECIOS_PRODUCTO_SQL';report['error_cierre']=str(e)
 print(json.dumps(report,ensure_ascii=False))
 raise SystemExit(0 if report['estado']=='PASS_PRECIOS_PRODUCTO_INTEGRACION'else 1)
