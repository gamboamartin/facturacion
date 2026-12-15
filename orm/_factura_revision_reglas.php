<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use InvalidArgumentException;

/** Sólo datos que determinan el cobro. No firma correo, folio, estado ni auditoría técnica. */
final class _factura_revision_reglas
{
    public const POLITICAS = ['conservar','coincidir','adenda','propuesta'];
    public static function politica(mixed $valor): string
    {
        if(!is_string($valor)||!in_array($valor,self::POLITICAS,true))throw new InvalidArgumentException('Selecciona cómo tratar la prefactura de origen.',422);
        return $valor;
    }
    private static function numero(mixed $valor): string
    {return _prefactura::decimal(_prefactura::micro((string)$valor));}
    private static function seleccionar(array $r,array $campos): array
    {
        $out=[];foreach($campos as$c)$out[$c]=$r[$c]??null;return $out;
    }
    private static function impuestos(array $filas):array
    {
        $out=[];foreach($filas as$r){$fila=[];foreach(['cat_sat_tipo_factor_id','cat_sat_factor_id','cat_sat_tipo_impuesto_id']as$c)$fila[$c]=(int)($r[$c]??0);
            $fila['total']=self::numero($r['total']??'0');$out[]=json_encode($fila,JSON_THROW_ON_ERROR);}
        sort($out);return $out;
    }
    public static function comparable(array $doc,bool $prefactura=false):array
    {
        $h=$doc['cabecera']??[];$cabecera=[];
        foreach(_prefactura::CABECERA_IDS as$c)if($c!=='fc_csd_id')$cabecera[$c]=(int)($h[$c]??0);
        foreach(['exportacion','global_periodicidad','global_meses','global_anio','com_tipo_producto_id']as$c)$cabecera[$c]=trim((string)($h[$c]??''));
        $cabecera['com_tipo_producto_id']=(int)($h['com_tipo_producto_id']??0)>0?(string)(int)$h['com_tipo_producto_id']:'';
        $identidad=[];foreach(['emisor','receptor']as$t){$p=$doc['identidad_validada'][$t]??$doc['snapshot'][$t]??[];
            // La captura de prefactura guarda el domicilio/regimen con las mismas claves legibles.
            $identidad[$t]=self::seleccionar($p,['id','rfc','nombre','regimen_fiscal','domicilio']);$identidad[$t]['id']=(int)($identidad[$t]['id']??0);
        }
        $partidas=[];foreach($doc['partidas']??[]as$p){
            $r=['com_producto_id'=>(int)($p['com_producto_id']??0),'cat_sat_obj_imp_id'=>(int)($p['cat_sat_obj_imp_id']??0),'descripcion'=>(string)($p['descripcion']??'')];
            foreach(['cantidad','valor_unitario','descuento']as$c)$r[$c]=self::numero($p[$c]??'0');
            foreach(['traslados','retenciones']as$c)$r[$c]=self::impuestos($p[$c]??[]);
            $predial=$prefactura?((string)($p['cuenta_predial']??'')===''?[]:[(string)$p['cuenta_predial']]):array_map(static fn($v)=>(string)($v['descripcion']??''),$p['prediales']??[]);
            sort($predial);$r['prediales']=$predial;$partidas[]=$r;
        }
        $totales=[];foreach(['subtotal','descuento','traslados','retenciones','total']as$c)$totales[$c]=self::numero($doc['totales'][$c]??'0');
        $relaciones=[];foreach($doc['relaciones']??[]as$r)$relaciones[]=(int)$r['cat_sat_tipo_relacion_id'].':'.(int)($r['fc_factura_id']??0);sort($relaciones);
        return compact('cabecera','identidad','partidas','totales','relaciones');
    }
    public static function captura_cobro(array $documento):array
    {
        $out=self::comparable($documento);
        $out['fecha']=(string)($documento['cabecera']['fecha']??'');
        $out['importes_partidas']=[];
        foreach($documento['partidas']??[]as$p){
            $derivados=[];foreach(['sub_total_base','sub_total','total_descuento','total_traslados','total_retenciones','total','importe','base']as$c)$derivados[$c]=self::numero($p[$c]??'0');
            foreach(['traslados','retenciones']as$tipo){$impuestos=[];foreach($p[$tipo]??[]as$i){$valores=[];foreach(['base','importe','factor','tasa_o_cuota','total']as$c)$valores[$c]=self::numero($i[$c]??'0');$impuestos[]=json_encode($valores,JSON_THROW_ON_ERROR);}sort($impuestos);$derivados[$tipo]=$impuestos;}
            $out['importes_partidas'][]=$derivados;
        }

        // La tasa de cambio efectiva y los catálogos fiscales usados pueden cambiar sin cambiar sus IDs.
        $out['catalogos_fiscales']=[];foreach($documento['catalogos_fiscales']??[]as$k=>$r)$out['catalogos_fiscales'][$k]=array_intersect_key($r,array_flip(['codigo','codigo_sat','factor','monto','cat_sat_moneda_id','cat_sat_tipo_factor_id','cat_sat_tipo_impuesto_id','cat_sat_producto_id']));
        $out['catalogos_productos']=[];foreach($documento['catalogos_productos']??[]as$k=>$r)$out['catalogos_productos'][$k]=array_intersect_key($r,array_flip(['codigo_sat','cat_sat_producto_id','unidad_codigo','unidad_descripcion']));
        $tipos=[];foreach($documento['relaciones']??[]as$r)$tipos[(int)($r['id']??0)]=(int)$r['cat_sat_tipo_relacion_id'];
        $externos=[];foreach($documento['relaciones_externas']??[]as$r)$externos[]=json_encode(['tipo_relacion_id'=>$tipos[(int)($r['enlace']['fc_relacion_id']??0)]??0,'uuid'=>(string)($r['documento']['uuid']??'')],JSON_THROW_ON_ERROR);
        sort($externos);$out['relaciones_externas']=$externos;
        return self::ordenar($out);
    }
    private static function ordenar(array $r):array
    {
        if(!array_is_list($r))ksort($r);foreach($r as&$v)if(is_array($v))$v=self::ordenar($v);unset($v);return $r;
    }
    public static function huella(array $documento):string{return _prefactura::huella(self::captura_cobro($documento));}
    public static function diferencias(array $antes,array $ahora):array
    {
        $a=self::captura_cobro($antes);$b=self::captura_cobro($ahora);$out=[];
        foreach(['cabecera'=>'Pago y datos fiscales','identidad'=>'Emisor o cliente','partidas'=>'Conceptos e impuestos','totales'=>'Importes','importes_partidas'=>'Bases e importes calculados de conceptos','relaciones'=>'Comprobantes relacionados','fecha'=>'Fecha de emisión','catalogos_fiscales'=>'Catálogos fiscales o tipo de cambio','catalogos_productos'=>'Unidad o clave del producto','relaciones_externas'=>'UUID relacionados']as$c=>$titulo)
            if(($a[$c]??null)!==($b[$c]??null))$out[]=['campo'=>$c,'titulo'=>$titulo,'anterior'=>$c==='totales'?$a[$c]:null,'actual'=>$c==='totales'?$b[$c]:null];
        return $out;
    }
    public static function motivo(string $motivo):string
    {
        $texto=_prefactura_validacion_reglas::texto($motivo,500,true);
        if(mb_strlen($texto,'UTF-8')<20)throw new InvalidArgumentException('Explica el cambio con al menos veinte caracteres.',422);return $texto;
    }
}
