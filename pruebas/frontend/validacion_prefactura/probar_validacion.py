#!/usr/bin/env python3
"""Vistas y JavaScript reales con DTO ficticio; no usa producción ni afirma validar SQL/PAC."""
import os, pathlib, subprocess, tempfile, unittest
ROOT=pathlib.Path(__file__).resolve().parents[3]
HERE=pathlib.Path(__file__).resolve().parent
class ValidacionUI(unittest.TestCase):
 def test_filtros_controlador_real(self):
  result=subprocess.run(['php',str(HERE/'probar_controlador.php'),str(ROOT)],capture_output=True,text=True)
  self.assertEqual(result.returncode,0,result.stdout+result.stderr)
  self.assertIn('PASS_CONTROLADOR_BANDEJA 3',result.stdout)
  self.assertIn('PASS_CONTROLADOR_SOLICITUD_FACTURA 7',result.stdout)
  self.assertIn('PASS_CONTROLADOR_RETORNO_EVIDENCIA 4',result.stdout)
 def test_vistas_navegador(self):
  out=pathlib.Path(os.environ.get('QA_OUTPUT','/tmp/prefactura-validacion-ui-20261207'));out.mkdir(parents=True,exist_ok=True)
  for mode in ('admin','review','inbox','readonly','summary'):
   result=subprocess.run(['php',str(HERE/'renderizar.php'),str(ROOT),mode],capture_output=True,check=True)
   self.assertEqual(result.stderr,b'');(out/(mode+'.html')).write_bytes(result.stdout)
  node='/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
  result=subprocess.run([node,str(HERE/'probar_navegador.js'),str(ROOT),str(out)],text=True,capture_output=True)
  self.assertEqual(result.returncode,0,result.stdout+result.stderr)
  self.assertIn('PASS_VALIDACION_UI 18',result.stdout)
if __name__=='__main__': unittest.main()
