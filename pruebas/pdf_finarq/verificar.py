#!/usr/bin/env python3
"""PDF sintético sinBD/PAC; exige PHP+vendor aplicación y Poppler, salida privada opcional."""
import json, os, pathlib, subprocess, sys, xml.etree.ElementTree as ET
base=pathlib.Path(__file__).resolve().parents[2]
out=pathlib.Path(sys.argv[1] if len(sys.argv)>1 else '/tmp/finarq-pdf-20261202')
subprocess.run(['php',str(pathlib.Path(__file__).with_name('renderizar.php')),str(out)],check=True)
def cmd(*a):return subprocess.check_output(a,text=True)
checks=0;results=[]
for path in sorted(out.glob('*.pdf')):
    if path.name not in {'factura.pdf','nota_credito.pdf','complemento_pago.pdf','factura_extensa.pdf','complemento_extenso.pdf','pendiente.pdf','sellos_extensos.pdf','campos_extensos.pdf','sin_conceptos.pdf'}:continue
    text=cmd('pdftotext','-layout',str(path),'-')
    info=cmd('pdfinfo',str(path));assert '612 x 792 pts (letter)' in info,path
    assert 'FIN171207CKA' not in text and 'Razón social\n' not in text,path
    assert 'EMISOR DEMOSTRACIÓN SA DE CV' in text,path
    assert 'CLIENTE DE PRUEBA & ASOCIADOS' in text,path
    # CP adopta el encabezado de certificación solicitado; FC/NC conservan el layout previo.
    if not path.stem.startswith('complemento'):assert 'Certificación fiscal' not in text,path
    checks+=5
    bbox=cmd('pdftotext','-bbox',str(path),'-')
    doc=ET.fromstring(bbox);pages=doc.findall('.//{*}page')
    for page in pages:
        for w in page.findall('.//{*}word'):
            x,y,x2,y2=[float(w.attrib[k]) for k in ['xMin','yMin','xMax','yMax']]
            assert 39<=x<=x2<=560 and 27<=y<=y2<=780,(path.name,w.text,w.attrib)
    checks+=1
    if not path.stem.startswith('complemento'):
        assert 'TOTALES DEL COMPLEMENTO' not in text,path;checks+=1
        if path.stem!='sin_conceptos':assert 'DESGLOSE DE IMPUESTOS' in text and '001 ISR' in text and '002 IVA' in text and '100.00' in text and '106.67' in text,path;checks+=1
    if path.stem=='sin_conceptos':assert 'CONCEPTOS' in text and 'Obj impuesto' in text and 'Servicios profesionales' not in text;checks+=1
    if path.stem=='nota_credito':assert 'Nota de crédito' in text and '\nFactura\n' not in text;checks+=1
    if path.stem=='factura_extensa':assert 'Concepto 65:' in text and len(pages)>2;checks+=1
    # La nueva cuadrícula conserva 72 UUID de documentos + 1 relación general.
    if path.stem=='complemento_extenso':assert text.count('99999999-8888-4777')==73 and len(pages)>2;checks+=1
    if path.stem=='pendiente':assert 'COMPROBANTE PENDIENTE DE TIMBRAR' in text and '11111111-2222-4333' not in text;checks+=1
    if path.stem=='sellos_extensos':assert len(pages)>3 and text.count('CONTINUACIÓN')>2;checks+=1
    results.append({'caso':path.stem,'paginas':len(pages)})
asset=cmd('pdftotext',str(base/'plantillas/finarq/documento.pdf'),'-');assert not asset.strip();checks+=1
print(json.dumps({'pass':True,'comprobaciones':checks,'documentos':results},ensure_ascii=False))
