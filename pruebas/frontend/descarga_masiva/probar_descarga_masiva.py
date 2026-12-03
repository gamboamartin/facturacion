"""Render real y selección de descargas en Chromium, sin BD ni servicios salientes."""
from pathlib import Path
import os
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]


class DescargaMasiva(unittest.TestCase):
    def test_seleccion_y_preparacion_de_descarga_en_listas(self):
        candidates = [os.environ.get('NODE_BIN'), shutil.which('node'),
                      '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']
        node = next((p for p in candidates if p and Path(p).is_file()), None)
        self.assertIsNotNone(node, 'Se requiere Node o NODE_BIN')
        env = dict(os.environ)
        if not env.get('CHROME_PATH') and Path('/opt/google/chrome/chrome').is_file():
            env['CHROME_PATH'] = '/opt/google/chrome/chrome'
        run = subprocess.run([node, str(HERE / 'probar_navegador.js')], cwd=ROOT,
                             env=env, capture_output=True, text=True, timeout=180)
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assertIn('PASS_DESCARGA_MASIVA_UI: 16 escenarios', run.stdout)
        self.assertEqual(run.stderr, '')
        print(run.stdout.strip())


if __name__ == '__main__':
    unittest.main()
