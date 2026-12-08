#!/usr/bin/env python3
"""PDF IVITEC reales con datos sintéticos; sin servicios ni datos de producción."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,unicodedata,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parents[2];HERE=Path(__file__).resolve().parent
out=Path(sys.argv[1] if len(sys.argv)>1 else os.environ.get('QA_PDF_IVITEC_OUTPUT',ROOT/'.git/qa/pdf-ivitec'))
out.mkdir(parents=True,exist_ok=True)
registry=json.loads((HERE/'registro.json').read_text());results=[]
def command(*args):return subprocess.check_output(args,text=True)
def require(condition,message):
 if not condition:raise AssertionError(message)
try:
 vendor=Path(os.environ.get('PDF_VENDOR') or os.environ.get('FUENTE_VENDOR') or ROOT/'vendor')
 env={**os.environ,'PDF_VENDOR':str(vendor)}
 proc=subprocess.run(['php','-d','allow_url_fopen=0','-d','allow_url_include=0','-d','disable_functions=fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,mysqli_connect,mysqli_real_connect',str(HERE/'renderizar.php'),str(out)],env=env,capture_output=True,text=True,check=True)
 require(not proc.stderr.strip(),'Errores PHP: '+proc.stderr[-2000:])
 for name in registry['documentos']:
  path=out/(name+'.pdf');text=unicodedata.normalize('NFKC',command('pdftotext','-layout',str(path),'-')).replace('\u200b','');(out/(name+'.txt')).write_text(text)
  compact=' '.join(text.split());plain=''.join(text.split())
  require('612 x 792 pts (letter)' in command('pdfinfo',str(path)),name+': papel no Carta')
  pages=ET.fromstring(command('pdftotext','-bbox',str(path),'-')).findall('.//{*}page')
  for page in pages:
   for word in page.findall('.//{*}word'):
    x,y,x2,y2=[float(word.attrib[k])for k in ['xMin','yMin','xMax','yMax']]
    require(22<=x<=x2<=590 and 15<=y<=y2<=780,(name,word.text,word.attrib))
  require('FIN171207CKA' not in text and 'GUTELL ADVISORS' not in text,name+': datos ajenos')
  require('ivitec.com.mx' in text,name+': pie IVITEC ausente')
  words_compact=''.join(unicodedata.normalize('NFKC',w.text or '').replace('\u200b','') for page in pages for w in page.findall('.//{*}word'))
  pending=name.endswith('pendiente')
  images=[line for line in command('pdfimages','-list',str(path)).splitlines()[2:] if len(line.split())>2 and line.split()[2]=='image']
  require(len(images)==(1 if pending else 2),name+': marca/QR ausente o QR ficticio en pendiente')
  require(('PENDIENTE' in text.upper())==pending,name+': estado incorrecto')
  if pending:
   require('11111111-' not in text and 'SELLOFICTICIO' not in text and 'AbCdEf0123' not in text,name+': certificación simulada')
  else:
   require('11111111-' in text,name+': UUID ausente')
   require('Certificación fiscal' in compact,name+': certificación ausente')
  if name.startswith('complemento'):
   for value in ['Complemento de pago','EMISOR FICTICIO ÁRBOL','RECEPTOR FICTICIO MUÑOZ','USD','17.000000','$2,430.00','$730.00','$100.00']:
    require(value in compact,name+': campo ausente '+value)
   require('OP-QA-042' in compact,name+': número de operación ausente')
   if name=='complemento_extenso':require(words_compact.count('DOC-IVITEC-36')==2 and len(pages)>2,name+': documentos truncados')
  else:
   for value in [('Nota de crédito' if name.startswith('nota_credito') else 'Factura'),'EMISOR DEMOSTRACIÓN SA DE CV','CLIENTE DE PRUEBA & ASOCIADOS','$1,000.123456','$953.33','80101500']:
    require(value in compact,name+': campo ausente '+value)
   require('SERV-QA-42' in words_compact,name+': identificación ausente')
   if name.endswith('extensa'):require('CONCEPTO-IVITEC-60' in text and len(pages)>2,name+': conceptos truncados')
  subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','1400','-png',str(path),str(out/name)],check=True,capture_output=True)
  if len(pages)>1:subprocess.run(['pdftoppm','-f',str(len(pages)),'-l',str(len(pages)),'-singlefile','-scale-to','1400','-png',str(path),str(out/(name+'-final'))],check=True,capture_output=True)
  results.append({'caso':name,'paginas':len(pages),'sha256':hashlib.sha256(path.read_bytes()).hexdigest()})
 require('PASS_SELECTORES_INDEPENDIENTES' in proc.stdout,'Selectores no ejecutados');results.append({'caso':'selectores_independientes'})
 source=(ROOT/'orm/_pdf.php').read_text()
 require('\\_PDF\\ivitec\\_documento' in source,'Dispatch no referencia renderer IVITEC')
 require(source.count("'ivitec'")>=2,'Dispatch IVITEC incompleto');results.append({'caso':'dispatch_estatico'})
 require('PASS_TIPO_INVALIDO' in proc.stdout,'Tipo inválido no rechazado');results.append({'caso':'tipo_invalido'})
 delivery=subprocess.run(['php','-d','allow_url_fopen=0','-d','allow_url_include=0','-d','disable_functions=fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,mysqli_connect,mysqli_real_connect',str(HERE/'entrega.php')],capture_output=True,text=True,check=True)
 require(not delivery.stderr.strip(),'Errores de entrega: '+delivery.stderr[-2000:])
 delivery_report=json.loads(delivery.stdout);require(delivery_report['estado']=='PASS_ENTREGA_IVITEC','Entrega incompleta');results.extend(delivery_report['casos'])
 require([r['caso'] for r in results]==registry['casos'],'Registro y ejecución distintos')
 report={'estado':'PASS_PDF_IVITEC','casos':results,'bd':0,'pac':0,'smtp':0,'limites':'Requiere inspección visual de PNG. No valida firma ni timbrado fiscal.'}
 (out/'resultado.json').write_text(json.dumps(report,ensure_ascii=False,indent=2));print(json.dumps(report,ensure_ascii=False))
except Exception as error:
 report={'estado':'BLOQUEADO','casos':results,'error':str(error)}
 (out/'resultado.json').write_text(json.dumps(report,ensure_ascii=False,indent=2));print(json.dumps(report,ensure_ascii=False));raise
