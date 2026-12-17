#!/usr/bin/env python3
"""Métricas heredadas idénticas y fuentes JSON embebidas en FPDI real, sin BD/PAC."""
from pathlib import Path
import hashlib
import json
import os
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
HERE = Path(__file__).resolve().parent


def run(args, **kwargs):
    result = subprocess.run(args, capture_output=True, text=True, timeout=60, **kwargs)
    if result.returncode:
        raise RuntimeError('comando_fallido:' + str(args[0]) + ':' + result.stderr[-1200:])
    return result


def main():
    report = {'estado':'BLOQUEADO', 'casos':[], 'alcance':'PDF sintético; sin BD, configuración privada, PAC ni documentos reales.'}
    watched = [ROOT/'orm/_PDF/aguaban/_factura_and_nota_credito.php', ROOT/'orm/_PDF/__CUSTOM_FPDI.php']
    watched += [ROOT/'plantillas/fonts'/name for name in ['DejaVuSans.php','DejaVuSans-Bold.php','DejaVuSans.json','DejaVuSans-Bold.json','DejaVuSans.z','DejaVuSans-Bold.z']]
    try:
        before = {str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in watched}
        vendor = (Path(os.environ.get('QA_CSD_DEPS', ROOT))/'vendor').resolve(strict=True)
        if not (vendor/'autoload.php').is_file():
            raise RuntimeError('dependencias_aisladas_ausentes')
        out = ROOT/'pruebas/resultados/pdf-fuentes-aguaban'
        out.mkdir(parents=True, exist_ok=True)
        output = Path(tempfile.mkdtemp(prefix='render-', dir=out))/'fuentes.pdf'
        env = {'PATH':os.environ.get('PATH','/usr/bin:/bin'), 'HOME':'/tmp', 'LANG':'C.UTF-8',
               'PDF_SOURCE':str(ROOT), 'PDF_VENDOR':str(vendor), 'PDF_OUTPUT':str(output)}
        php = run(['php','-d','allow_url_fopen=0','-d','allow_url_include=0','-d',
                   'disable_functions=fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,mysqli_connect,mysqli_real_connect',
                   str(HERE/'renderizar.php')], env=env)
        if php.stderr.strip():
            raise RuntimeError('stderr_render:' + php.stderr[-1000:])
        data = json.loads(php.stdout)
        if data.get('estado') != 'PASS' or data.get('metricas_equivalentes') != ['DejaVuSans','DejaVuSans-Bold']:
            raise RuntimeError('metricas_no_acreditadas')
        text = run(['pdftotext',str(output),'-']).stdout
        if text.count(data['texto']) != 2:
            raise RuntimeError('texto_o_acentos_perdidos')
        fonts = run(['pdffonts',str(output)]).stdout
        if 'DejaVuSans' not in fonts or 'DejaVuSans-Bold' not in fonts:
            raise RuntimeError('fuentes_no_embebidas')
        font_rows = fonts.splitlines()[2:]
        if len(font_rows) != 2 or any(len(line.split()) < 6 or line.split()[-5] != 'yes' for line in font_rows):
            raise RuntimeError('incrustacion_incompleta')
        if before != {str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in watched}:
            raise RuntimeError('fuentes_modificadas_durante_prueba')
        report.update(estado='PASS', casos=['metricas_regular_equivalentes','metricas_negrita_equivalentes','pdf_json_embebido_con_acentos'],
                      artefacto=str(output), pdf_sha256=hashlib.sha256(output.read_bytes()).hexdigest(), fuentes_sha256=before)
    except Exception as error:
        report['bloqueo'] = str(error)
    (ROOT/'pruebas/resultados').mkdir(exist_ok=True)
    (ROOT/'pruebas/resultados/pdf_fuentes_aguaban.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
    print(json.dumps(report,ensure_ascii=False))
    return 0 if report['estado']=='PASS' else 1


if __name__=='__main__':
    sys.exit(main())
