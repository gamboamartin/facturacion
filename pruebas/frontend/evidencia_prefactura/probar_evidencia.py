#!/usr/bin/env python3
"""Configuración y evidencia en Chromium real; DTO y archivos ficticios, sin producción."""
import json, os, pathlib, subprocess, unittest
ROOT=pathlib.Path(__file__).resolve().parents[3]
HERE=pathlib.Path(__file__).resolve().parent
class EvidenciaUI(unittest.TestCase):
 def test_configuracion_y_adjuntos_navegador_real(self):
  out=ROOT/'pruebas/resultados/evidencia-prefactura-ui';out.mkdir(parents=True,exist_ok=True)
  for mode in ('admin','missing','ready','readonly','summary','legacy','limits','unavailable','returned'):
   r=subprocess.run(['php',str(HERE/'renderizar.php'),str(ROOT),mode],capture_output=True)
   self.assertEqual(r.returncode,0,r.stdout+r.stderr);self.assertEqual(r.stderr,b'');(out/(mode+'.html')).write_bytes(r.stdout)
  node='/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
  r=subprocess.run([node,str(HERE/'probar_navegador.js'),str(ROOT),str(out)],capture_output=True,text=True,timeout=120)
  (out/'navegador.log').write_text(r.stdout+r.stderr);self.assertEqual(r.returncode,0,r.stdout+r.stderr)
  data=json.loads(r.stdout);self.assertEqual(data['estado'],'PASS_EVIDENCIA_PREFACTURA_UI');self.assertEqual(data['casos'],json.loads((HERE/'registro.json').read_text())['casos']);self.assertEqual(data['solicitudes_externas'],0)
if __name__=='__main__':unittest.main()
