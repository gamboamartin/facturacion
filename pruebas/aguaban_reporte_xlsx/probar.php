<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_reporte_xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Fill;

require dirname(__DIR__, 2).'/vendor/autoload.php';

function comprobar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$hoja = [
    'formato' => 'mensual',
    'desde' => '2026-11-01',
    'hasta' => '2026-11-30',
    'q' => 'punto de prueba',
    'resumen' => [
        'total_m3' => '12.345', 'completos' => 2, 'pendientes' => 1,
        'dias' => [['fecha' => '2026-11-30', 'consumo_m3' => '12.345', 'caudal_lps' => '0.143',
            'completos' => 2, 'pendientes' => 1]],
    ],
    'columnas' => [
        ['clave' => 'codigo', 'etiqueta' => 'Código', 'tipo' => 'texto'],
        ['clave' => 'punto', 'etiqueta' => '=Etiqueta sintética', 'tipo' => 'texto'],
        ['clave' => 'serie', 'etiqueta' => 'Serie', 'tipo' => 'texto'],
        ['clave' => 'fecha_prueba', 'etiqueta' => 'Fecha del corte', 'tipo' => 'fecha'],
        ['clave' => 'consumo', 'etiqueta' => 'Consumo m³', 'tipo' => 'numero'],
    ],
    'filas' => [
        ['punto_id' => 1,
            'celdas' => ['codigo' => '001', 'punto' => '=1+1', 'serie' => '000076', 'fecha_prueba' => '2026-11-30',
                'consumo' => '0.000'],
            'alertas' => ['fecha_prueba' => ['nivel' => 'revision', 'motivo' => 'Falta conciliación de contraste.',
                'fecha' => '2026-11-30', 'accion' => 'aclarar']]],
        ['punto_id' => 2,
            'celdas' => ['codigo' => '002', 'punto' => 'Punto ficticio sin corte', 'serie' => '000077', 'consumo' => null],
            'alertas' => ['consumo' => ['nivel' => 'critico', 'motivo' => '=Motivo ficticio', 'fecha' => '2026-11-29',
                'accion' => 'revisar']]],
        ['punto_id' => 3,
            'celdas' => ['codigo' => '003', 'punto' => 'Punto ficticio con volumen', 'serie' => '000078', 'consumo' => '12.345'],
            'alertas' => []],
    ],
];

$ruta = $argv[1].'/reportes.xlsx';
_aguaban_reporte_xlsx::guardar($hoja, $ruta);
$libro = IOFactory::load($ruta);
$lecturas = $libro->getSheetByName('Lecturas');
$alertas = $libro->getSheetByName('Alertas');
$casos = [];

comprobar($lecturas !== null && $alertas !== null && $libro->getActiveSheet()->getTitle() === 'Lecturas',
    'Deben incluirse las pestañas Lecturas y Alertas, con Lecturas visible al abrir.');
comprobar($lecturas->getFreezePane() === 'B6' && $lecturas->getAutoFilter()->getRange() === 'A5:E8',
    'El reporte debe abrir con encabezado inmóvil y toda la tabla filtrable.');
comprobar($alertas->getFreezePane() === 'B6' && $alertas->getAutoFilter()->getRange() === 'A5:H7',
    'La lista de alertas debe abrir con encabezado inmóvil y toda la tabla filtrable.');
comprobar($lecturas->getCell('A2')->getValue() === 'Periodo 2026-11-01 a 2026-11-30'
    && $lecturas->getCell('A3')->getValue() === 'Búsqueda · punto de prueba', 'El periodo y la búsqueda deben quedar visibles.');
$casos[] = 'encabezado_inmovil_filtros_y_periodo';

comprobar($lecturas->getCell('A6')->getValue() === '001' && $lecturas->getCell('C6')->getValue() === '000076'
    && $lecturas->getCell('C6')->getDataType() === DataType::TYPE_STRING, 'Código y serie deben mantener los ceros iniciales.');
comprobar($lecturas->getCell('B5')->getDataType() === DataType::TYPE_STRING
    && $lecturas->getCell('B6')->getDataType() === DataType::TYPE_STRING
    && $alertas->getCell('G7')->getDataType() === DataType::TYPE_STRING
    && $alertas->getCell('G7')->getValue() === '=Motivo ficticio', 'Encabezados, valores y motivos deben conservarse como texto literal.');
