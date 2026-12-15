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
$modo = $argv[2] ?? 'versions';
foreach (['asignacion', 'reasignacion', 'devolucion'] as $evento) {
    if ($modo === 'avisos_'.$evento) {
        $config['avisos'] = [$evento=>true];
    }
}
$process=static fn(int $version,bool $active): array=>['id'=>$version,'codigo'=>'REVISION','version'=>$version,'revision'=>1,'activo'=>$active,'prioridad'=>100,'config'=>$config];
$historica=$process(1,false);$historica['id']=3;$historica['codigo']='OTRO';
$ultima=$process(2,true);$ultima['id']=4;$ultima['codigo']='OTRO';
$controlador=new VersionesValidacionFixture();
$controlador->prefactura_config=['revision_factura_politica'=>['habilitado'=>true,'politica_origen'=>'conservar','revisar_cambios'=>false,'revision'=>7],'csrf'=>str_repeat('a',64),'permisos'=>['procesos_validacion'=>true],
 'validacion_admin'=>['procesos'=>[$process(2,false),$process(1,true),$ultima,$historica],'usuarios'=>[['id'=>11,'nombre'=>'Revisor de laboratorio','grupo_id'=>1,'grupo'=>'Perfil de prueba','puede_revisar'=>true]],'empresas'=>[],
 'politica'=>['exigir_prefactura'=>false,'permitir_excepciones'=>false,'revision'=>1]]];
