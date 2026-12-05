"""Motor efímero y escenarios SQL reales dentro del namespace sin red."""
import hashlib,json,os,pathlib,subprocess,time,importlib.util,traceback
from email import policy
from email.parser import BytesParser
report={'estado':'BLOQUEADO_CORREO_ENVIO_SEGURO'};server=None
php=['/usr/bin/php8.3','-n']
for ext in ['mysqlnd','pdo','pdo_mysql','mbstring','dom','xml','xmlwriter','xmlreader','zip','iconv','fileinfo','tokenizer','ctype','simplexml']:php+=['-d','extension='+ext]
php+=['-d','allow_url_fopen=0','-d','allow_url_include=0','-d','memory_limit=256M','-d','disable_functions=shell_exec,exec,system,passthru,proc_open,popen,curl_exec,curl_multi_exec,socket_create,socket_connect,ftp_connect']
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
 assert not pathlib.Path('/etc/mysql').exists() and not pathlib.Path('/var/www/html/facturacion/config/database.local.php').exists()
 assert 'CapEff:\t0000000000000000' in pathlib.Path('/proc/self/status').read_text()
 for d in ['/var/lib/mysql','/run/mysqld','/tmp/mysql-temp','/tmp/empty-plugins','/tmp/no-export']:pathlib.Path(d).mkdir(parents=True,exist_ok=True)
 os.chmod('/var/lib/mysql',0o700);os.chmod('/run/mysqld',0o700);os.chmod('/tmp/no-export',0)
 common=['/usr/sbin/mysqld','--no-defaults','--user=root','--datadir=/var/lib/mysql','--socket=/run/mysqld/mysqld.sock','--pid-file=/run/mysqld/mysqld.pid','--tmpdir=/tmp/mysql-temp','--skip-networking','--skip-log-bin','--event-scheduler=OFF','--performance-schema=OFF','--local-infile=OFF','--secure-file-priv=/tmp/no-export','--innodb-use-native-aio=OFF','--max-connections=12','--open-files-limit=256','--table-open-cache=32','--innodb-buffer-pool-size=67108864','--key-buffer-size=16777216','--aria-pagecache-buffer-size=16777216','--innodb-log-file-size=67108864','--basedir=/usr','--lc-messages-dir=/usr/share/mysql','--plugin-dir=/tmp/empty-plugins','--server-id=918273']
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
 call(client,input='CREATE DATABASE qa_csd_integral;')
 pathlib.Path('/tmp/qa-instance-id').write_text('QA-CORREOS-EFIMERO')
 spec=importlib.util.spec_from_file_location('smtpfixture','/fixtures/smtp/ejecutar.py');mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
 os.environ['OPENSSL_CONF']='/tests/openssl.cnf'
 cert,key=mod.certificate(pathlib.Path('/tmp'),'localhost')
 class MultiSMTP(mod.SMTPFicticio):
  def serve(self):
   while not self.stop.is_set():
    self.authenticated=False
    super().serve()
    if self.connection:
     try:self.connection.close()
     except OSError:pass
     self.connection=None
 phpcmd=php+['-d','openssl.cafile='+str(cert),'/tests/escenario.php']
 results=[];checks=[];report['fases']=results;report['pruebas_seguridad']=checks
 def phase(name,port,ok=True):
  result=subprocess.run(phpcmd+[name,str(port)],capture_output=True,text=True,timeout=35)
  assert result.stderr=='',result.stderr
  r=json.loads(result.stdout);results.append(r)
  assert (result.returncode==0)==ok,r
  assert bool(r['pass'])==ok,r
  return r
 def reset():
  call(client,input='DROP DATABASE qa_csd_integral; CREATE DATABASE qa_csd_integral;')
 class DropSMTP(MultiSMTP):
  def send(self,line):
   if line=='250 Message captured locally, not delivered':
    self.connection.shutdown(2);self.connection.close();return
   super().send(line)
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port);phase('validaciones',smtp.port);checks+=['validaciones_orm_y_referencias_conservadas'];r=phase('repreparar',smtp.port);assert r['notificaciones']==1
  phase('transaccion',smtp.port);assert len(smtp.messages)==0
  hold=subprocess.Popen(phpcmd+['hold',str(smtp.port)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
  for _ in range(100):
   if pathlib.Path('/tmp/lock-ready').exists():break
   time.sleep(.01)
  assert pathlib.Path('/tmp/lock-ready').exists()
  phase('enviar',smtp.port,False);assert len(smtp.messages)==0
  ho,he=hold.communicate(timeout=5);assert hold.returncode==0 and not he and json.loads(ho)['pass']
  phase('enviar',smtp.port);phase('guardar_preparacion_tx',smtp.port)
  r=phase('repreparar',smtp.port);assert r['notificaciones']==2
  phase('enviar',smtp.port);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==2 and r['codigos_unicos']==2
  for captured in smtp.messages:
   mime=BytesParser(policy=policy.default).parsebytes(captured)
   attachments=list(mime.iter_attachments());assert len(attachments)==2
   assert sorted(a.get_filename().rsplit('.',1)[-1].lower()for a in attachments)==['pdf','xml']
   assert 'EMISOR FICTICIO '+('COMPLETO '*10)in str(mime['Subject'])
   assert any('EMISOR FICTICIO '+('COMPLETO '*10)in part.get_content()for part in mime.walk()if part.get_content_type()in ['text/plain','text/html'])
   assert smtp.encrypted and not smtp.error

  checks+=['misma_preparacion_segundo_fijo','transaccion_caller_no_smtp_rollback','concurrencia_bloqueada','reenvio_intencional_codigo_unico','preparacion_savepoint_rollback']
 reset()
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL',reject_auth=True) as smtp:
  phase('preparar',smtp.port);phase('enviar',smtp.port,False);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==0 and r['intentos'][0]['estado']=='no_enviado' and r['intentos'][0]['codigo_smtp']=='535'
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  r=phase('repreparar',smtp.port);assert r['notificaciones']==1
  phase('enviar',smtp.port);assert len(smtp.messages)==1
  checks+=['auth_rechazada_error_escalar_sin_serializar_pdo','auth_retry_misma_alta_sin_duplicar']
 reset()
 with DropSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port);phase('enviar',smtp.port,False);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==1 and r['intentos'][0]['estado']=='revision_requerida'
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('repreparar',smtp.port,False);phase('enviar',smtp.port,False)
  assert len(smtp.messages)==0
  checks+=['caida_postdata_revision_durable','retry_incierto_bloqueado_sin_smtp']
 reset()
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port)
  call(client+['qa_csd_integral'],input="CREATE TRIGGER qa_stage_fail BEFORE INSERT ON not_rel_mensaje_etapa FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='QA etapa no disponible';")
  phase('enviar',smtp.port,False);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==1 and r['intentos'][0]['estado']=='aceptado'
  call(client+['qa_csd_integral'],input='DROP TRIGGER qa_stage_fail;')
  phase('enviar',smtp.port);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==1 and r['intentos'][0]['estado']=='completo'
  checks+=['aceptacion_durable_antes_etapa','reconciliar_etapa_sin_reenviar']
 reset()
 class PartialSMTP(MultiSMTP):
  def send(self,line):
   super().send(line)
   if line=='250 Message captured locally, not delivered':self.reject_auth=True
 with PartialSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar_dos',smtp.port);phase('enviar',smtp.port,False);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==1 and [x['estado']for x in r['intentos']]==['completo','no_enviado']
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  r=phase('repreparar',smtp.port);assert r['notificaciones']==1
  phase('enviar',smtp.port);r=phase('consulta',smtp.port)
  assert len(smtp.messages)==1 and all(x['estado']=='completo'for x in r['intentos'])
  checks+=['reintento_parcial_conserva_enviado_por_destinatario']
 reset()
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port);phase('legacy',smtp.port)
  phase('repreparar',smtp.port,False);phase('enviar',smtp.port,False)
  assert len(smtp.messages)==0
  checks+=['legacy_alta_sin_evidencia_bloqueado']
 reset()
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port);phase('duplicar_pendiente',smtp.port)
  phase('repreparar',smtp.port,False);phase('enviar',smtp.port,False)
  assert len(smtp.messages)==0
  checks+=['multiples_pendientes_bloqueados']
 reset()
 with MultiSMTP(cert,key,'qa-user','QA-NO-REAL') as smtp:
  phase('preparar',smtp.port);phase('cambiar_destinatario',smtp.port)
  phase('repreparar',smtp.port,False);phase('enviar',smtp.port,False)
  assert len(smtp.messages)==0
  checks+=['destinatario_modificado_requiere_revision']
 report['pruebas_seguridad']=checks;report['fases']=results
 report['resultados']={'casos':checks};report['fases']=results
 cases={'casos_ejecutados':len(checks)}
 report['aislamiento_sin_red']=True;report['casos_ejecutados']=cases['casos_ejecutados'];report['estado']='PASS_CORREO_ENVIO_VERSION'
except Exception as e:
 report['error']=str(e);report['error_clase']=type(e).__name__;report['trace_privada']=traceback.format_exc()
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
  except Exception as e:report['estado']='BLOQUEADO_CORREO_ENVIO_SEGURO';report['error_cierre']=str(e)
 print(json.dumps(report,ensure_ascii=False))
 raise SystemExit(0 if report['estado']=='PASS_CORREO_ENVIO_VERSION'else 1)
