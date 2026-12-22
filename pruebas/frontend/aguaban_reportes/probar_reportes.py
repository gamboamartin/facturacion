"""Comprueba la hoja web en Chromium con el DTO del reporte y datos ficticios."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUT = ROOT / 'pruebas/resultados/aguaban-reportes-ui'
MODOS = ('diario', 'semanal', 'mensual', 'restringido', 'vacio', 'error')
RECURSOS = (
    'css/aguaban_medicion/operacion.css',
    'css/aguaban_medicion/reporte.css',
    'js/aguaban_medicion/operacion.js',
    'js/aguaban_medicion/reporte.js',
)


class AguabanReportesUI(unittest.TestCase):
    def test_reportes_web(self):
        OUT.mkdir(parents=True, exist_ok=True)
        paginas = {}
        for modo in MODOS:
            render = subprocess.run(
                ['php', str(HERE / 'renderizar.php'), str(ROOT), modo],
                check=True, capture_output=True, text=True, timeout=20,
            )
            self.assertEqual(render.stderr, '')
            paginas[modo] = render.stdout

        node = os.environ.get('NODE_BIN') or shutil.which('node')
        self.assertIsNotNone(node, 'Node es requerido para ejecutar Chromium.')
        datos = {
            'paginas': paginas,
            'recursos': {'/' + ruta: (ROOT / ruta).read_text() for ruta in RECURSOS},
            'salida': str(OUT),
        }
        proceso = subprocess.run(
            [node, str(HERE / 'probar_navegador.js')],
            input=json.dumps(datos), text=True, capture_output=True, timeout=90,
        )
        (OUT / 'navegador.log').write_text(proceso.stdout + proceso.stderr)
        self.assertEqual(proceso.returncode, 0, proceso.stdout + proceso.stderr)
        resultado = json.loads(proceso.stdout)
        self.assertEqual(resultado['estado'], 'PASS_AGUABAN_REPORTES_UI')
        self.assertEqual(resultado['solicitudes_externas'], 0)
        self.assertEqual(resultado['casos'], json.loads((HERE / 'registro.json').read_text())['casos'])
        (OUT / 'resultado.json').write_text(json.dumps(resultado, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    unittest.main()
