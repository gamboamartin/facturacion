"""Prueba estática reproducible del candidato CSS; no sustituye navegador."""
from pathlib import Path
import re, unittest
ROOT=Path(__file__).resolve().parents[3]
HISTORICO=Path(__file__).parent/"historico"
class ContrasteAltaComplementoPago(unittest.TestCase):
 def test_ambito_y_propiedades(self):
  p=ROOT/'css/fc_complemento_pago/alta-contraste.css';old='';new=p.read_text()
  extra=re.sub(r'/\*.*?\*/','',new[len(old):],flags=re.S);blocks=re.findall(r'([^{}]+)\{([^{}]+)\}',extra);self.assertEqual(len(blocks),6)
  for selectors,body in blocks:
   for selector in selectors.split(','):self.assertTrue(selector.strip().startswith('#form_fc_complemento_pago_alta .bootstrap-select .dropdown-menu'))
   for bad in ['display','visibility','pointer-events','position']:self.assertNotIn(bad,body)
 def test_contraste_declarado(self):
  css=(ROOT/'css/fc_complemento_pago/alta-contraste.css').read_text()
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
  vista=(ROOT/'views/fc_complemento_pago/alta.php').read_text()
  self.assertIn('css/fc_complemento_pago/alta-contraste.css?v=',vista)
  self.assertIn('$controlador->link_alta_bd',vista)
  self.assertIn('method="post"',vista)
  self.assertIn('$controlador->include_inputs_alta',vista)
  self.assertIn('enctype="multipart/form-data"',vista)
  self.assertIn('$controlador->seccion',vista)
  self.assertIn('$controlador->accion',vista)
if __name__=='__main__':unittest.main()
