"""Prefactura en Chromium real y PDF comercial con datos sintéticos; sin aplicación ni PAC."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import unittest

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = ROOT / 'pruebas/resultados/prefactura-ui'


class PrefacturaUI(unittest.TestCase):
    def test_captura_revision_vinculo_y_pdf_comercial(self):
        OUTPUT.mkdir(parents=True, exist_ok=True)
        node = next((p for p in [os.environ.get('NODE_BIN'), shutil.which('node'),
                     '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node']
                     if p and Path(p).is_file()), None)
        self.assertIsNotNone(node, 'Se requiere Node para la prueba de navegador.')
        modos = ['alta','modifica','consulta','facturada','anulada','sin_permisos','lista','precision','guardada_antigua','guardada_manual','folios','folios_maliciosos','folios_sin_permiso','lista_sin_folios','pdf','pdf_precision']
        html = {}
        for modo in modos:
            p = subprocess.run(['php', str(HERE/'renderizar.php'), str(ROOT), modo], capture_output=True, text=True, timeout=20)
            self.assertEqual(p.returncode, 0, p.stdout+p.stderr)
            self.assertEqual(p.stderr, '')
            html[modo] = p.stdout
        entrada = {'html':html,'css':(ROOT/'css/fc_prefactura/prefactura.css').read_text(),
                   'js':(ROOT/'js/fc_prefactura/prefactura.js').read_text(),
                   'js_folios':(ROOT/'js/fc_prefactura/folios.js').read_text(),'output':str(OUTPUT)}
        p = subprocess.run([node,str(HERE/'probar_navegador.js')], input=json.dumps(entrada), capture_output=True, text=True, timeout=120)
        (OUTPUT/'navegador.log').write_text(p.stdout+p.stderr)
        self.assertEqual(p.returncode, 0, p.stdout+p.stderr)
        resultado = json.loads(p.stdout)
        self.assertEqual(resultado['estado'], 'PASS_PREFACTURA_UI')
        registro = json.loads((HERE/'registro.json').read_text())
        self.assertEqual(registro['casos_previstos'], 35)
        self.assertEqual(len(registro['casos']), 35)
        self.assertEqual(resultado['casos_ejecutados'], 35)
        self.assertEqual(resultado['casos'], registro['casos'])
        self.assertEqual(resultado['solicitudes_externas'], 0)
        (OUTPUT/'resultado.json').write_text(json.dumps(resultado,ensure_ascii=False,indent=2))
        for modo in ['pdf','consulta']:
            self.assertNotIn('<img src=x', html[modo])
            self.assertIn('&lt;img src=x', html[modo])
        self.assertIn('DOCUMENTO COMERCIAL SIN VALOR FISCAL',html['pdf'])
        self.assertNotIn('Sello SAT',html['pdf'])
        self.assertNotIn('Folio fiscal',html['pdf'])
        self.assertIn('$0.3333',html['pdf_precision'])
        self.assertIn('$0.3333',html['precision'])
        pdf_html = OUTPUT/'prefactura.html'
        pdf_html.write_text(html['pdf'])
        candidatos = [Path(os.environ.get('FUENTE_VENDOR','/no-disponible')),
                      Path(os.environ.get('QA_VENDOR','/no-disponible')),
                      Path(os.environ.get('QA_CSD_DEPS','/no-disponible'))/'vendor', ROOT/'vendor']
        vendor = next((v for v in candidatos if (v/'dompdf/dompdf').is_dir() and (v/'autoload.php').is_file()),None)
        self.assertIsNotNone(vendor,'Se requiere Dompdf instalado desde las dependencias existentes del laboratorio.')
        p = subprocess.run(['php',str(HERE/'renderizar_pdf.php'),str(vendor),str(ROOT),str(pdf_html),str(OUTPUT/'prefactura.pdf')],capture_output=True,text=True,timeout=60)
        self.assertEqual(p.returncode,0,p.stdout+p.stderr)
        self.assertEqual(p.stderr,'')
        p = subprocess.run(['pdftotext',str(OUTPUT/'prefactura.pdf'),'-'],capture_output=True,text=True,timeout=20)
        self.assertEqual(p.returncode,0,p.stderr)
        self.assertIn('PREFACTURA',p.stdout)
        self.assertIn('sin valor fiscal',p.stdout.lower())
        self.assertIn('PF-FICTICIA',p.stdout)
        self.assertIn('CALLE QA 123 COLONIA FICTICIA',p.stdout)
        self.assertIn('01000',p.stdout)
        self.assertIn('601 General de Ley Personas Morales',p.stdout)
        self.assertIn('$116.00',p.stdout)
        self.assertNotIn('UUID',p.stdout)
        p = subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','1400','-png',str(OUTPUT/'prefactura.pdf'),str(OUTPUT/'prefactura-pdf')],capture_output=True,text=True,timeout=30)
        self.assertEqual(p.returncode,0,p.stderr)
        print('PASS_PREFACTURA_UI_Y_PDF_COMERCIAL')


if __name__ == '__main__':
    unittest.main()
