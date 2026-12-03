<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_datos_pdf_complemento;
if(readlink('/proc/self/ns/net')===getenv('QA_HOST_NET_NS')||!is_file('/qa-instance-id'))throw new RuntimeException('Motor aislado requerido.');
$root='/var/www/html/facturacion';require $root.'/config/generales.php';require $root.'/config/database.php';
$loader=require $root.'/vendor/autoload.php';$loader->addPsr4('gamboamartin\\facturacion\\models\\',$root.'/orm',true);
require $root.'/pruebas/complemento_orm_real/fixture.php';
$p=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec("SET SESSION sql_mode=''");$n=0;ob_start();$error=null;
function exigir(bool $v,string $m):void{global$n;$n++;if(!$v)throw new RuntimeException($m);}
try {
 $insert=fixture_cp_orm($p);
 $insert('fc_complemento_pago',['codigo'=>'QA-CP','codigo_bis'=>'QA-CP','serie'=>'CP','folio'=>'CP-000042','folio_fiscal'=>'','etapa'=>'ALTA','cat_sat_moneda_id'=>2,'total'=>'0.00']);
 $insert('fc_partida_cp',['codigo'=>'QA-CONCEPTO','descripcion'=>'Concepto dinámico SQL','cantidad'=>'2','valor_unitario'=>'0','sub_total_base'=>'0','descuento'=>'0']);
 $insert('cat_sat_moneda',['id'=>3,'codigo'=>'USD','codigo_bis'=>'USD','alias'=>'USD','descripcion_select'=>'USD']);
 $insert('com_tipo_cambio',['id'=>3,'codigo'=>'QA-TC-USD','codigo_bis'=>'QA-TC-USD','alias'=>'QA-TC-USD','descripcion_select'=>'QA-TC-USD','cat_sat_moneda_id'=>3,'monto'=>'17.123456']);
 $insert('fc_pago',['codigo'=>'QA-PAGO']);
 $insert('fc_pago_pago',['codigo'=>'QA-MXN','monto'=>'730.01','cat_sat_moneda_id'=>1,'com_tipo_cambio_id'=>1]);
 $insert('fc_pago_pago',['id'=>2,'codigo'=>'QA-USD','codigo_bis'=>'QA-USD','monto'=>'100.12','cat_sat_moneda_id'=>3,'com_tipo_cambio_id'=>3]);
 $antes=$p->query('SELECT COUNT(*) FROM fc_pago_pago')->fetchColumn();
 $d=(new _datos_pdf_complemento())->cargar($p,1,$root);
 exigir($d['tipo_comprobante']==='P'&&$d['moneda_comprobante']==='XXX','Tipo/moneda reales');
 exigir((string)$d['total_comprobante']==='0','Total CFDI separado de pagos');
 exigir(count($d['conceptos'])===1&&$d['conceptos'][0]['descripcion']==='Concepto dinámico SQL','Conceptos y joins reales');
 exigir($d['conceptos'][0]['clave']==='84111506'&&$d['conceptos'][0]['unidad']==='ACT'&&$d['conceptos'][0]['objeto_impuesto']==='01','Catálogos reales');
 exigir($d['totales']['MontoTotalPagos']==='2444.41','SUM decimal MXN/USD redondeado por BD');
 exigir(count($d['pagos'])===2&&$d['pagos'][1]['moneda']==='USD','Ambos pagos conservados');
 exigir($p->query('SELECT COUNT(*) FROM fc_pago_pago')->fetchColumn()===$antes,'Lectura sin altas');
 $p->exec("UPDATE fc_pago_pago SET monto=CASE WHEN id=1 THEN 0 ELSE 0.01 END");
 $p->exec("UPDATE com_tipo_cambio SET monto=0.5 WHERE id=3");
 $mitad=(new _datos_pdf_complemento())->cargar($p,1,$root);
 exigir($mitad['totales']['MontoTotalPagos']==='0.01','Medio centavo decimal esperado0.01, obtenido'.($mitad['totales']['MontoTotalPagos']??'ausente'));
} catch(Throwable $e){$error=$e->getMessage();}
ob_end_clean();echo json_encode(['estado'=>$error===null?'PASS_PDF_COMPLEMENTO_SQL_CASOS':'BLOQUEADO','casos'=>['conceptos_y_suma_decimal_mxn_multimoneda_reales'],'casos_ejecutados'=>1,'aserciones'=>$n,'error'=>$error],JSON_THROW_ON_ERROR),"\n";
exit($error===null?0:1);
