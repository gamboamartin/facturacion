#!/usr/bin/env python3
"""Navegador aislado para la configuración guiada y la revisión; sin BD, PAC o HTTP externo."""
import json
from pathlib import Path
import subprocess
import unittest

ROOT=Path(__file__).resolve().parents[3]
HERE=Path(__file__).resolve().parent

class ValidacionesGuiadasUI(unittest.TestCase):
    def test_configuracion_y_operacion_guiadas(self):
        output=ROOT/'pruebas/resultados/validaciones-ux'
        output.mkdir(parents=True,exist_ok=True)
        for mode in ('admin','review','readonly','inbox'):
            rendered=subprocess.run(['php',str(HERE.parent/'validacion_prefactura/renderizar.php'),str(ROOT),mode],capture_output=True)
            self.assertEqual(rendered.returncode,0,rendered.stdout+rendered.stderr)
            self.assertEqual(rendered.stderr,b'')
            (output/(mode+'.html')).write_bytes(rendered.stdout)
        for mode in ('versions','capture','proposal','versions_reenvio','capture_returned','capture_returned_disabled',
                     'reenvio_pending','reenvio_approved','asignacion_admin','sin_revisor','sin_revisor_consulta',
                     'sin_candidatos','factura_sin_revisor','avisos_asignacion','avisos_reasignacion','avisos_devolucion',
                     'avisos_prefactura','avisos_factura','avisos_envio_factura',
                     'factura_con_uuid','factura_con_uuid_sin_permiso','factura_con_uuid_cancelada'):
            rendered=subprocess.run(['php',str(HERE/'renderizar_versiones.php'),str(ROOT),mode],capture_output=True)
            self.assertEqual(rendered.returncode,0,rendered.stdout+rendered.stderr)
            self.assertEqual(rendered.stderr,b'')
            (output/(mode+'.html')).write_bytes(rendered.stdout)
        node='/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node'
        result=subprocess.run([node,str(HERE/'probar_navegador.js'),str(ROOT),str(output)],capture_output=True,text=True,timeout=120)
        (output/'navegador.log').write_text(result.stdout+result.stderr)
        self.assertEqual(result.returncode,0,result.stdout+result.stderr)
        report=json.loads(result.stdout)
        self.assertEqual(report['estado'],'PASS_VALIDACIONES_UX')
        self.assertEqual(report['casos'],json.loads((HERE/'registro.json').read_text())['casos'])
        self.assertEqual(report['solicitudes_externas'],0)
        self.assertEqual(report['errores_javascript'],[])

if __name__=='__main__': unittest.main()
