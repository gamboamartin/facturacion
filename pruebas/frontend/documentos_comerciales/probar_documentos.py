"""Formularios NC y CP reales en navegador; operaciones sólo sintéticas."""
from pathlib import Path
import base64
import json
import os
import shutil
import subprocess
import tempfile
import unittest

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]

class DocumentosComerciales(unittest.TestCase):
    def test_formularios_y_contratos_de_nota_y_complemento(self):
        vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'))
        node=next((p for p in [os.environ.get('NODE_BIN'),shutil.which('node'),'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']if p and Path(p).is_file()),None)
        self.assertIsNotNone(node,'Se requiere Node o NODE_BIN')
        with tempfile.TemporaryDirectory(prefix='qa-documentos-')as tmp:
            stub=Path(tmp);(stub/'head').mkdir();(stub/'botons/submit').mkdir(parents=True)
            for f in ['head/title.php','head/subtitulo.php','mensajes.php']:(stub/f).write_text('')
            for action in ['alta_bd','modifica_bd']:
                shutil.copy2(vendor/'gamboa.martin/template_1/template/botons/submit'/f'{action}.php',stub/'botons/submit'/f'{action}.php')
            custom=stub/'custom.php';custom.write_text('<input name="custom_field" id="custom_field" value="Formato particular QA"><button type="submit" id="custom-submit">Guardar formato propio</button>')
            pages={}
            for section in ['fc_nota_credito','fc_complemento_pago']:
                for action in ['alta','modifica']:
                    variants=['normal','custom']if action=='alta'else ['normal','disabled']
                    if section=='fc_complemento_pago'and action=='modifica':variants+=['sin_pago','sin_pago_disabled','vacio','multiple']
                    for variant in variants:
                        env={**os.environ,'QA_ROOT':str(ROOT),'QA_STUB_TEMPLATES':tmp,'QA_SECTION':section,'QA_ACTION':action,'QA_VARIANT':variant,'QA_DISABLED':'1'if 'disabled'in variant else'0','QA_CUSTOM_INCLUDE':str(custom)if variant=='custom'else''}
                        run=subprocess.run(['php',str(HERE/'renderizar.php')],cwd=ROOT,env=env,capture_output=True,text=True,timeout=20)
                        self.assertEqual(run.returncode,0,run.stderr);self.assertNotIn('Warning:',run.stdout)
                        pages[f'{section}:{action}:{variant}']=run.stdout
        resources={str(p.relative_to(ROOT)):p.read_text()for folder in ['css/fc_factura','css/fc_nota_credito','css/fc_complemento_pago','js/fc_nota_credito','js/fc_complemento_pago']for p in(ROOT/folder).glob('*')if p.suffix in ['.css','.js']}
        resources['js/_facturacion.js']=(ROOT/'js/_facturacion.js').read_text()
        entry={'pages':pages,'resources':resources,'base_js':(ROOT/'js/base.js').read_text(),'overrides_css':(ROOT/'css/overrides.css').read_text(),
            'icons_css':(ROOT/'css/lib/bootstrap-icons-1.11.3/bootstrap-icons.min.css').read_text(),'fonts':{p.name:base64.b64encode(p.read_bytes()).decode()for p in(ROOT/'css/lib/bootstrap-icons-1.11.3/fonts').glob('*.woff*')},
            'jquery':(vendor/'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
            'selectpicker':(vendor/'gamboa.martin/template_1/assets/js/bootstrap-select.js').read_text(),
            'bootstrap_js':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/js/bootstrap.min.js').read_text(),
            'bootstrap_css':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),
            'selectpicker_css':(vendor/'gamboa.martin/template_1/assets/css/bootstrap-select.css').read_text()}
        run=subprocess.run([node,str(HERE/'probar_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=240)
        self.assertEqual(run.returncode,0,run.stdout+run.stderr)
        result=json.loads(run.stdout);self.assertEqual(result['estado'],'PASS_DOCUMENTOS_COMERCIALES_UI')
        self.assertEqual(result['casos_ejecutados'],45)
        self.assertEqual(result['solicitudes_externas'],0);self.assertEqual(result['operaciones_fiscales'],0)
        print(json.dumps(result,ensure_ascii=False))

if __name__=='__main__':unittest.main()
