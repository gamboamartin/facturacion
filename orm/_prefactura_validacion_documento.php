<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use PDO;
use RuntimeException;

/** Captura cerrada de lo revisado. No incluye certificados, contraseñas ni respuestas PAC. */
final class _prefactura_validacion_documento
{
    private array $cache = [];
    public function __construct(private readonly PDO $link) {}
    private function sql(string $sql,array $v=[]): \PDOStatement
    {
        $q=$this->link->prepare($sql);if(!$q||!$q->execute($v))throw new RuntimeException('No se pudo capturar el documento para validación.');return $q;
    }
    private function fila(string $tabla,int $id,bool $lock): array
    {
        $key=$tabla.':'.$id;if(isset($this->cache[$key]))return $this->cache[$key];
        $motor=$this->sql('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tabla])->fetchColumn();
        if(strcasecmp((string)$motor,'InnoDB')!==0)throw new RuntimeException('La validación requiere catálogos y documentos InnoDB.');
        $r=$this->sql('SELECT * FROM '.$tabla.' WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new RuntimeException('Una referencia del documento ya no existe.',409);return $this->cache[$key]=$r;
    }
    public function prefactura(int $id,bool $lock=true): array
    {
        $r=$this->fila('fc_prefactura',$id,$lock);$captura=json_decode($r['captura'],true,64,JSON_THROW_ON_ERROR);
        if(!is_array($captura)||!hash_equals($r['huella'],_prefactura::huella($captura)))throw new RuntimeException('La captura histórica no es consistente.',409);
        $this->motor('fc_prefactura_factura');
        $v=$this->sql('SELECT * FROM fc_prefactura_factura WHERE prefactura_id=?'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);
        return ['registro'=>$r,'captura'=>$captura,'vinculo'=>$v?:null];
    }
    public function identidad(array $cabecera,bool $lock=true): array
    {
        $c=$this->fila('fc_csd',(int)$cabecera['fc_csd_id'],$lock);$s=$this->fila('org_sucursal',(int)$c['org_sucursal_id'],$lock);$e=$this->fila('org_empresa',(int)$s['org_empresa_id'],$lock);
        $cs=$this->fila('com_sucursal',(int)$cabecera['com_sucursal_id'],$lock);$cl=$this->fila('com_cliente',(int)$cs['com_cliente_id'],$lock);
        foreach([$c,$s,$e,$cs,$cl]as$r)if(($r['status']??'')!=='activo')throw new RuntimeException('El emisor, receptor o certificado está inactivo.',409);
        $out=[];
        foreach(['emisor'=>[$e,(int)$cabecera['dp_calle_pertenece_id']],'receptor'=>[$cl,(int)$cs['dp_calle_pertenece_id']]]as$tipo=>[$persona,$dir]){
            $reg=$this->fila('cat_sat_regimen_fiscal',(int)$persona['cat_sat_regimen_fiscal_id'],$lock);$d=$this->fila('dp_calle_pertenece',$dir,$lock);$col=$this->fila('dp_colonia_postal',(int)$d['dp_colonia_postal_id'],$lock);$cp=$this->fila('dp_cp',(int)$col['dp_cp_id'],$lock);
            $out[$tipo]=['id'=>(int)$persona['id'],'rfc'=>(string)$persona['rfc'],'nombre'=>(string)$persona['razon_social'],
                'regimen_id'=>(int)$reg['id'],'regimen_fiscal'=>$reg['codigo'].' '.$reg['descripcion'],'cp'=>(string)$cp['descripcion'],
                'domicilio'=>(string)($d['descripcion_select']??$d['descripcion']??'')];
        }
        return $out;
    }
    public function factura(int $id,bool $lock=true): array
    {
        $this->cache=[];
        $f=$this->fila('fc_factura',$id,$lock);$h=array_intersect_key($f,array_flip([..._prefactura::CABECERA_IDS,'fecha','exportacion','observaciones','global_periodicidad','global_meses','global_anio','com_tipo_producto_id','folio','serie','status','etapa']));
        $identidad=$this->identidad($h,$lock);$partidas=$this->sql('SELECT * FROM fc_partida WHERE fc_factura_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$id])->fetchAll(PDO::FETCH_ASSOC);
        $catalogos=[];$fiscales=[];
        foreach(_prefactura::CABECERA_IDS as$campo)if(!in_array($campo,['fc_csd_id','com_sucursal_id','dp_calle_pertenece_id'],true)){$tabla=substr($campo,0,-3);$fiscales[$tabla.':'.$h[$campo]]=self::limpiar($this->fila($tabla,(int)$h[$campo],$lock));}
        foreach($partidas as&$p){
            foreach(['traslados'=>'fc_traslado','retenciones'=>'fc_retenido','prediales'=>'fc_cuenta_predial']as$key=>$tabla){
                $this->motor($tabla);$p[$key]=$this->sql('SELECT * FROM '.$tabla.' WHERE fc_partida_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$p['id']])->fetchAll(PDO::FETCH_ASSOC);
                foreach($p[$key]as$tax)foreach(['cat_sat_tipo_factor_id','cat_sat_factor_id','cat_sat_tipo_impuesto_id']as$campo)if(isset($tax[$campo])){$tabla=substr($campo,0,-3);$fiscales[$tabla.':'.$tax[$campo]]=self::limpiar($this->fila($tabla,(int)$tax[$campo],$lock));}
                $p[$key]=array_map(self::limpiar(...),$p[$key]);
            }
            $producto=$this->fila('com_producto',(int)$p['com_producto_id'],$lock);$u=$this->fila('cat_sat_unidad',(int)$producto['cat_sat_unidad_id'],$lock);
            if(!empty($producto['cat_sat_producto_id']))$fiscales['cat_sat_producto:'.$producto['cat_sat_producto_id']]=self::limpiar($this->fila('cat_sat_producto',(int)$producto['cat_sat_producto_id'],$lock));
            $fiscales['cat_sat_obj_imp:'.$p['cat_sat_obj_imp_id']]=self::limpiar($this->fila('cat_sat_obj_imp',(int)$p['cat_sat_obj_imp_id'],$lock));
            $catalogos[(string)$producto['id']]=['codigo'=>$producto['codigo'],'descripcion'=>$producto['descripcion'],'codigo_sat'=>$producto['codigo_sat']??'',
                'cat_sat_producto_id'=>$producto['cat_sat_producto_id']??null,'unidad_codigo'=>$u['codigo'],'unidad_descripcion'=>$u['descripcion']];
            $p=self::limpiar($p);
        }unset($p);
        $this->motor('fc_partida');$this->motor('fc_email');$this->motor('com_email_cte');$this->motor('fc_relacion');$this->motor('fc_factura_relacionada');
        $emails=$this->sql('SELECT e.id,c.descripcion FROM fc_email e INNER JOIN com_email_cte c ON c.id=e.com_email_cte_id WHERE e.fc_factura_id=? ORDER BY e.id'.($lock?' FOR UPDATE':''),[$id])->fetchAll(PDO::FETCH_ASSOC);
        $rel=$this->sql('SELECT r.id,r.cat_sat_tipo_relacion_id,fr.fc_factura_id FROM fc_relacion r LEFT JOIN fc_factura_relacionada fr ON fr.fc_relacion_id=r.id WHERE r.fc_factura_id=? ORDER BY r.id,fr.id'.($lock?' FOR UPDATE':''),[$id])->fetchAll(PDO::FETCH_ASSOC);
        $externos=[];
        // También una relación sin documentos internos puede contener UUID externos usados por el XML.
        $this->motor('fc_uuid_fc');$this->motor('fc_uuid');
        foreach($rel as&$relacion){$tipo=$this->fila('cat_sat_tipo_relacion',(int)$relacion['cat_sat_tipo_relacion_id'],$lock);$relacion['tipo_codigo']=$tipo['codigo'];
            if($relacion['fc_factura_id']!==null){$interna=$this->fila('fc_factura',(int)$relacion['fc_factura_id'],$lock);$relacion['folio_fiscal']=$interna['folio_fiscal'];}
            $enlaces=$this->sql('SELECT * FROM fc_uuid_fc WHERE fc_relacion_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$relacion['id']])->fetchAll(PDO::FETCH_ASSOC);
            foreach($enlaces as$enlace)$externos[(string)$enlace['id']]=['enlace'=>self::limpiar($enlace),'documento'=>self::limpiar($this->fila('fc_uuid',(int)$enlace['fc_uuid_id'],$lock))];
        }unset($relacion);

        $doc=['id'=>$id,'codigo'=>(string)$f['folio'],'estado'=>(string)$f['etapa'],'cabecera'=>$h,'snapshot'=>['emisor'=>$identidad['emisor'],'receptor'=>$identidad['receptor']],
            'totales'=>['subtotal'=>(string)$f['sub_total_base'],'descuento'=>(string)$f['total_descuento'],'traslados'=>(string)$f['total_traslados'],'retenciones'=>(string)$f['total_retenciones'],'total'=>(string)$f['total']],
            'partidas'=>$partidas,'correos'=>array_column($emails,'descripcion'),'relaciones'=>$rel,'relaciones_externas'=>array_values($externos),'catalogos_productos'=>$catalogos,'catalogos_fiscales'=>$fiscales,'identidad_validada'=>$identidad];
        return ['documento'=>$doc,'huella'=>_prefactura::huella($doc),'identidad'=>$identidad];
    }
    private function motor(string $t):void
    {
        $r=$this->sql('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])->fetchColumn();
        if(strcasecmp((string)$r,'InnoDB')!==0)throw new RuntimeException('El documento debe usar tablas transaccionales.');
    }
    private static function limpiar(array $r):array
    {
        foreach(['usuario_alta_id','usuario_update_id','fecha_alta','fecha_update']as$k)unset($r[$k]);return $r;
    }
}