if (isset($config['avisos'])) {
    $controlador->prefactura_config['proceso_captura'] = $process(3,true);
}
$vista = '/views/fc_prefactura/procesos_validacion.php';
if (in_array($modo, ['avisos_prefactura','avisos_factura','avisos_envio_factura'], true)) {
    $aviso = ['id'=>1,'evento'=>'asignacion','solicitud_id'=>43,'prefactura_id'=>23,'factura_id'=>49,
        'folio'=>'FAC-LAB-<043>','fecha'=>'2026-12-15 10:00:00',
        'enlace'=>'index.php?seccion=fc_prefactura&accion=consulta_validacion&registro_id=43'];
    $reasignacion = array_replace($aviso, ['id'=>2, 'evento'=>'reasignacion']);
    $devolucion = array_replace($aviso, ['id'=>3,'evento'=>'devolucion','solicitud_id'=>44,'prefactura_id'=>24,
        'factura_id'=>50,'folio'=>'FAC-LAB-044','enlace'=>'index.php?seccion=fc_prefactura&accion=enviar_validacion&registro_id=24&factura_id=50']);
    $controlador->prefactura_config['avisos'] = [$devolucion,$reasignacion,$aviso];
    $controlador->revision_factura_config = ['habilitado'=>true,'estado'=>'devuelta','avisos'=>[$devolucion]];
    if ($modo === 'avisos_factura') {
        $vista = '/templates/fc_factura/revision_documental.php';
    } elseif ($modo === 'avisos_envio_factura') {
        $controlador->prefactura_config['solicitud_factura'] = true;
        $vista = '/views/fc_prefactura/enviar_validacion.php';
    }
}
if ($modo === 'versions_reenvio') {
    $controlador->prefactura_config['revision_factura_politica']['politica_origen'] = 'propuesta';
    $controlador->prefactura_config['revision_factura_politica']['permitir_reenvio_original'] = true;
}
if ($modo === 'asignacion_admin') {
    $controlador->prefactura_config['permisos']['consulta_validacion']=true;
    $controlador->prefactura_config['validacion_admin']['pendientes_asignacion']=[
        ['id'=>43,'folio'=>'FAC-TEST-043','etapas'=>['Validación <fiscal>']]
    ];
}
if (in_array($modo,['sin_revisor','sin_revisor_consulta','sin_candidatos'],true)) {
    $controlador->prefactura_config['permisos']=['procesos_validacion'=>$modo!=='sin_revisor_consulta','consulta_validacion'=>true];
    $etapaSinRevisor=$stage;
    $etapaSinRevisor['estado']='pendiente';
    $etapaSinRevisor['regla']='todos';
    $etapaSinRevisor['sin_revisor']=true;
    $etapaSinRevisor['reasignacion']=['candidatos'=>$modo==='sin_candidatos' ? [] : [['id'=>22,'nombre'=>'Suplente A'],['id'=>23,'nombre'=>'Suplente B']], 'cantidad_requerida'=>2];
    $controlador->prefactura_config['validacion_detalle']=[
        'solicitud'=>['id'=>43,'revision'=>2,'estado'=>'en_revision','tipo_documento'=>'factura'],
        'documento'=>['codigo'=>'FAC-TEST-043','totales'=>['total'=>'100.00']],
        'propuesta'=>['reenvio_de'=>41,'motivo'=>'Revisión de valores ratificados.','partidas'=>[]],
        'sin_revisor'=>true,
        'etapas'=>[$etapaSinRevisor],
        'permisos'=>['resolver'=>false],
        'historial'=>[['tipo'=>'propuesta_sin_revisor','datos'=>['etapas'=>['REV']]],
            ['tipo'=>'responsables_reasignados','datos'=>['etapa'=>'REV','anteriores'=>[10,11],'actuales'=>[22,23],'motivo'=>'Suplentes habilitados para la etapa.']]]
    ];
    $vista='/views/fc_prefactura/consulta_validacion.php';
}
if ($modo === 'factura_sin_revisor') {
    $controlador->revision_factura_config=[
        'habilitado'=>true,'estado'=>'en_revision','sin_revisor'=>true,'puede_configurar'=>true,
        'mensaje'=>'La propuesta está pendiente de asignación y el timbrado sigue bloqueado.',
        'enlaces'=>['revisar'=>'index.php?accion=consulta_validacion&registro_id=43']
    ];
    $vista='/templates/fc_factura/revision_documental.php';
}
if (in_array($modo, ['factura_con_uuid', 'factura_con_uuid_sin_permiso', 'factura_con_uuid_cancelada'], true)) {
    $rutaRevision = 'index.php?seccion=fc_prefactura&accion=consulta_validacion&registro_id=43';
    $correccionDisponible = $modo === 'factura_con_uuid';
    $cancelada = $modo === 'factura_con_uuid_cancelada';
    $controlador->revision_factura_config = [
        'habilitado'=>true, 'pos_timbrado'=>true, 'cancelada'=>$cancelada, 'factura_id'=>49, 'estado'=>'devuelta',
        'politica_origen'=>'propuesta', 'solicitud_devuelta_id'=>43,
        'mensaje'=>$cancelada ? 'Esta factura ya está cancelada.' : 'Esta factura ya tiene UUID.',
        'orientacion'=>[
            'mensaje'=>'Gestiona los cambios mediante el flujo de corrección posterior al timbrado.',
            'detalle'=>$cancelada ? 'Consulta su expediente y el comprobante sustituto, si corresponde.'
                : ($correccionDisponible ? 'Abre la pantalla de cancelación para continuar.'
                : 'Solicita a una persona autorizada que revise el comprobante y gestione la corrección.')
        ],
        'puede_solicitar'=>true, 'puede_proponer'=>true, 'puede_reenviar_original'=>true,
        'puede_adenda'=>true, 'puede_ver_evidencias'=>true,
        'partidas_propuesta'=>[['id'=>57,'descripcion'=>'Partida de laboratorio']],
        'enlaces'=>[
            'solicitar'=>'index.php?seccion=fc_prefactura&accion=enviar_validacion&registro_id=23',
            'revisar'=>$rutaRevision, 'expediente'=>$rutaRevision,
            'correccion'=>($correccionDisponible || $cancelada)
                ? 'index.php?seccion=fc_factura&accion=cancela&registro_id=49' : ''
        ]
    ];
    $vista = '/templates/fc_factura/revision_documental.php';
}
if (in_array($modo, ['capture', 'proposal', 'capture_returned', 'capture_returned_disabled', 'reenvio_pending', 'reenvio_approved'], true)) {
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
    if (str_starts_with($modo, 'capture')) {
        $controlador->revision_factura_config = [
            'habilitado'=>true, 'politica_origen'=>'propuesta', 'estado'=>'aprobada', 'factura_id'=>49,
            'revision_prefactura'=>7, 'csrf'=>str_repeat('a',64), 'huella_cobro'=>str_repeat('b',64),
            'puede_proponer'=>true, 'puede_ver_evidencias'=>false,
            'enlaces'=>['solicitar'=>'index.php?accion=enviar_validacion'],
            'partidas_propuesta'=>[$partida + $antes, ['id'=>58, 'descripcion'=>'Partida sin cambios'] + $antes]
        ];
        if ($modo !== 'capture') {
            $controlador->revision_factura_config['estado'] = 'devuelta';
            $controlador->revision_factura_config['solicitud_devuelta_id'] = 25;
            $controlador->revision_factura_config['puede_reenviar_original'] = $modo === 'capture_returned';
            $controlador->revision_factura_config['propuesta'] = $comparacion;
        }
        $vista = '/templates/fc_factura/revision_documental.php';
    } else {
        $controlador->prefactura_config = ['validacion_detalle'=>[
            'solicitud'=>['id'=>25, 'revision'=>1, 'estado'=>'en_revision', 'tipo_documento'=>'factura'],
            'documento'=>['partidas'=>[$partida + $despues], 'totales'=>['total'=>'232.00'], 'snapshot'=>['moneda'=>['codigo'=>'MXN']]],
            'propuesta'=>$comparacion
        ]];
        if (str_starts_with($modo, 'reenvio_')) {
            $aprobado = $modo === 'reenvio_approved';
            $etapaReenvio = array_replace($stage,[
                'estado'=>$aprobado ? 'aprobada' : 'pendiente',
                'puede_resolver'=>!$aprobado,
                'puede_aprobar'=>$aprobado,
                'evidencia'=>['minimo'=>1,'faltantes'=>$aprobado ? 0 : 1,'actuales'=>$aprobado ? 1 : 0]
            ]);
            $controlador->prefactura_config['csrf'] = str_repeat('a',64);
            $controlador->prefactura_config['permisos'] = ['validar_prefactura'=>true];
            $controlador->prefactura_config['validacion_detalle'] = [
                'solicitud'=>['id'=>26, 'revision'=>1, 'estado'=>$aprobado ? 'aprobada' : 'en_revision', 'tipo_documento'=>'factura'],
                'documento'=>['partidas'=>[$partida + $antes], 'totales'=>['total'=>'116.00'], 'snapshot'=>['moneda'=>['codigo'=>'MXN']]],
                'propuesta'=>['reenvio_de'=>25, 'motivo'=>'Conservar los importes tras comprobar el expediente', 'partidas'=>[]],
                'etapas'=>[$etapaReenvio],
                'permisos'=>['resolver'=>!$aprobado],
                'historial'=>[['tipo'=>$aprobado ? 'factura_reenvio_original_aprobado' : 'factura_reenvio_original_enviado','datos'=>[]]]
            ];
        }
        $vista = '/views/fc_prefactura/consulta_validacion.php';
    }
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:Arial,sans-serif}</style></head><body><?php require $root.$vista; ?></body></html>
