<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
final class PrefacturaEstadoVistaTest extends TestCase
{
    private function render(string $vista,string $estado,?string $validacion):string
    {
        $controlador=new class {
            public array $prefactura_config;
            public function url_prefactura(string $a,?int $id=null,array $extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$a,'registro_id'=>$id]+$extra);}
        };
        $registro=['id'=>1,'codigo'=>'QA-1','estado'=>$estado,'revision'=>1];
        $controlador->prefactura_config=['permisos'=>['enviar_validacion'=>true,'consulta_validacion'=>true],'registro'=>$registro,
            'resultado'=>['registros'=>[$registro+['validacion_estado'=>$validacion]]],
            'validacion_resumen'=>['habilitado'=>true,'solicitud'=>$validacion===null?null:['solicitud'=>['id'=>1,'estado'=>$validacion]]]];
        ob_start();try{require RAIZ_REPOSITORIO_PRUEBAS.'/views/fc_prefactura/'.($vista==='lista'?'lista.php':'_inicio.php');if($vista!=='lista')require RAIZ_REPOSITORIO_PRUEBAS.'/views/fc_prefactura/_validacion_resumen.php';return ob_get_contents();}finally{ob_end_clean();}
    }
    public function testListaMuestraUltimoResultadoSinConfundirElCicloComercial():void
    {
        foreach(['en_revision'=>'En revisión','aprobada'=>'Aprobada','devuelta'=>'Devuelta para corrección','exceptuada'=>'Autorizada por excepción','invalidada'=>'Requiere nueva revisión',null=>'Por revisar']as$estado=>$label){$html=$this->render('lista','borrador',$estado?:null);self::assertStringContainsString('>'.$label.'</span>',$html);}
        self::assertStringContainsString('>Factura vinculada</span>',$this->render('lista','facturada','aprobada'));
        self::assertStringContainsString('>Anulada</span>',$this->render('lista','anulada','aprobada'));
    }
    public function testNoOfreceReenviarBorradorAutorizadoOPendiente():void
    {
        foreach(['en_revision','aprobada','exceptuada']as$estado)self::assertStringNotContainsString('<form method="post"',$this->render('resumen','borrador',$estado));
        foreach(['devuelta','invalidada',null]as$estado)self::assertStringContainsString('<form method="post"',$this->render('resumen','borrador',$estado));
        self::assertStringContainsString('<form method="post"',$this->render('resumen','facturada','aprobada'));
    }
}
