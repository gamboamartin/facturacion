"""Comprueba las vistas y los formularios en Chromium con datos ficticios."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = ROOT / 'pruebas/resultados/aguaban-medicion-ui'
MODOS = ['lista', 'vacio', 'consulta', 'evidencia', 'evidencia_cerrada', 'sin_permiso',
         'error', 'asociar', 'enviar', 'reenviar', 'cisterna', 'cierre_listo', 'ocr', 'ocr_solo_lectura']


class AguabanMedicionUI(unittest.TestCase):
    def test_recorrido_con_entradas_ficticias(self):
        OUTPUT.mkdir(parents=True, exist_ok=True)
        node = os.environ.get('NODE_BIN') or shutil.which('node')
        self.assertIsNotNone(node, 'Se requiere Node para ejecutar el navegador.')
        paginas = {}
        for modo in MODOS:
            proceso = subprocess.run(['php', str(HERE / 'renderizar.php'), str(ROOT), modo],
                                     capture_output=True, text=True, timeout=20, check=True)
            self.assertEqual(proceso.stderr, '')
            paginas[modo] = proceso.stdout
        datos = {
            'paginas': paginas,
            'css': (ROOT / 'css/aguaban_medicion/operacion.css').read_text(),
            'js': (ROOT / 'js/aguaban_medicion/operacion.js').read_text(),
            'ocr': (ROOT / 'js/aguaban_medicion/lectura_ocr.js').read_text(),
            'salida': str(OUTPUT),
        }
        proceso = subprocess.run([node, str(HERE / 'probar_navegador.js')],
                                 input=json.dumps(datos), text=True, capture_output=True, timeout=120)
        (OUTPUT / 'navegador.log').write_text(proceso.stdout + proceso.stderr)
        self.assertEqual(proceso.returncode, 0, proceso.stdout + proceso.stderr)
        resultado = json.loads(proceso.stdout)
        self.assertEqual(resultado['estado'], 'PASS_AGUABAN_MEDICION_UI')
        self.assertEqual(resultado['solicitudes_externas'], 0)
        registro = json.loads((HERE / 'registro.json').read_text())
        self.assertEqual(resultado['casos'], registro['casos'])
        (OUTPUT / 'resultado.json').write_text(json.dumps(resultado, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    unittest.main()
