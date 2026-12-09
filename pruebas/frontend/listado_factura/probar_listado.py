"""Lista real y DataTables nativo sobre respuestas sintéticas, sin SQL o PAC."""
from pathlib import Path
import json
import base64
import os
import shutil
import subprocess
import tempfile
import unittest

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]

class ListadoFactura(unittest.TestCase):
    def test_listado_y_acciones_permitidas_en_chromium(self):
        vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'))
        node=next((p for p in [os.environ.get('NODE_BIN'),shutil.which('node'),'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']if p and Path(p).is_file()),None)
        self.assertIsNotNone(node,'Se requiere Node o NODE_BIN')
        with tempfile.TemporaryDirectory(prefix='qa-listado-factura-')as tmp:
            Path(tmp,'mensajes.php').write_text('')
            Path(tmp,'init.php').write_text('')
            pages={}
            for key,limited in [('normal','0'),('limited','1'),('fc_nota_credito','0'),('fc_complemento_pago','0')]:
                run=subprocess.run(['php',str(HERE/'renderizar.php')],cwd=ROOT,env={**os.environ,'QA_ROOT':str(ROOT),'QA_STUB_TEMPLATES':tmp,'QA_LIMITED':limited,'QA_SECTION':key if key.startswith('fc_')else'fc_factura'},capture_output=True,text=True,timeout=20)
                self.assertEqual(run.returncode,0,run.stderr);self.assertNotIn('Warning:',run.stdout);pages[key]=run.stdout
            for mode in ['denegado','permitido']:
                run=subprocess.run(['php',str(HERE/'renderizar_dispositivos.php'),mode],cwd=tmp,env={**os.environ,'QA_ROOT':str(ROOT),'QA_STUB_TEMPLATES':tmp},capture_output=True,text=True,timeout=20)
                self.assertEqual(run.returncode,0,run.stderr);self.assertEqual(run.stderr,'');pages['device_'+mode]=run.stdout
        resources={str(p.relative_to(ROOT)):p.read_text()for folder in ['css/fc_factura','js/fc_factura','js/descargas','js/documentos','js/fc_nota_credito','js/fc_complemento_pago']for p in(ROOT/folder).glob('*')if p.suffix in ['.css','.js']}
        entry={'pages':pages,'resources':resources,'overrides_css':(ROOT/'css/overrides.css').read_text(),'icons_css':(ROOT/'css/lib/bootstrap-icons-1.11.3/bootstrap-icons.min.css').read_text(),'fonts':{p.name:base64.b64encode(p.read_bytes()).decode()for p in(ROOT/'css/lib/bootstrap-icons-1.11.3/fonts').glob('*.woff*')},'base_js':(ROOT/'js/base.js').read_text(),
            'jquery':(vendor/'gamboa.martin/template_1/assets/js/jquery-2.2.1.min.js').read_text(),
            'datatable':(vendor/'gamboa.martin/template_1/node_modules/datatables.net/js/jquery.dataTables.min.js').read_text(),
            'datatable_css':(vendor/'gamboa.martin/template_1/node_modules/datatables.net-dt/css/jquery.dataTables.min.css').read_text(),
            'datatable_native':(vendor/'gamboa.martin/template_1/assets/js/datatables_init.js.php').read_text(),
            'bootstrap_css':(vendor/'gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css').read_text()}
        run=subprocess.run([node,str(HERE/'probar_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=180)
        self.assertEqual(run.returncode,0,run.stdout+run.stderr)
        result=json.loads(run.stdout);self.assertEqual(result['estado'],'PASS_LISTADO_FACTURA_UI')
        self.assertEqual(result['casos_ejecutados'],41)
        self.assertEqual(result['solicitudes_externas'],0);self.assertEqual(result['operaciones_fiscales'],0)
        print(json.dumps(result,ensure_ascii=False))

if __name__=='__main__':unittest.main()
