<?php
declare(strict_types=1);
/** Versiones sintéticas: renderiza la vista real sin controlador, BD o configuración privada. */
$root=$argv[1];
final class VersionesValidacionFixture {
    public array $prefactura_config;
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
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:Arial,sans-serif}</style></head><body><?php require $root.'/views/fc_prefactura/procesos_validacion.php'; ?></body></html>