$casos[] = 'codigos_con_ceros_y_texto_literal_seguro';

$consumoCero = $lecturas->getCell('E6');
$consumoVacio = $lecturas->getCell('E7');
$consumoMedido = $lecturas->getCell('E8');
comprobar($consumoCero->getDataType() === DataType::TYPE_NUMERIC && (float)$consumoCero->getValue() === 0.0,
    'El consumo real de cero debe ser numérico.');
comprobar($consumoVacio->getValue() === null, 'Un consumo ausente debe quedar vacío.');
comprobar($consumoMedido->getDataType() === DataType::TYPE_NUMERIC && abs($consumoMedido->getValue() - 12.345) < 0.0000001,
    'El volumen debe ser un número con los decimales emitidos.');
comprobar($lecturas->getCell('D6')->getDataType() === DataType::TYPE_NUMERIC
    && Date::excelToDateTimeObject($lecturas->getCell('D6')->getValue())->format('Y-m-d') === '2026-11-30',
    'La fecha de corte debe ser una fecha de Excel.');
$casos[] = 'fechas_cantidades_cero_real_y_vacio';

comprobar($lecturas->getStyle('E8')->getFill()->getFillType() === Fill::FILL_NONE,
    'Las celdas sin alerta deben conservar el fondo blanco.');
comprobar($lecturas->getStyle('D6')->getFill()->getStartColor()->getRGB() === 'FFF3C4'
    && $lecturas->getStyle('E7')->getFill()->getStartColor()->getRGB() === 'FDE2E2',
    'Los fondos deben distinguir amarillo de revisión y rojo crítico.');
comprobar($alertas->getCell('D6')->getValue() === 'D6' && $alertas->getCell('F6')->getValue() === 'Revisión'
    && $alertas->getCell('G6')->getValue() === 'Falta conciliación de contraste.'
    && $alertas->getCell('H6')->getValue() === 'Aclarar el contraste'
    && $alertas->getCell('F7')->getValue() === 'Crítico', 'El listado debe explicar cada alerta y su acción.');
comprobar(str_contains($lecturas->getComment('D6')->getText()->getPlainText(), 'Falta conciliación de contraste.'),
    'La celda con alerta debe mostrar el motivo en su nota.');
$casos[] = 'blanco_amarillo_rojo_motivo_y_accion';
$resumen = $libro->getSheetByName('Resumen');
comprobar($resumen !== null
    && abs($resumen->getCell('B6')->getValue() - 12.345) < 0.0000001
    && abs($resumen->getCell('C6')->getValue() - 0.143) < 0.0000001
    && $resumen->getCell('A8')->getValue() === 'Total parcial'
    && (int)$resumen->getCell('D8')->getValue() === 2 && (int)$resumen->getCell('E8')->getValue() === 1,
    'El resumen debe conservar el consumo, caudal nominal, cobertura y condición parcial del reporte.');
$casos[] = 'resumen_con_caudal_y_cobertura_canonicos';
$libro->disconnectWorksheets();

foreach (['diario' => 'Lecturas diarias', 'semanal' => 'Lecturas semanales'] as $formato => $titulo) {
    $rutaVacia = $argv[1].'/'.$formato.'.xlsx';
    $sinResultados = ['formato' => $formato, 'filas' => [], 'q' => ''] + $hoja;
    unset($sinResultados['resumen']);
    _aguaban_reporte_xlsx::guardar($sinResultados, $rutaVacia);
    $vacio = IOFactory::load($rutaVacia);
    comprobar($vacio->getActiveSheet()->getCell('A1')->getValue() === 'Aguabán · '.$titulo,
        'El título del reporte debe identificar el formato solicitado.');
    comprobar($vacio->getSheetByName('Lecturas')->getAutoFilter()->getRange() === 'A5:E5'
        && $vacio->getSheetByName('Alertas')->getAutoFilter()->getRange() === 'A5:H5',
        'Una consulta sin resultados debe producir un XLSX válido de encabezados.');
    $vacio->disconnectWorksheets();
}
$casos[] = 'formatos_diario_y_semanal_sin_resultados';

echo json_encode($casos, JSON_THROW_ON_ERROR).PHP_EOL;
