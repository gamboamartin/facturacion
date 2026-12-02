"""Contratos contra eb90730 de relaciones, correos y adjuntos en vistas reales."""
from pathlib import Path
import base64
import hashlib
import json
import os
import shutil
import subprocess
import tempfile
import unittest

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]
BASELINE_COMMIT='eb907309396b97c48193a9a9c96f314b35c6329d'
BASELINES={
 'fc_factura_relaciones.php':'88d93a6fa49ed48fd12d00891255ebd70b643c4483f633d73fcbb2b061d46ae4',
 'fc_factura_correo.php':'c93a9048fe668b4cdfc97e1ef4df20087e3cc9f075c86b9a376d197522456d29',
 'fc_factura_adjunta.php':'c13628b5db3a56d75b2c4da43c480c308026edf6790eddf197b882cc034133ad',
 'fc_nota_credito_relaciones.php':'1e98bac59b098d3f263581dc79a410213972d3138371b51f2b8850080710d52e',
 'fc_nota_credito_correo.php':'25667e90523580a92f3d6f4f4516f70fce110bcb79bdbcdb4813ef8d3d5088c4',
 'fc_nota_credito_adjunta.php':'7212db58c0320c428b56318b347bf02fa642d0554a553bc6298ca48aabc99f66',
 'fc_complemento_pago_relaciones.php':'310c0fda28c39160c0fceddc29ec0bf3f8d3f4fbca7473a753ce02e8afe4c383',
 'fc_complemento_pago_correo.php':'fe70c942f7516ceec11e6cfd85b17a92d11e8f93d44f39af0c581ecf763bd41a',
 'fc_complemento_pago_adjunta.php':'aa17d7f36336c2445bcef8ff19b5071b063e9b704ecb2bd6826170da17763302',
}

class RelacionesDocumentos(unittest.TestCase):
    def test_contratos_y_captura_sin_operaciones_reales(self):
        for name,sha in BASELINES.items():self.assertEqual(hashlib.sha256((HERE/'historico'/name).read_bytes()).hexdigest(),sha,name)
        vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'))
        node=next((p for p in [os.environ.get('NODE_BIN'),shutil.which('node'),'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']if p and Path(p).is_file()),None)
        self.assertIsNotNone(node,'Se requiere Node o NODE_BIN')
        pages={}
        with tempfile.TemporaryDirectory(prefix='qa-relaciones-')as tmp:
            stub=Path(tmp);(stub/'head').mkdir()
            for file in ['head/title.php','head/subtitulo.php','mensajes.php']:(stub/file).write_text('')
            for section in ['fc_factura','fc_nota_credito','fc_complemento_pago']:
                for action in ['relaciones','correo','adjunta']:
                    variants=['normal','disabled','vacio','sin_relaciones','monto','sin_monto','colision']if action=='relaciones'else['normal','vacio','literal']
                    for variant in variants:
                        for source in ['baseline','actual']:
                            if source=='baseline'and variant=='literal':continue
                            env={**os.environ,'QA_ROOT':str(ROOT),'QA_STUB_TEMPLATES':tmp,'QA_SECTION':section,'QA_ACTION':action,'QA_VARIANT':variant,'QA_VIEW_FILE':str(HERE/'historico'/f'{section}_{action}.php')if source=='baseline'else''}
                            run=subprocess.run(['php',str(HERE/'renderizar.php')],cwd=ROOT,env=env,capture_output=True,text=True,timeout=20)
                            self.assertEqual(run.returncode,0,run.stderr);self.assertNotIn('Warning:',run.stdout)
                            pages[f'{section}:{action}:{variant}:{source}']=run.stdout
        resources={str(p.relative_to(ROOT)):p.read_text()for folder in ['css/documentos','js/documentos']for p in(ROOT/folder).glob('*')if p.suffix in ['.css','.js']}
        entry={'pages':pages,'resources':resources,'baseline_commit':BASELINE_COMMIT,'native_nc':(ROOT/'js/fc_nota_credito/relaciones.js').read_text(),
            'overrides_css':(ROOT/'css/overrides.css').read_text(),'icons_css':(ROOT/'css/lib/bootstrap-icons-1.11.3/bootstrap-icons.min.css').read_text(),'fonts':{p.name:base64.b64encode(p.read_bytes()).decode()for p in(ROOT/'css/lib/bootstrap-icons-1.11.3/fonts').glob('*.woff*')},
            'jquery':(vendor/'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
            'selectpicker':(vendor/'gamboa.martin/template_1/assets/js/bootstrap-select.js').read_text(),
            'bootstrap_js':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/js/bootstrap.min.js').read_text(),
            'bootstrap_css':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),
            'selectpicker_css':(vendor/'gamboa.martin/template_1/assets/css/bootstrap-select.css').read_text()}
        run=subprocess.run([node,str(HERE/'probar_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=240)
        self.assertEqual(run.returncode,0,run.stdout+run.stderr)
        result=json.loads(run.stdout);self.assertEqual(result['estado'],'PASS_RELACIONES_DOCUMENTOS_UI')
        self.assertEqual(result['casos_ejecutados'],42)
        self.assertEqual(result['solicitudes_externas'],0);self.assertEqual(result['operaciones_reales'],0)
        print(json.dumps(result,ensure_ascii=False))

if __name__=='__main__':unittest.main()
