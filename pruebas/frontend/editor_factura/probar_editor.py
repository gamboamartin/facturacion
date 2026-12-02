"""Navegador aislado sobre la vista PHP real; sin SQL, PAC ni credenciales."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import tempfile
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]


class EditorFactura(unittest.TestCase):
    def test_edicion_progresiva_modal_y_permisos_en_chromium(self):
        vendor = Path(os.environ.get('QA_VENDOR', ROOT / 'vendor'))
        node = next((p for p in [os.environ.get('NODE_BIN'), shutil.which('node'),
                    '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']
                    if p and Path(p).is_file()), None)
        self.assertIsNotNone(node, 'Se requiere Node o NODE_BIN')
        with tempfile.TemporaryDirectory(prefix='qa-editor-factura-') as tmp:
            stub = Path(tmp)
            (stub / 'head').mkdir()
            for file in ['head/title.php', 'head/subtitulo.php', 'mensajes.php']:
                (stub / file).write_text('')
            env = {**os.environ, 'QA_ROOT': str(ROOT), 'QA_STUB_TEMPLATES': tmp}
            pages = {}
            for variant, flag in [('normal', '0'), ('sin_permiso', '1'), ('sin_captura', '0')]:
                result = subprocess.run(['php', str(HERE / 'renderizar.php')], env={**env, 'QA_SIN_TIMBRAR': flag, 'QA_SIN_CAPTURA': '1' if variant == 'sin_captura' else '0'},
                                        capture_output=True, text=True, timeout=20)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertNotIn('Warning:', result.stdout)
                pages[variant] = result.stdout
        resources = {str(p.relative_to(ROOT)): p.read_text() for folder in ['css/fc_factura', 'js/fc_factura']
                     for p in (ROOT / folder).glob('*') if p.suffix in ['.css', '.js']}
        resources['js/_facturacion.js'] = (ROOT / 'js/_facturacion.js').read_text()
        entry = {'pages': pages, 'resources': resources,
                 'jquery': (vendor / 'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
                 'selectpicker': (vendor / 'gamboa.martin/template_1/assets/js/bootstrap-select.js').read_text(),
                 'bootstrap_js': (vendor / 'gamboa.martin/template_1/assets/libraries/bootstrap/dist/js/bootstrap.min.js').read_text(),
                 'bootstrap_css': (vendor / 'gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),
                 'selectpicker_css': (vendor / 'gamboa.martin/template_1/assets/css/bootstrap-select.css').read_text()}
        run = subprocess.run([node, str(HERE / 'probar_navegador.js')], input=json.dumps(entry),
                             capture_output=True, text=True, timeout=180)
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        result = json.loads(run.stdout)
        self.assertEqual(result['estado'], 'PASS_EDITOR_FACTURA_UI')
        self.assertEqual(result['casos_ejecutados'], 23)
        self.assertEqual(result['solicitudes_externas'], 0)
        self.assertEqual(result['operaciones_fiscales'], 0)
        print(json.dumps(result, ensure_ascii=False))


if __name__ == '__main__':
    unittest.main()
