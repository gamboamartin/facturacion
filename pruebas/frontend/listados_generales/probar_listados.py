#!/usr/bin/env python3
"""Regresión común en Chromium con datos sintéticos, sin BD ni HTTP saliente."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import unittest

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]

class ListadosGeneralesUI(unittest.TestCase):
    def test_listados_reales_y_contratos_por_familia(self):
        vendor=Path(os.environ.get('QA_VENDOR',ROOT/'vendor'))
        node=next((p for p in [os.environ.get('NODE_BIN'),shutil.which('node'),'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'] if p and Path(p).is_file()),None)
        self.assertIsNotNone(node)
        pins=json.loads((HERE/'recursos/registro.json').read_text())
        for name,pin in pins.items():
            self.assertEqual(hashlib.sha256((HERE/'recursos'/name).read_bytes()).hexdigest(),pin['sha256'])
        bulk=subprocess.run(['php',str(HERE/'renderizar_masiva.php'),str(ROOT)],capture_output=True,text=True)
        self.assertEqual(bulk.returncode,0,bulk.stderr);self.assertEqual(bulk.stderr,'')
        prefactura=subprocess.run(['php',str(ROOT/'pruebas/frontend/prefactura/renderizar.php'),str(ROOT),'lista'],capture_output=True,text=True)
        self.assertEqual(prefactura.returncode,0,prefactura.stderr);self.assertEqual(prefactura.stderr,'')
        resources={}
        for folder in ['css/listados','js/listados','js/fc_factura','js/descargas','css/fc_factura','css/fc_prefactura','css/documentos','js/documentos']:
            for p in (ROOT/folder).glob('*'):
                if p.suffix in ['.css','.js']:resources[str(p.relative_to(ROOT))]=p.read_text()
        assets=vendor/'gamboa.martin/template_1/assets'
        entry={'resources':resources,'bulk':bulk.stdout,'prefactura':prefactura.stdout,
               'jquery':(assets/'js/jquery-2.2.1.min.js').read_text(),
               'datatable':(assets/'js/datatables.min.js').read_text(),
               'native':(assets/'js/datatables_init.js.php').read_text(),'base':(ROOT/'js/base.js').read_text(),
               'bootstrap':(assets/'libraries/bootstrap/dist/css/bootstrap.min.css').read_text(),
               'theme':(assets/'css/winter-flat.css').read_text(),
               'datatable_css':(assets/'css/datatables.min.css').read_text(),
               'overrides':(ROOT/'css/overrides.css').read_text(),
               'footable':(assets/'libraries/footable-jquery/js/footable.js').read_text(),
               'footable_init':(assets/'js/footable_init.js').read_text(),
               'footable_css':(assets/'libraries/footable-jquery/css/footable.bootstrap.min.css').read_text(),
               'plugins':{n:(HERE/'recursos'/n).read_text() for n in pins}}
        output=ROOT/'pruebas/resultados/listados-generales';output.mkdir(parents=True,exist_ok=True)
        process=subprocess.run([node,str(HERE/'probar_navegador.js'),str(output)],input=json.dumps(entry),capture_output=True,text=True,timeout=180)
        (output/'navegador.log').write_text(process.stdout+process.stderr)
        self.assertEqual(process.returncode,0,process.stdout+process.stderr)
        report=json.loads(process.stdout)
        self.assertEqual(report['estado'],'PASS_LISTADOS_GENERALES_UI')
        self.assertEqual(report['casos'],json.loads((HERE/'registro.json').read_text())['casos'])
        self.assertEqual(report['solicitudes_externas'],0)
        self.assertEqual(report['operaciones_fiscales'],0)
        (output/'resultado.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
        print(json.dumps(report,ensure_ascii=False))

if __name__=='__main__':unittest.main()
