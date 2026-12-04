#!/usr/bin/env python3
"""Render y contratos visuales con fixtures ficticios, sin BD/PAC/configuración privada."""
from pathlib import Path
import hashlib,json,subprocess,sys,xml.etree.ElementTree as ET
HERE=Path(__file__).resolve().parent;ROOT=HERE.parents[1]
out=Path(sys.argv[1] if len(sys.argv)>1 else '/tmp/pdf-gutell-finarq-qa');out.mkdir(parents=True,exist_ok=True)
subprocess.run(['php',str(HERE/'renderizar.php'),str(out)],check=True)
def cmd(*a):return subprocess.check_output(a,text=True)
cases=[];checks=0
for name in ['gutell','gutell_extensa','gutell_pendiente','gutell_logo','finarq_cp_multimoneda','finarq_cp_extenso','gutell_cp_multimoneda','gutell_cp_extenso','gutell_nc','gutell_nc_extensa']:
 p=out/(name+'.pdf');text=cmd('pdftotext','-layout',str(p),'-');(out/(name+'.txt')).write_text(text)
 info=cmd('pdfinfo',str(p));assert '612 x 792 pts (letter)' in info;checks+=1
 words=ET.fromstring(cmd('pdftotext','-bbox',str(p),'-'));pages=words.findall('.//{*}page')
 for page in pages:
  for w in page.findall('.//{*}word'):
   x,y,x2,y2=[float(w.attrib[k])for k in ['xMin','yMin','xMax','yMax']]
   assert 30<=x<=x2<=583 and 20<=y<=y2<=780,(name,w.text,w.attrib)
 checks+=1
 assert 'FIN171207CKA' not in text and 'GUTELL ADVISORS' not in text;checks+=1
 if name.startswith('gutell') and not name.startswith('gutell_cp'):
  assert ('Nota de crédito' if name.startswith('gutell_nc') else 'Factura') in text and 'EMISOR DEMOSTRACIÓN' in text and 'CLIENTE DE PRUEBA' in text;checks+=1
  assert 'Valor Unitario' in text and 'Obj impuesto' in text and '$1,000.123456' in text;checks+=1
  assert '$160.00' in text and '$100.00' in text and '$106.67' in text and '$953.33' in text;checks+=1
  assert 'FinArq' not in info and 'FINARQ' not in text;checks+=1
  if name in ['gutell_extensa','gutell_nc_extensa']:assert 'CONCEPTO-QA-60' in text and len(pages)>2;checks+=1
  if name=='gutell_pendiente':assert 'PENDIENTE' in text and '11111111-2222-4333' not in text;checks+=1
 else:
  assert 'Complemento de pago' in text and 'EMISOR FICTICIO ÁRBOL' in text and 'RECEPTOR FICTICIO MUÑOZ' in text;checks+=1
  assert 'Pago QA dinámico' in text and '10102030' in text and '$2,430.00' in text;checks+=1
  assert '$730.00' in text and '$100.00' in text and 'USD' in text and '17.000000' in text;checks+=1
  assert '$580.00' in text and '$1,160.00' in text and '0.160000' in text;checks+=1
  assert 'Saldo' in text and 'Equiv' in text and 'Serie' in text and 'Tipo de factor' in text;checks+=1
  if name in ['finarq_cp_extenso','gutell_cp_extenso']:
   plain=''.join(cmd('pdftotext',str(p),'-').split()).replace('DOC-QA-','DOC-QA')
   assert plain.count('DOC-QA36')==2 and len(pages)>2;checks+=1
 subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','1200','-png',str(p),str(out/name)],check=True,capture_output=True)
 cases.append({'caso':name,'paginas':len(pages),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})

# La versión con logo mantiene el texto y agrega exactamente una imagen de marca.
def imagenes(nombre):
 return len([l for l in cmd('pdfimages','-list',str(out/(nombre+'.pdf'))).splitlines()[2:] if ' image ' in l])
assert imagenes('gutell_logo')==imagenes('gutell')+int(cmd('pdfinfo',str(out/'gutell_logo.pdf')).split('Pages:')[1].split()[0])
assert cmd('pdftotext',str(out/'gutell_logo.pdf'),'-')==cmd('pdftotext',str(out/'gutell.pdf'),'-')
print('PASS_LOGO_GUTELL')

r={'estado':'PASS_PDF_GUTELL_FINARQ','casos':cases,'comprobaciones':checks,'pac':0,'smtp':0,'bd':0,'limite':'Requiere inspección humana de PNG y páginas extensas; no valida firma fiscal ni XSD.'}
(out/'resultado.json').write_text(json.dumps(r,ensure_ascii=False,indent=2));print(json.dumps(r,ensure_ascii=False))
