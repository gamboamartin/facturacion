<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Proyección del reporte autorizado. El archivo no recalcula ni modifica mediciones. */
final class _aguaban_reporte_xlsx
{
    private const ENCABEZADO = 5;
    private const NIVELES = [
        'revision' => ['etiqueta' => 'Revisión', 'fondo' => 'FFF3C4', 'texto' => '854D0E'],
        'critico' => ['etiqueta' => 'Crítico', 'fondo' => 'FDE2E2', 'texto' => '991B1B'],
    ];
    private const ACCIONES = [
        'capturar' => 'Completar la captura',
        'aclarar' => 'Aclarar el contraste',
        'revisar' => 'Revisar las lecturas',
        'sustituir' => 'Revisar la sustitución del medidor',
        'consulta' => 'Consultar el punto',
    ];

    public static function guardar(array $hoja, string $ruta): void
    {
        $libro = new Spreadsheet();
        try {
            $libro->getProperties()->setTitle('Aguabán · Reporte de lecturas');
            $libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11)->getColor()->setRGB('1E293B');
            $lecturas = $libro->getActiveSheet()->setTitle('Lecturas');
            $alertas = $libro->createSheet()->setTitle('Alertas');
            self::incorporar_lecturas($lecturas, $alertas, $hoja);
            if (isset($hoja['resumen'])) {
                $resumen = $libro->createSheet()->setTitle('Resumen');
                self::incorporar_resumen($resumen, $hoja);
            }

            $libro->setActiveSheetIndex(0);
            $escritor = new Xlsx($libro);
            $escritor->setPreCalculateFormulas(false);
            $escritor->save($ruta);
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    private static function incorporar_lecturas(Worksheet $lecturas, Worksheet $alertas, array $hoja): void
    {
        $columnas = $hoja['columnas'];
        $ultima = Coordinate::stringFromColumnIndex(count($columnas));
        $ultimaFila = self::ENCABEZADO + count($hoja['filas']);
        $titulos = array_column($columnas, 'etiqueta');
        $formato = match ($hoja['formato']) {
            'diario' => 'Lecturas diarias',
            'semanal' => 'Lecturas semanales',
            'mensual' => 'Lecturas mensuales',
        };
        self::preparar_hoja($lecturas, $titulos, 'Aguabán · '.$formato, $hoja);
        self::preparar_alertas($alertas, $hoja);
        $nuevaAlerta = self::ENCABEZADO + 1;
        foreach ($hoja['filas'] as $indice => $fila) {
            self::incorporar_fila($lecturas, $alertas, $columnas, $fila,
                self::ENCABEZADO + $indice + 1, $nuevaAlerta);
        }

        self::formato_columnas($lecturas, $columnas, $ultimaFila);
        $lecturas->setAutoFilter('A'.self::ENCABEZADO.':'.$ultima.$ultimaFila);
        $alertas->setAutoFilter('A'.self::ENCABEZADO.':H'.($nuevaAlerta - 1));
        if ($nuevaAlerta === self::ENCABEZADO + 1) {
            self::texto($alertas, 'A3', 'No hay alertas para el periodo y los filtros seleccionados.');
        }
    }

    private static function incorporar_resumen(Worksheet $hoja, array $filtros): void
    {
        $encabezados = ['Fecha', 'Consumo medido (m³)', 'Caudal eq. 24 h (L/s)', 'Completos', 'Pendientes'];
        self::preparar_hoja($hoja, $encabezados, 'Aguabán · Resumen de consumo', $filtros);
        foreach ([23, 23, 27, 17, 17] as $indice => $ancho) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($indice + 1))->setWidth($ancho);
        }

