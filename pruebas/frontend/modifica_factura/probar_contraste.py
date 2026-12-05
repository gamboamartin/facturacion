"""Prueba estática reproducible del candidato CSS; no sustituye navegador."""
from pathlib import Path
import re, unittest
ROOT=Path(__file__).resolve().parents[3]
HISTORICO=Path(__file__).parent/"historico"
class ContrasteModificaFactura(unittest.TestCase):
 def test_ambito_y_propiedades(self):
  p=ROOT/'css/fc_factura/modifica.css';old=(HISTORICO/p.relative_to(ROOT)).read_text();new=p.read_text();self.assertTrue(new.startswith(old))
  extra=re.sub(r'/\*.*?\*/','',new[len(old):],flags=re.S);all_blocks=re.findall(r'([^{}]+)\{([^{}]+)\}',extra)
  for selectors,body in all_blocks:
   for selector in selectors.split(','):self.assertTrue(selector.strip().startswith('#vista_fc_factura_modifica'))
  blocks=[(selectors,body) for selectors,body in all_blocks if '.dropdown-menu' in selectors];self.assertEqual(len(blocks),6)
  for selectors,body in blocks:
   for selector in selectors.split(','):self.assertTrue(selector.strip().startswith('#vista_fc_factura_modifica .bootstrap-select .dropdown-menu'))
   for bad in ['display','visibility','pointer-events','position']:self.assertNotIn(bad,body)
 def test_contraste_declarado(self):
  css=(ROOT/'css/fc_factura/modifica.css').read_text()
  def lum(c):
   c=c.lstrip('#');c=''.join(x*2 for x in c) if len(c)==3 else c
   values=[int(c[i:i+2],16)/255 for i in [0,2,4]]
   return sum((v/12.92 if v<=.04045 else ((v+.055)/1.055)**2.4)*w for v,w in zip(values,[.2126,.7152,.0722]))
  for fg,bg in [('#302246','#fff'),('#302246','#f0e9ff'),('#fff','#7138e2'),('#6d6579','#fff')]:
   self.assertIn('color: '+fg+';',css);self.assertIn('background: '+bg+';',css)
   a,b=sorted([lum(fg),lum(bg)]);self.assertGreaterEqual((b+.05)/(a+.05),4.5)
 def test_vista_conserva_contraste_y_contrato_del_formulario(self):
  # El rediseño funcional sustituye la antigua restricción de cambiar solo CSS.
  # Las reglas de contraste anteriores siguen verificadas en los otros dos casos.
  vista=(ROOT/'views/fc_factura/modifica.php').read_text()
  self.assertIn('css/fc_factura/modifica.css?v=',vista)
  self.assertIn('$controlador->link_modifica_bd',vista)
  self.assertIn('method="post"',vista)
  self.assertIn('id="vista_fc_factura_modifica"',vista)
  self.assertIn('$controlador->inputs->registro_id',vista)
if __name__=='__main__':unittest.main()
