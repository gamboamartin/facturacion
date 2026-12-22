"""Configuración de puntos y equipos en Chromium, con datos ficticios y recursos locales."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUT = ROOT / 'pruebas/resultados/aguaban-configuracion-ui'
ASSETS = ROOT / 'vendor/gamboa.martin/template_1/assets'
MODOS = ('punto_alta', 'punto_control', 'punto_cisterna', 'punto_cisterna_control', 'punto_restringido', 'medidor')
RECURSOS = {
    '/fixture/bootstrap.css': ASSETS / 'libraries/bootstrap/dist/css/bootstrap.min.css',
    '/fixture/bootstrap-select.css': ASSETS / 'css/bootstrap-select.min.css',
    '/fixture/jquery.js': ASSETS / 'js/jquery-2.2.1.min.js',
    '/fixture/tether.js': ASSETS / 'libraries/tether/dist/js/tether.min.js',
    '/fixture/bootstrap.js': ASSETS / 'libraries/bootstrap/dist/js/bootstrap.min.js',
    '/fixture/bootstrap-select.js': ASSETS / 'js/bootstrap-select.min.js',
    '/css/aguaban_punto_medicion/configuracion.css': ROOT / 'css/aguaban_punto_medicion/configuracion.css',
    '/js/aguaban_punto_medicion/configuracion.js': ROOT / 'js/aguaban_punto_medicion/configuracion.js',
}


class AguabanConfiguracionUI(unittest.TestCase):
    def test_configuracion_en_navegador(self):
        OUT.mkdir(parents=True, exist_ok=True)
        with tempfile.TemporaryDirectory() as directorio:
            plantillas = Path(directorio)
            (plantillas / 'head').mkdir()
            (plantillas / 'head/title.php').write_text('<h1>Catálogo de Aguabán</h1>')
            (plantillas / 'mensajes.php').write_text('')
            paginas = {modo: subprocess.run(['php', str(HERE / 'renderizar.php'), str(ROOT), modo, directorio],
                       check=True, capture_output=True, text=True, timeout=20).stdout for modo in MODOS}
        datos = {
            'paginas': paginas,
            'recursos': {url: ruta.read_text() for url, ruta in RECURSOS.items()},
            'salida': str(OUT),
        }
        node = os.environ.get('NODE_BIN') or shutil.which('node')
        self.assertIsNotNone(node, 'Node es requerido para ejecutar Chromium.')
        proceso = subprocess.run([node, str(HERE / 'probar_navegador.js')],
                                 input=json.dumps(datos), text=True, capture_output=True, timeout=90)
        (OUT / 'navegador.log').write_text(proceso.stdout + proceso.stderr)
        self.assertEqual(proceso.returncode, 0, proceso.stdout + proceso.stderr)
        resultado = json.loads(proceso.stdout)
        self.assertEqual(resultado['estado'], 'PASS_AGUABAN_CONFIGURACION_UI')
        self.assertEqual(resultado['solicitudes_externas'], 0)
        self.assertEqual(resultado['casos'], json.loads((HERE / 'registro.json').read_text())['casos'])
        (OUT / 'resultado.json').write_text(json.dumps(resultado, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    unittest.main()
