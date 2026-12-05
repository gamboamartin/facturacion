"""Contrato de plantilla real y JS con DOM sintético; sin aplicación, BD, SMTP ni PAC."""
from pathlib import Path
from html.parser import HTMLParser
import json, os, shutil, subprocess, unittest
ROOT=Path(__file__).resolve().parents[3]
HERE=Path(__file__).resolve().parent
class Documento(HTMLParser):
    def __init__(self): super().__init__();self.tags=[]
    def handle_starttag(self,tag,attrs): self.tags.append((tag,dict(attrs)))
def render(config=None):
    config={'url':'index.php?seccion=fc_factura&accion=timbra_xml','factura_id':42,'csrf':'csrf-sintetico'} if config is None else config
    php='$cfg=json_decode(stream_get_contents(STDIN),true);$controlador=new class($cfg){public function __construct(private array $c){}public function configuracion_recuperacion_timbrado():array{return $this->c;}};include $argv[1];'
    p=subprocess.run(['php','-d','display_errors=stderr','-r',php,str(ROOT/'templates/fc_factura/recuperacion_timbrado.php')],input=json.dumps(config),text=True,capture_output=True,check=True)
    if p.stderr:raise AssertionError(p.stderr)
    return p.stdout
class RecuperacionFrontend(unittest.TestCase):
    def test_template_semantica_confirmacion_explicita_y_sin_autotimbrado(self):
        html=render();doc=Documento();doc.feed(html)
        self.assertIn('Esta revisión no timbra',html)
        self.assertTrue(any(tag=='p' and attrs.get('aria-live')=='polite' for tag,attrs in doc.tags))
        reinicio=[a for t,a in doc.tags if 'data-recuperacion-reiniciar' in a]
        self.assertEqual(len(reinicio),1);self.assertIn('disabled',reinicio[0]);self.assertEqual(reinicio[0]['type'],'button')
        scripts=[a['src']for t,a in doc.tags if t=='script'and'src'in a]
        self.assertEqual(len(scripts),1);self.assertRegex(scripts[0],r'^js/fc_factura/recuperacion-timbrado\.js\?v=[0-9]+$')
        self.assertFalse(any(t=='form'for t,a in doc.tags))
    def test_sin_configuracion_no_renderiza_herramienta(self):self.assertEqual(render({}).strip(),'')
    def test_configuracion_serializada_no_cierra_script(self):
        html=render({'url':'index.php?x=</script><img src=x onerror=evil()>','factura_id':42,'csrf':'qa'})
        self.assertNotIn('<img src=x',html);self.assertIn('\\u003C',html)
    def test_flujo_javascript_real_con_dom_sintetico(self):
        doc=Documento();doc.feed(render({'url':'index.php?seccion=fc_factura&accion=timbra_xml','factura_id':42,'csrf':'csrf-sintetico','permite_excepcion':True}));controls={}
        for tag,attrs in doc.tags:
            for name in attrs:
                if name.startswith('data-recuperacion-'):controls[name.removeprefix('data-recuperacion-')]=attrs
        node=os.environ.get('NODE_BINARY') or shutil.which('node') or '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
        p=subprocess.run([node,str(HERE/'probar_recuperacion.js')],input=json.dumps({'script':str(ROOT/'js/fc_factura/recuperacion-timbrado.js'),'controls':controls}),capture_output=True,text=True,timeout=30)
        self.assertEqual(p.returncode,0,p.stderr+p.stdout);r=json.loads(p.stdout);self.assertEqual(r['casos'],12);self.assertEqual(r['estado'],'PASS_UI_RECUPERACION_TIMBRADO');print(p.stdout.strip())
    def test_template_excepcion_solo_permiso_nuevo_y_riesgo_explicito(self):
        html=render({'url':'index.php?seccion=fc_factura&accion=timbra_xml','factura_id':42,'csrf':'qa','permite_excepcion':True})
        self.assertIn('Riesgo de duplicidad',html);self.assertIn('no confirma que el PAC no haya emitido',html)
        self.assertIn('data-recuperacion-aceptar-riesgo required',html);self.assertIn('minlength="20" maxlength="400"',html)
        self.assertNotIn('data-recuperacion-excepcion-form',render())
    def test_navegador_excepcion_teclado_validacion_acl_y_errores(self):
        cfg={'url':'index.php?seccion=fc_factura&accion=timbra_xml','factura_id':42,'csrf':'csrf-sintetico'}
        node=os.environ.get('NODE_BINARY') or shutil.which('node') or '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
        entry={'script':str(ROOT/'js/fc_factura/recuperacion-timbrado.js'),'html':render({**cfg,'permite_excepcion':True}),'html_sin_permiso':render(cfg)}
        p=subprocess.run([node,str(HERE/'probar_excepcion_navegador.js')],input=json.dumps(entry),capture_output=True,text=True,timeout=60)
        self.assertEqual(p.returncode,0,p.stderr+p.stdout);r=json.loads(p.stdout);self.assertEqual(r['estado'],'PASS_UI_EXCEPCION_TIMBRADO');self.assertEqual(r['casos'],7);print(p.stdout.strip())
if __name__=='__main__':unittest.main(verbosity=2)
