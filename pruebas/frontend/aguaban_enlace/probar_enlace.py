"""Validación de vistas en un navegador aislado con formularios y datos ficticios."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUT = ROOT / 'pruebas/resultados/aguaban-enlace-ui'
MODOS = ('lista', 'configurar', 'previsualizar', 'con_iva', 'sin_permiso', 'sin_datos', 'error', 'generada')
RECURSOS = ('css/aguaban_enlace/enlace.css', 'js/aguaban_enlace/configuracion.js')


class AguabanEnlaceUI(unittest.TestCase):
    def test_piloto(self):
        OUT.mkdir(parents=True, exist_ok=True)
        paginas = {modo: subprocess.run(['php', str(HERE / 'renderizar.php'), modo],
                   check=True, capture_output=True, text=True, timeout=15).stdout for modo in MODOS}
        datos = {'paginas': paginas, 'salida': str(OUT),
                 'recursos': {'/' + ruta: (ROOT / ruta).read_text() for ruta in RECURSOS}}
        node = os.getenv('NODE_BIN') or shutil.which('node')
        self.assertIsNotNone(node, 'Se requiere Node para Chromium.')
        prueba = subprocess.run([node, str(HERE / 'probar_navegador.js')], input=json.dumps(datos),
                                text=True, capture_output=True, timeout=90)
        self.assertEqual(prueba.returncode, 0, prueba.stderr)
        resultado = json.loads(prueba.stdout)
        self.assertEqual(resultado['estado'], 'PASS_AGUABAN_ENLACE_UI')
        self.assertEqual(resultado['solicitudes_externas'], 0)
        self.assertEqual(resultado['casos'], json.loads((HERE / 'registro.json').read_text())['casos'])
        (OUT / 'resultado.json').write_text(json.dumps(resultado, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    unittest.main()
