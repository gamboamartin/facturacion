<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\facturacion\models\_prefactura_pedido_excel as Pedido;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once '/var/www/html/facturacion/tools/migrations/_prefactura_pedido.php';

function pedido_qa(array $filas, callable $usar): void
{
    $archivo = tempnam('/tmp', 'pedido-');
    try {
        file_put_contents($archivo, Pedido::plantilla());
        $libro = IOFactory::createReader('Xlsx')->load($archivo);
        $libro->getActiveSheet()->fromArray($filas, null, 'A2');
        $escritor = new Xlsx($libro);
        $escritor->setPreCalculateFormulas(false);
        $escritor->save($archivo);
        $libro->disconnectWorksheets();
        $usar($archivo);
    } finally {
        unlink($archivo);
    }
}

caso_pf('pedido_acl_instalacion_revocacion_y_reversa', function () use ($p) {
    $instalador = new PrefacturaPedidoMigracion($p);
    $plan = $instalador->preparar([1], false);
    check_pf(count($plan['acciones']) === 2 && count($plan['permisos']) === 2, 'Plan de pedido');
    $diario = $instalador->preparar([1], true, static fn(array $d) => null);
    $acl = new _prefactura_acceso($p, 1);
    $acl->exigir('importar_pedido');
    $acl->exigir('plantilla_pedido');
    check_pf(!$instalador->preparar([1], true, static fn(array $d) => null)['filas_nuevas'], 'Migración repetible');
    $id = array_key_first($diario['filas_nuevas']['adm_accion_grupo']);
    q_pf("UPDATE adm_accion_grupo SET status='inactivo' WHERE id=?", [$id]);
    rechaza_pf(fn() => $instalador->preparar([1], true, static fn(array $d) => null), 'Reactivó acceso');
    rechaza_pf(fn() => $acl->exigir('plantilla_pedido'), 'Permitió descarga revocada');
    $p->prepare("UPDATE adm_accion_grupo SET status='activo',fecha_update=? WHERE id=?")
        ->execute([$diario['filas_nuevas']['adm_accion_grupo'][$id]['fecha_update'], $id]);
    $instalador->revertir($diario);
    rechaza_pf(fn() => $acl->exigir('importar_pedido'), 'No retiró la acción de importación');
    $acl->exigir('alta');
});

caso_pf('pedido_xlsx_carga_dos_conceptos_y_valida_subtotal_nativo', function () use ($antesFiscal) {
    $catalogos = nuevo_pf()->catalogos();
    $codigo = $catalogos['com_producto'][0]['codigo'];
    $filas = [[$codigo,'Material',2,300], [$codigo,'Mano de obra',1,200]];
    pedido_qa($filas, function ($archivo) use ($catalogos, $antesFiscal) {
        $datos = datos_pf();
        $datos['partidas'] = Pedido::leer($archivo, $catalogos['com_producto']);
        $captura = (new \gamboamartin\facturacion\models\_prefactura())->normalizar($datos, $catalogos);
        check_pf(count($captura['partidas']) === 2 && $captura['totales']['subtotal'] === '800.00', 'Subtotal de pedido');
        check_pf(cantidad_pf() === 0 && fiscal_pf() === $antesFiscal, 'La carga previa dejó documentos');
    });
});

caso_pf('pedido_xlsx_rechaza_filas_invalidas_y_contenido_activo', function () {
    $productos = [['id'=>1,'codigo'=>'00015','descripcion'=>'Material']];
    $valida = ['00015','',2,300];
    pedido_qa([$valida], function ($archivo) use ($productos) {
        $partida = Pedido::leer($archivo, $productos)[0];
        check_pf($partida['descripcion'] === 'Material' && $partida['com_producto_id'] === 1, 'Código con ceros');
        rechaza_pf(fn() => Pedido::leer($archivo, [...$productos, ...$productos]), 'Aceptó código ambiguo');
    });
    foreach ([['X','Servicio',1,200], ['00015','Envío',0,3], ['00015','Material',1,-1],
        ['00015','Material',1,'=2+2'], ['00015','Material','0.00001',2]] as $invalida) {
        pedido_qa([$valida, $invalida], function ($archivo) use ($productos) {
            rechaza_pf(fn() => Pedido::leer($archivo, $productos), 'Aceptó fila inválida');
        });
    }
    check_pf(cantidad_pf() === 0, 'Importación parcial');
});
