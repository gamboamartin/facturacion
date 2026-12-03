<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\fc_factura;
use gamboamartin\errores\errores;
if(readlink('/proc/self/ns/net')===getenv('QA_HOST_NET_NS')||!is_file('/qa-instance-id'))throw new RuntimeException('Motor aislado requerido.');
$root='/var/www/html/facturacion';require $root.'/config/generales.php';require $root.'/config/database.php';
$loader=require $root.'/vendor/autoload.php';foreach(json_decode(file_get_contents($root.'/composer.json'),true)['autoload']['psr-4']as$prefix=>$path)$loader->addPsr4($prefix,$root.'/'.$path,true);
require $root.'/pruebas/complemento_orm_real/fixture.php';
final class MetricasPDO extends PDO {
 public int $filas=0,$consultas=0;
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {$this->consultas++;return$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
}
final class MetricasStatement extends PDOStatement {
 protected function __construct(private MetricasPDO $db){}
 public function execute(?array $params=null):bool {$this->db->consultas++;return parent::execute($params);}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {$r=parent::fetchAll($mode,...$args);$this->db->filas+=count($r);return$r;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed {$r=parent::fetch($mode,$orientation,$offset);if($r!==false)$this->db->filas++;return$r;}
 public function fetchObject(?string $class='stdClass',array $constructorArgs=[]):object|false {$r=parent::fetchObject($class,$constructorArgs);if($r!==false)$this->db->filas++;return$r;}
 public function fetchColumn(int $column=0):mixed {$r=parent::fetchColumn($column);if($r!==false)$this->db->filas++;return$r;}
}
$p=new MetricasPDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->setAttribute(PDO::ATTR_STATEMENT_CLASS,[MetricasStatement::class,[$p]]);$p->exec("SET SESSION sql_mode=''");
$cases=[];$metrics=[];$assertions=0;$failure=null;ob_start();
function check(bool $b,string $m):void {global$assertions;$assertions++;if(!$b)throw new RuntimeException($m);}
function run_case(string $n,callable $f):void {global$cases;errores::$error=false;$f();check(!errores::$error,'Estado ORM error');$cases[]=$n;}
function medir_indicadores(MetricasPDO $p,fc_factura $m,bool $legado):array {$p->filas=$p->consultas=0;gc_collect_cycles();memory_reset_peak_usage();$base=memory_get_usage(false);$inicio=hrtime(true);$r=$legado?(new ReflectionMethod(fc_factura::class,'indicadores_por_orm'))->invoke($m):$m->obtener_indicadores_listado();return ['resultado'=>$r,'filas'=>$p->filas,'consultas'=>$p->consultas,'milisegundos'=>(hrtime(true)-$inicio)/1e6,'memoria_pico_bytes'=>max(0,memory_get_peak_usage(false)-$base)];}
try {
 $insert=fixture_cp_orm($p);$m=new fc_factura($p);
 $p->exec("UPDATE fc_factura SET etapa='ALTA'");
 run_case('sin_timbradas_devuelve_ceros_y_no_lee_sellos',function()use($p,$m){$r=medir_indicadores($p,$m,false);check($r['resultado']===['facturas'=>0,'importe'=>0.0,'clientes'=>0,'ultima'=>''],'Vacío distinto');check($r['consultas']===1&&$r['filas']===1,'Consulta vacía excedida');});
 $p->exec("UPDATE fc_factura SET etapa='TIMBRADO',total=1.16,folio='A-000001',serie='A'");
 $factura=$p->query('SELECT * FROM fc_factura WHERE id=1')->fetch(PDO::FETCH_ASSOC);$sello=$p->query('SELECT * FROM fc_cfdi_sellado WHERE id=1')->fetch(PDO::FETCH_ASSOC);
 $ins=static function(string $table,array $row)use($p):void {$q=$p->prepare('INSERT INTO '.$table.' (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));};
 $p->beginTransaction();for($id=2;$id<=10000;$id++){$f=array_replace($factura,['id'=>$id,'codigo'=>'QA-F-'.$id,'codigo_bis'=>'QA-F-'.$id,'folio'=>'A-'.str_pad((string)$id,6,'0',STR_PAD_LEFT)]);$ins('fc_factura',$f);$t=array_replace($sello,['id'=>$id,'fc_factura_id'=>$id,'codigo'=>'QA-T-'.$id,'codigo_bis'=>'QA-T-'.$id,'descripcion'=>'QA-T-'.$id,'complemento_tfd_fecha_timbrado'=>$id>9900?'9999-99-99T99:99:99':'2026-11-30T10:00:00']);$ins('fc_cfdi_sellado',$t);}$p->commit();
 run_case('diez_mil_facturas_misma_semantica_con_menos_filas_y_memoria',function()use($p,$m,&$metrics){for($i=0;$i<3;$i++){$antes=medir_indicadores($p,$m,true);$despues=medir_indicadores($p,$m,false);$metrics[]=['antes'=>$antes,'despues'=>$despues,'aplica_seguridad'=>$m->aplica_seguridad,'filtro_seguridad'=>$m->filtro_seguridad];check($antes['resultado']===$despues['resultado'],'Agregado cambió resultado');check($despues['resultado']===['facturas'=>10000,'importe'=>11600.0,'clientes'=>1,'ultima'=>'A-009900'],'Última/fechas inválidas/totales distintos');check($despues['filas']<=201&&$antes['filas']>=20000,'No redujo filas transferidas');check($despues['memoria_pico_bytes']<$antes['memoria_pico_bytes'],'No redujo memoria');}});
 run_case('filtro_seguridad_conserva_ruta_orm',function()use($p,$m){$m->filtro_seguridad=['fc_factura.id'=>1];$r=medir_indicadores($p,$m,false);check($r['filas']>=20000,'Bypassó fallback de seguridad');$m->filtro_seguridad=[];});
} catch(Throwable$e){$failure=['clase'=>get_class($e),'mensaje'=>$e->getMessage(),'modelo'=>errores::$out??[]];}
finally{$out=ob_get_clean();}
echo json_encode(['estado'=>$failure===null&&$out===''?'PASS_INDICADORES_LISTADO_SQL_CASOS':'FAIL_INDICADORES_LISTADO_SQL_CASOS','casos'=>$cases,'casos_ejecutados'=>count($cases),'aserciones'=>$assertions,'metricas'=>$metrics,'fallo'=>$failure,'salida_interna'=>$out,'smtp_envios'=>0,'documentos_reales'=>0]);exit($failure===null&&$out===''?0:1);
