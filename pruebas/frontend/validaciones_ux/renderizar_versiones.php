<?php
declare(strict_types=1);
/** Versiones sintéticas: renderiza la vista real sin controlador, BD o configuración privada. */
$root=$argv[1];
final class VersionesValidacionFixture {
    public array $prefactura_config;
    public array $revision_factura_config;
    public function url_prefactura(string $accion, ?int $id=null, array $extra=[]): string {
        return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$accion]+($id?['registro_id'=>$id]:[])+$extra);
    }
    public function url_factura_vinculada(int $id): string { return ''; }
}
$stage=['codigo'=>'REV','nombre'=>'Revisión de prueba','dependencias'=>[],'responsables'=>[11],'regla'=>'uno','obligatoria'=>true,'evidencia'=>['minimo'=>0,'instrucciones'=>'']];
$config=['nombre'=>'Proceso de laboratorio','empresa_id'=>null,'importe_min'=>null,'importe_max'=>null,'modo'=>'informativa','permitir_autovalidacion'=>false,'etapas'=>[$stage]];
$process=static fn(int $version,bool $active): array=>['id'=>$version,'codigo'=>'REVISION','version'=>$version,'revision'=>1,'activo'=>$active,'prioridad'=>100,'config'=>$config];
$historica=$process(1,false);$historica['id']=3;$historica['codigo']='OTRO';
$ultima=$process(2,true);$ultima['id']=4;$ultima['codigo']='OTRO';
$controlador=new VersionesValidacionFixture();
$controlador->prefactura_config=['revision_factura_politica'=>['habilitado'=>true,'politica_origen'=>'conservar','revisar_cambios'=>false,'revision'=>7],'csrf'=>str_repeat('a',64),'permisos'=>['procesos_validacion'=>true],
 'validacion_admin'=>['procesos'=>[$process(2,false),$process(1,true),$ultima,$historica],'usuarios'=>[['id'=>11,'nombre'=>'Revisor de laboratorio','grupo_id'=>1,'grupo'=>'Perfil de prueba','puede_revisar'=>true]],'empresas'=>[],
 'politica'=>['exigir_prefactura'=>false,'permitir_excepciones'=>false,'revision'=>1]]];
$vista = '/views/fc_prefactura/procesos_validacion.php';
$modo = $argv[2] ?? 'versions';
if ($modo === 'capture' || $modo === 'proposal') {
    $antes = ['cantidad'=>'1.000000', 'valor_unitario'=>'100.000000', 'descuento'=>'0.000000', 'total'=>'116.000000'];
    $despues = array_replace($antes, ['cantidad'=>'2.000000', 'total'=>'232.000000']);
    $delta = array_replace($antes, ['valor_unitario'=>'0.000000']);
    $totales = ['sub_total'=>'100.000000', 'descuento'=>'0.000000', 'traslados'=>'16.000000', 'retenciones'=>'0.000000', 'total'=>'116.000000'];
    $partida = ['id'=>57, 'descripcion'=>'Ajuste de laboratorio'];
    $comparacion = [
        'motivo'=>'Evidencia ficticia de la cantidad ajustada',
        'partidas'=>[$partida + ['anterior'=>$antes, 'propuesto'=>$despues, 'diferencia'=>$delta]],
        'totales'=>['anterior'=>$totales, 'propuesto'=>array_replace($totales, ['sub_total'=>'200.000000', 'traslados'=>'32.000000', 'total'=>'232.000000']), 'diferencia'=>$totales]
    ];
    if ($modo === 'capture') {
        $controlador->revision_factura_config = [
            'habilitado'=>true, 'politica_origen'=>'propuesta', 'estado'=>'aprobada', 'factura_id'=>49,
            'revision_prefactura'=>7, 'csrf'=>str_repeat('a',64), 'huella_cobro'=>str_repeat('b',64),
            'puede_proponer'=>true, 'puede_ver_evidencias'=>false,
            'enlaces'=>['solicitar'=>'index.php?accion=enviar_validacion'],
            'partidas_propuesta'=>[$partida + $antes, ['id'=>58, 'descripcion'=>'Partida sin cambios'] + $antes]
        ];
        $vista = '/templates/fc_factura/revision_documental.php';
    } else {
        $controlador->prefactura_config = ['validacion_detalle'=>[
            'solicitud'=>['id'=>25, 'revision'=>1, 'estado'=>'en_revision', 'tipo_documento'=>'factura'],
            'documento'=>['partidas'=>[$partida + $despues], 'totales'=>['total'=>'232.00'], 'snapshot'=>['moneda'=>['codigo'=>'MXN']]],
            'propuesta'=>$comparacion
        ]];
        $vista = '/views/fc_prefactura/consulta_validacion.php';
    }
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:Arial,sans-serif}</style></head><body><?php require $root.$vista; ?></body></html>
