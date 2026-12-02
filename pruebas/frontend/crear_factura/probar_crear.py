"""Alta de factura real en Chromium, con datos ficticios y peticiones interceptadas."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import tempfile
import unittest

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]

class CrearFactura(unittest.TestCase):
    def test_alta_progresiva_y_contratos_nativos(self):
        vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'))
        node=next((p for p in [os.environ.get('NODE_BIN'),shutil.which('node'),'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'] if p and Path(p).is_file()),None)
        self.assertIsNotNone(node,'Se requiere Node o NODE_BIN')
        with tempfile.TemporaryDirectory(prefix='qa-crear-factura-')as tmp:
            stub=Path(tmp);(stub/'head').mkdir()
            for file in ['head/subtitulo.php','mensajes.php']:(stub/file).write_text('')
            env={**os.environ,'QA_ROOT':str(ROOT),'QA_VENDOR':str(vendor),'QA_STUB_TEMPLATES':tmp}
            custom=stub/'custom.php';custom.write_text('<input id="custom_field" name="custom_field" value="Particularidad conservada"><button id="custom-submit" type="submit">Guardar formato propio</button>')
            pages={}
            for key,layout in [('normal','0'),('layout','1'),('custom','0')]:
                rendered=subprocess.run(['php',str(HERE/'renderizar.php')],env={**env,'QA_LAYOUT':layout,'QA_CUSTOM_INCLUDE':str(custom) if key=='custom' else ''},capture_output=True,text=True,timeout=20)
                self.assertEqual(rendered.returncode,0,rendered.stderr);self.assertNotIn('Warning:',rendered.stdout)
                pages[key]=rendered.stdout
            script=subprocess.run(['php',str(HERE/'renderizar.php')],env={**env,'QA_RENDER_SCRIPT':'1'},capture_output=True,text=True,timeout=20)
            self.assertEqual(script.returncode,0,script.stderr)
        resources={str(p.relative_to(ROOT)):p.read_text()for folder in ['css/fc_factura','js/fc_factura']for p in(ROOT/folder).glob('*')if p.suffix in ['.css','.js']}
        entry={'pages':pages,'resources':resources,'native_script':script.stdout,'base_js':(ROOT/'js/base.js').read_text(),
            'jquery':(vendor/'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
            'selectpicker':(vendor/'gamboa.martin/template_1/assets/js/bootstrap-select.js').read_text(),
            'bootstrap_js':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/js/bootstrap.min.js').read_text(),
            'bootstrap_css':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),
            'selectpicker_css':(vendor/'gamboa.martin/template_1/assets/css/bootstrap-select.css').read_text()}
        run=subprocess.run([node,str(HERE/'probar_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=180)
        self.assertEqual(run.returncode,0,run.stdout+run.stderr)
        result=json.loads(run.stdout);self.assertEqual(result['estado'],'PASS_CREAR_FACTURA_UI')
        self.assertEqual(result['casos_ejecutados'],24)
        self.assertEqual(result['solicitudes_externas'],0);self.assertEqual(result['operaciones_fiscales'],0)
        print(json.dumps(result,ensure_ascii=False))

if __name__=='__main__':unittest.main()
