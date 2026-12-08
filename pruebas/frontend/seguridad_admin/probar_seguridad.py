"""Interacción sintética de administración, sin BD ni servicios externos."""
from pathlib import Path
import os, shutil, subprocess, unittest
class SeguridadAdministracion(unittest.TestCase):
 def test_navegador(self):
  here=Path(__file__).resolve().parent
  node=os.environ.get('NODE_BIN') or shutil.which('node') or '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
  result=subprocess.run([node,str(here/'probar_navegador.js')],capture_output=True,text=True,timeout=180)
  self.assertEqual(result.returncode,0,result.stdout+result.stderr)
  self.assertIn('PASS_SEGURIDAD_ADMIN_UI: 43 escenarios',result.stdout)
  print(result.stdout.strip())
if __name__=='__main__':unittest.main()
