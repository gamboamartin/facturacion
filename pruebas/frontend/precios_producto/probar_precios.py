"""Vista PHP real y navegador, datos ficticios y POST interceptado."""
from pathlib import Path
import os,json,subprocess,tempfile,unittest
ROOT=Path(__file__).resolve().parents[3]
HERE=Path(__file__).resolve().parent
class PreciosProducto(unittest.TestCase):
 def test_interfaz_sin_operaciones_reales(self):
  vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'));pages={}
  with tempfile.TemporaryDirectory(prefix='qa-precios-') as tmp:
   Path(tmp,'mensajes.php').write_text('<p class="qa-message">Mensaje ficticio</p>')
   for variant in ['normal','consulta','vacio','recuperado','desactivar']:
    run=subprocess.run(['php',str(HERE/'renderizar.php')],env={**os.environ,'QA_ROOT':str(ROOT),'QA_STUB':tmp,'QA_VARIANT':variant},capture_output=True,text=True,check=True)
    self.assertNotIn('Warning:',run.stdout);pages[variant]=run.stdout
  assets=vendor/'gamboa.martin/template_1/assets'
  entry={'pages':pages,'resources':{str(p.relative_to(ROOT)):p.read_text()for p in [ROOT/'css/com_producto/precios.css',ROOT/'js/com_producto/precios.js']},'jquery':(assets/'js/jquery-2.2.1.min.js').read_text(),'bootstrap':(assets/'libraries/bootstrap/dist/js/bootstrap.min.js').read_text(),'picker':(assets/'js/bootstrap-select.js').read_text(),'bootstrap_css':(assets/'libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),'picker_css':(assets/'css/bootstrap-select.css').read_text()}
  node=os.environ.get('NODE_BIN','/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node')
  run=subprocess.run([node,str(HERE/'probar_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=180)
  self.assertEqual(run.returncode,0,run.stdout+run.stderr);result=json.loads(run.stdout);self.assertEqual(result['casos_ejecutados'],19);print(run.stdout)
if __name__=='__main__':unittest.main()
