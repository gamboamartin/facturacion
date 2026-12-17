<?php
declare(strict_types=1);
namespace config {
    final class generales {
        public string $path_base;
        public string $formato_fuentes_pdf = 'json';
        public function __construct() { $this->path_base = getenv('PDF_SOURCE').'/'; }
    }
}
namespace {
    function exigir(bool $condicion, string $codigo): void {
        if (!$condicion) { throw new \RuntimeException($codigo); }
    }
    function metricasPhp(string $archivo): array {
        $leer = static function (string $ruta): array { include $ruta; return get_defined_vars(); };
        $datos = $leer($archivo);
        $anchos = [];
        for ($i=0; $i<256; $i++) { $anchos[] = $datos['cw'][chr($i)]; }
        $datos['cw'] = $anchos;
        unset($datos['ruta']);
        return $datos;
    }
    $root = getenv('PDF_SOURCE');
    $vendor = getenv('PDF_VENDOR');
    require $vendor.'/autoload.php';
    require_once $root.'/orm/_PDF/__CUSTOM_FPDI.php';
    require_once $root.'/orm/_PDF/aguaban/_factura_and_nota_credito.php';
    $metricas = [];
    foreach (['DejaVuSans','DejaVuSans-Bold'] as $nombre) {
        $legacy = metricasPhp($root.'/plantillas/fonts/'.$nombre.'.php');
        $json = json_decode(file_get_contents($root.'/plantillas/fonts/'.$nombre.'.json'), true, 512, JSON_THROW_ON_ERROR);
        exigir($legacy === $json, 'metricas_json_distintas:'.$nombre);
        exigir(count($json['cw']) === 256, 'mapa_incompleto');
        exigir(is_file($root.'/plantillas/fonts/'.$json['file']), 'fuente_comprimida_ausente');
        $metricas[$nombre] = $legacy;
    }
    $renderer = new \gamboamartin\facturacion\models\_PDF\aguaban\_factura_and_nota_credito();
    $pdf = new \gamboamartin\facturacion\models\_PDF\__CUSTOM_FPDI();
    $metodo = new \ReflectionMethod($renderer, 'cargar_fuentes');
    exigir($metodo->invoke($renderer, $pdf) === true, 'carga_no_aprobada');
    $pdf->AddPage();
    $texto = 'AGUABAN PRUEBAS - Señor Muñoz, México: áéíóú Ñ 1234.56';
    $texto1252 = iconv('UTF-8', 'Windows-1252', $texto);
    exigir(is_string($texto1252), 'texto_no_convertible');
    foreach ([''=>'DejaVuSans','B'=>'DejaVuSans-Bold'] as $estilo=>$nombre) {
        $pdf->SetFont('DejaVuSans', $estilo, 9);
        $ancho = array_sum(array_map(static fn(string $letra):int => $metricas[$nombre]['cw'][ord($letra)], str_split($texto1252)))*9/1000*25.4/72;
        exigir(abs($pdf->GetStringWidth($texto1252)-$ancho)<0.00001, 'ancho_legacy_modificado');
        $pdf->Cell(0, 8, $texto1252, 0, 1);
    }
    $bytes = $pdf->Output('S');
    exigir(is_string($bytes)&&str_starts_with($bytes, '%PDF-'), 'salida_no_pdf');
    file_put_contents(getenv('PDF_OUTPUT'), $bytes);
    echo json_encode(['estado'=>'PASS','metricas_equivalentes'=>array_keys($metricas),'texto'=>$texto,'pdf_bytes'=>strlen($bytes)], JSON_THROW_ON_ERROR);
}