        $resumen = $filtros['resumen'];
        if (array_key_exists('hasta_cubierto', $filtros) && $filtros['hasta_cubierto'] !== $filtros['hasta']) {
            self::texto($hoja, 'A3', $filtros['hasta_cubierto'] === null
                ? 'El periodo solicitado aún no comienza.'
                : 'Cortes considerados hasta el '.$filtros['hasta_cubierto']);
        }
        $numero = self::ENCABEZADO + 1;
        foreach ($resumen['dias'] ?? [] as $dia) {
            self::valor($hoja, 'A'.$numero, 'fecha', $dia['fecha']);
            self::valor($hoja, 'B'.$numero, 'numero', $dia['consumo_m3']);
            self::valor($hoja, 'C'.$numero, 'numero', $dia['caudal_lps']);
            self::cobertura_resumen($hoja, $numero++, $dia);
        }
        $hoja->setAutoFilter('A'.self::ENCABEZADO.':E'.($numero - 1));
        $total = $numero + 1;
        self::texto($hoja, 'A'.$total, ($resumen['parcial_periodo'] ?? ($resumen['pendientes'] > 0)) ? 'Total parcial' : 'Total del periodo');
        self::valor($hoja, 'B'.$total, 'numero', $resumen['total_m3']);
        self::cobertura_resumen($hoja, $total, $resumen);
        $hoja->getStyle('B'.(self::ENCABEZADO + 1).':C'.$total)->getNumberFormat()->setFormatCode('#,##0.000');
        $hoja->getStyle('A'.$total.':E'.$total)->getFont()->setBold(true);
    }

    private static function cobertura_resumen(Worksheet $hoja, int $numero, array $cobertura): void
    {
        self::valor($hoja, 'D'.$numero, 'numero', $cobertura['completos']);
        self::valor($hoja, 'E'.$numero, 'numero', $cobertura['pendientes']);
    }

    private static function preparar_alertas(Worksheet $hoja, array $filtros): void
    {
        self::preparar_hoja($hoja,
            ['Código del punto', 'Punto', 'Fecha', 'Celda', 'Columna del reporte', 'Nivel', 'Motivo', 'Acción sugerida'],
            'Aguabán · Alertas de lectura', $filtros);
        foreach ([18, 30, 15, 14, 25, 15, 64, 37] as $indice => $ancho) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($indice + 1))->setWidth($ancho);
        }
    }

    private static function preparar_hoja(Worksheet $hoja, array $titulos, string $titulo, array $filtros): void
    {
        $ultima = Coordinate::stringFromColumnIndex(count($titulos));
        $hoja->setShowGridlines(false);
        $hoja->freezePane('B'.(self::ENCABEZADO + 1));
        foreach ([1 => 28, 2 => 22, 3 => 20, 4 => 28, 5 => 34] as $fila => $alto) {
            $hoja->getRowDimension($fila)->setRowHeight($alto);
        }
        $hoja->mergeCells('A1:'.$ultima.'1');
        $hoja->mergeCells('A2:'.$ultima.'2');
        $hoja->mergeCells('A3:'.$ultima.'3');
        self::texto($hoja, 'A1', $titulo);
        $hoja->getStyle('A1')->getFont()->setSize(18)->setBold(true);
        self::texto($hoja, 'A2', 'Periodo '.$filtros['desde'].' a '.$filtros['hasta']);
        $busqueda = trim((string)($filtros['q'] ?? ''));
        self::texto($hoja, 'A3', $busqueda === '' ? 'Todos los puntos autorizados' : 'Búsqueda · '.$busqueda);
        self::leyenda($hoja);
        foreach ($titulos as $indice => $etiqueta) {
            self::texto($hoja, Coordinate::stringFromColumnIndex($indice + 1).self::ENCABEZADO, $etiqueta);
        }
        $hoja->getStyle('A'.self::ENCABEZADO.':'.$ultima.self::ENCABEZADO)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '164E52']],
        ]);
    }

    private static function leyenda(Worksheet $hoja): void
    {
        self::texto($hoja, 'A4', 'Sin alerta');
        self::texto($hoja, 'B4', 'Amarillo · revisión');
        self::texto($hoja, 'C4', 'Rojo · crítico');
        self::pintar_alerta($hoja, 'B4', self::NIVELES['revision']);
        self::pintar_alerta($hoja, 'C4', self::NIVELES['critico']);
        $hoja->getStyle('A4:C4')->getAlignment()->setVertical('center')->setWrapText(true);
    }

    private static function formato_columnas(Worksheet $hoja, array $columnas, int $ultimaFila): void
    {
        foreach ($columnas as $indice => $columna) {
            $letra = Coordinate::stringFromColumnIndex($indice + 1);
            $ancho = match ($columna['clave']) {
                'punto', 'cliente' => 34,
                'ruta' => 27,
                'motivo' => 52,
                default => max(15, min(25, mb_strlen($columna['etiqueta']) + 1)),
            };
            $hoja->getColumnDimension($letra)->setWidth($ancho);
            if ($ultimaFila > self::ENCABEZADO && $columna['tipo'] === 'numero') {
                $hoja->getStyle($letra.(self::ENCABEZADO + 1).':'.$letra.$ultimaFila)
                    ->getNumberFormat()->setFormatCode('#,##0.000');
            }
        }
    }

    private static function incorporar_fila(
        Worksheet $hoja, Worksheet $alertas, array $columnas, array $fila, int $numero, int &$nuevaAlerta
    ): void {
        foreach ($columnas as $indice => $columna) {
            $clave = $columna['clave'];
            $celda = Coordinate::stringFromColumnIndex($indice + 1).$numero;
            self::valor($hoja, $celda, $columna['tipo'], $fila['celdas'][$clave] ?? null);
            $alerta = $fila['alertas'][$clave] ?? null;
            if ($alerta === null) {
                continue;
            }
            $nivel = self::NIVELES[$alerta['nivel']] ?? throw new InvalidArgumentException('Nivel de alerta inválido.');
            self::pintar_alerta($hoja, $celda, $nivel);
            $accion = self::etiqueta_accion($alerta);
            $hoja->getComment($celda)->getText()->createTextRun(
                $nivel['etiqueta'].": ".$alerta['motivo']."\n".$accion
            );
            self::incorporar_alerta($alertas, $nuevaAlerta++, $fila, $columna['etiqueta'], $celda, $alerta, $nivel, $accion);
        }
    }

    private static function etiqueta_accion(array $alerta): string
    {
        $accion = self::ACCIONES[$alerta['accion'] ?? 'consulta'] ?? self::ACCIONES['consulta'];
        $turno = match ($alerta['turno_captura'] ?? null) {
            'manana' => 'mañana',
            'tarde' => 'tarde',
            default => '',
        };
        if (!isset($alerta['fecha_captura']) || $turno === '') {
            return $accion;
        }
        return $accion.' · '.$alerta['fecha_captura'].' '.$turno;
    }

    private static function incorporar_alerta(
        Worksheet $hoja, int $numero, array $fila, string $etiqueta, string $celda, array $alerta, array $nivel, string $accion
    ): void {
        $contenido = [
            'A' => $fila['celdas']['codigo'] ?? (string)$fila['punto_id'],
            'B' => $fila['celdas']['punto'] ?? '',
            'D' => $celda,
            'E' => $etiqueta,
            'F' => $nivel['etiqueta'],
            'G' => $alerta['motivo'],
            'H' => $accion,
        ];
        foreach ($contenido as $letra => $valor) {
            self::texto($hoja, $letra.$numero, (string)$valor);
        }
        self::valor($hoja, 'C'.$numero, 'fecha', $alerta['fecha_captura'] ?? $alerta['fecha'] ?? null);
        self::pintar_alerta($hoja, 'F'.$numero, $nivel);
        $hoja->getStyle('B'.$numero.':H'.$numero)->getAlignment()->setWrapText(true)->setVertical('center');
        $hoja->getRowDimension($numero)->setRowHeight(34);
    }

    private static function pintar_alerta(Worksheet $hoja, string $celda, array $nivel): void
    {
        $hoja->getStyle($celda)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => $nivel['texto']]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $nivel['fondo']]],
        ]);
    }

    private static function valor(Worksheet $hoja, string $celda, string $tipo, mixed $valor): void
    {
        if ($valor === null || $valor === '') {
            return;
        }
        if ($tipo === 'numero') {
            if (!is_numeric($valor) || !is_finite((float)$valor)) {
                throw new InvalidArgumentException('Cantidad no válida en el reporte.');
            }
            $hoja->setCellValueExplicit($celda, $valor, DataType::TYPE_NUMERIC);
            return;
        }
        if ($tipo === 'fecha') {
            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$valor);
            if ($fecha === false || $fecha->format('Y-m-d') !== $valor) {
                throw new InvalidArgumentException('Fecha no válida en el reporte.');
            }
            $hoja->setCellValueExplicit($celda, Date::PHPToExcel($fecha), DataType::TYPE_NUMERIC);
            $hoja->getStyle($celda)->getNumberFormat()->setFormatCode('yyyy-mm-dd');
            return;
        }
        self::texto($hoja, $celda, (string)$valor);
    }

    private static function texto(Worksheet $hoja, string $celda, string $valor): void
    {
        $hoja->setCellValueExplicit($celda, $valor, DataType::TYPE_STRING);
    }
}
