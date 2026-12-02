"""Descripción de partidas en Chromium; documentos y solicitudes sólo sintéticos."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]


class DescripcionPartida(unittest.TestCase):
    def test_producto_preseleccionado_cambios_y_captura_manual_en_chromium(self):
        vendor = Path(os.environ.get('QA_VENDOR', ROOT / 'vendor'))
        candidatos = [os.environ.get('NODE_BIN'), shutil.which('node'),
                      '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']
        node = next((p for p in candidatos if p and Path(p).is_file()), None)
        self.assertIsNotNone(node, 'Se requiere Node o NODE_BIN')
        entrada = {
            'imask': (ROOT / 'js/lib/imask-6.4.3.min.js').read_text(),
            'jquery': (vendor / 'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
            'selectpicker': (vendor / 'gamboa.martin/template_1/assets/js/bootstrap-select.js').read_text(),
            'scripts': {accion: (ROOT / f'js/fc_factura/{accion}.js').read_text()
                        for accion in ['modifica', 'nueva_partida']},
        }
        p = subprocess.run([node, str(HERE / 'probar_navegador.js')],
                           input=json.dumps(entrada), capture_output=True, text=True, timeout=120)
        self.assertEqual(p.returncode, 0, p.stdout + p.stderr)
        resultado = json.loads(p.stdout)
        self.assertEqual(resultado['estado'], 'PASS_DESCRIPCION_PARTIDA_UI')
        self.assertEqual(resultado['casos_ejecutados'], 31)
        self.assertEqual(resultado['solicitudes_externas'], 0)


if __name__ == '__main__':
    unittest.main()
