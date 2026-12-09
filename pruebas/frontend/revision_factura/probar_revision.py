#!/usr/bin/env python3
"""Galería y acciones reales con expedientes ficticios; ningún acceso a producción."""
import json,pathlib,subprocess,unittest
ROOT=pathlib.Path(__file__).resolve().parents[3]
HERE=pathlib.Path(__file__).resolve().parent
class RevisionFacturaUI(unittest.TestCase):
 def test_expediente_visor_y_operacion(self):
  out=ROOT/'pruebas/resultados/revision-factura-ui';out.mkdir(parents=True,exist_ok=True)
  for mode in ('factura','readonly','empty','disabled','outdated','reserved','pending','approved','informative','noaccess'):
   run=subprocess.run(['php8.3',str(HERE/'renderizar.php'),str(ROOT),mode],capture_output=True)
   self.assertEqual(run.returncode,0,run.stdout+run.stderr);self.assertEqual(run.stderr,b'');(out/(mode+'.html')).write_bytes(run.stdout)
  node='/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
  run=subprocess.run([node,str(HERE/'probar_navegador.js'),str(ROOT),str(out)],capture_output=True,text=True,timeout=150)
  (out/'navegador.log').write_text(run.stdout+run.stderr);self.assertEqual(run.returncode,0,run.stdout+run.stderr)
  data=json.loads(run.stdout);self.assertEqual(data['estado'],'PASS_REVISION_FACTURA_UI');self.assertEqual(data['casos'],json.loads((HERE/'registro.json').read_text())['casos']);self.assertEqual(data['solicitudes_externas'],0)
if __name__=='__main__':unittest.main()
