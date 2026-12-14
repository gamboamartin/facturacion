<?php

namespace gamboamartin\facturacion\models\_PDF\aguaban;

use config\generales;
use DateTime;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_cuenta_predial;
use gamboamartin\facturacion\models\_data_impuestos;
use gamboamartin\facturacion\models\_doc;
use gamboamartin\facturacion\models\_partida;
use gamboamartin\facturacion\models\_PDF\__CUSTOM_FPDI;
use gamboamartin\facturacion\models\_relacion;
use gamboamartin\facturacion\models\_relacionada;
use gamboamartin\facturacion\models\_sellado;
use gamboamartin\facturacion\models\_transacciones_fc;
use gamboamartin\facturacion\models\_uuid_ext;
use gamboamartin\organigrama\models\org_logo;
use NumberFormatter;
use PDO;
use setasign\Fpdi\Fpdi;
use stdClass;
use Throwable;

require_once dirname(__DIR__, 2).'/_salida_pdf_temporal.php';

class _factura_and_nota_credito
{
    use \gamboamartin\facturacion\models\_salida_pdf_temporal;
    private errores $error;
    private generales $config_generales;
    private string $tabla;
    private stdClass $cfdi_sellado;
    private stdClass $data;
    private array $factura;
    private array $relacionadas;
    private string $ruta_logo;
    private string $ruta_qr;
    private string $tipo_documento = 'factura';
    private NumberFormatter $fmt;

    public function __construct()
    {
        $this->config_generales = new generales();
        $this->error = new errores();
        $this->fmt = new NumberFormatter('es_MX', NumberFormatter::CURRENCY);
    }

    private function cargar_fuentes(__CUSTOM_FPDI $pdf): array|bool
    {
        $configuracion = get_object_vars($this->config_generales);
        $formato = array_key_exists('formato_fuentes_pdf', $configuracion)
            ? $configuracion['formato_fuentes_pdf'] : 'php';
        if (!is_string($formato) || !in_array($formato, ['php', 'json'], true)) {
            return $this->error->error(
                mensaje: 'El formato de las fuentes PDF debe ser php o json.', data: []);
        }

        $pdf->AddFont('DejaVuSans', '', 'DejaVuSans.'.$formato);
        $pdf->AddFont('DejaVuSans', 'B', 'DejaVuSans-Bold.'.$formato);
        return true;
    }

    private function base_pdf(__CUSTOM_FPDI $pdf): void
    {

        $init = $this->init($pdf);
        if (errores::$error) {
            (new errores())->error(mensaje: 'Error al cargar template', data: $init);
            return;
        }

        //$this->set_logo(pdf: $pdf);
        $this->set_folio(pdf: $pdf);
        if ($this->tipo_documento === 'factura') {
            $this->set_fecha_hora_emision(pdf: $pdf);
        }
        $this->set_pago(pdf: $pdf);
        $this->set_receptor(pdf: $pdf);
        $this->set_emisor(pdf: $pdf);


    }

    final public function pdf(
        bool $descarga,
        bool $guarda,
        PDO $link,
        _doc $modelo_documento,
        _transacciones_fc $modelo_entidad,
        _partida $modelo_partida,
        _cuenta_predial $modelo_predial,
        _relacion $modelo_relacion,
        _relacionada $modelo_relacionada,
        _data_impuestos $modelo_retencion,
        _sellado $modelo_sellado,
        _data_impuestos $modelo_traslado,
        _uuid_ext $modelo_uuid_ext,
        int $registro_id):
    array|string|bool {

        $this->configuracion(
            link: $link,
            modelo_documento: $modelo_documento,
            modelo_entidad: $modelo_entidad,
            modelo_partida: $modelo_partida,
            modelo_predial: $modelo_predial,
            modelo_relacion: $modelo_relacion,
            modelo_relacionada: $modelo_relacionada,
            modelo_retencion: $modelo_retencion,
            modelo_sellado: $modelo_sellado,
            modelo_traslado: $modelo_traslado,
            modelo_uuid_ext: $modelo_uuid_ext,
            registro_id: $registro_id
        );

        $this->tabla = $modelo_entidad->tabla;
        $tabla_partida = $modelo_partida->tabla;

        if ($this->tabla === 'fc_nota_credito') {
            $this->tipo_documento = 'nota_credito';
        }

        $pdf = new __CUSTOM_FPDI();

        $fuentes = $this->cargar_fuentes($pdf);
        if (errores::$error) {
            return $fuentes;
        }
        $pdf->SetFont('DejaVuSans', '', '9');
        $pdf->SetTextColor(0, 0, 0);

        $this->base_pdf(pdf: $pdf);

        $this->set_partidas(pdf: $pdf, tabla_partida: $tabla_partida);

        $this->set_montos(pdf: $pdf);
        $this->set_relacionadas(pdf: $pdf);
        $this->set_datos_fiscales(pdf: $pdf);
        $this->set_sellos(pdf: $pdf);
        $this->set_qrcode(pdf: $pdf);

        $key_serie = $modelo_entidad->tabla . '_serie';
        $key_folio = $modelo_entidad->tabla . '_folio';

        if ($this->tiene_salida_temporal_pdf()) return $this->entregar_salida_temporal_pdf($pdf->Output('S'));
        $nombre_documento = $this->factura[$key_serie] . $this->factura[$key_folio];

        if ($descarga) {
            $pdf->Output($nombre_documento . '.pdf', 'D');
            return $nombre_documento;
        }
        if ($guarda) {
            $path_base = $this->config_generales->path_base;
            $path_base_archivos = $path_base . 'archivos';
            if (!file_exists($path_base_archivos)) {
                mkdir($path_base_archivos);
            }
            $nombre_documento = $path_base_archivos . '/' . $nombre_documento . '.pdf';

            $pdf->Output('F', $nombre_documento);
            return $nombre_documento;
        }

        $pdf->Output();
        return $nombre_documento;

    }

    public function data_factura(string $name_entidad_sellado): array|stdClass
    {
        $data = new stdClass();

        // Valores por defecto
        $data->folio_fiscal = '-----';
        $data->sello_cfdi = '';
        $data->sello_sat = '';
        $data->complento = '---';
        $data->rfc_proveedor = '-----';
        $data->fecha_timbrado = 'xxxx-xx-xx 00:00:00';
        $data->no_certificado = '-----';
        $data->no_certificado_sat = '';

        $cfdi_sellado = $this->cfdi_sellado;

        if ($cfdi_sellado->n_registros > 0) {

            $registro = $cfdi_sellado->registros[0];

            $data->folio_fiscal = $registro[$name_entidad_sellado . '_uuid'];
            $data->sello_cfdi = $registro[$name_entidad_sellado . '_complemento_tfd_sello_cfd'];
            $data->sello_sat = $registro[$name_entidad_sellado . '_complemento_tfd_sello_sat'];
            $data->complento = $registro[$name_entidad_sellado . '_cadena_complemento_sat'];
            $data->rfc_proveedor = $registro[$name_entidad_sellado . '_complemento_tfd_rfc_prov_certif'];
            $data->fecha_timbrado = $registro[$name_entidad_sellado . '_complemento_tfd_fecha_timbrado'];
            $data->no_certificado = $registro[$name_entidad_sellado . '_comprobante_no_certificado'];
            $data->no_certificado_sat = $registro[$name_entidad_sellado . '_complemento_tfd_no_certificado_sat'];

        }

        return $data;
    }

    private function configuracion(
        PDO $link,
        _doc $modelo_documento,
        _transacciones_fc $modelo_entidad,
        _partida $modelo_partida,
        _cuenta_predial $modelo_predial,
        _relacion $modelo_relacion,
        _relacionada $modelo_relacionada,
        _data_impuestos $modelo_retencion,
        _sellado $modelo_sellado,
        _data_impuestos $modelo_traslado,
        _uuid_ext $modelo_uuid_ext,
        int $registro_id
    ): void
    {

        $this->factura = $modelo_entidad->get_factura(modelo_partida: $modelo_partida,
            modelo_predial: $modelo_predial, modelo_relacion: $modelo_relacion,
            modelo_relacionada: $modelo_relacionada, modelo_retencion: $modelo_retencion,
            modelo_traslado: $modelo_traslado, modelo_uuid_ext: $modelo_uuid_ext, registro_id: $registro_id);
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al obtener factura', data: $this->factura);
            return;
        }

        $this->factura['org_empresa_cp_txt'] = (string)$this->factura['dp_cp_descripcion'] ?? '';

        $this->ruta_qr = $modelo_documento->get_factura_documento(key_entidad_filter_id: $modelo_entidad->key_filtro_id,
            registro_id: $registro_id, tipo_documento: "qr_cfdi");
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al obtener QR', data: $this->ruta_qr);
            return;
        }

        // inicio del logo dinamico
        // ToDo en un futuro crear un metodo en el modelo de org_logo que obtenga directacmente la ruta_logo
        $filtro = array();
        $filtro['org_logo.status'] = 'activo';
        $filtro['org_logo.logo_pdf'] = 'activo';
        $filtro['org_logo.org_empresa_id'] = (int)$this->factura['org_empresa_id'];

        $r_org_logo = (new org_logo(link: $link))->filtro_and(
            aplica_seguridad: false,
            columnas: ['doc_documento_ruta_absoluta'],
            filtro: $filtro,
            limit: 1,
            order: ['org_logo.id' => 'DESC']
        );
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al obtener Logo', data: $r_org_logo);
            return;
        }

        $this->ruta_logo = '';
        if ($r_org_logo->n_registros > 0) {
            $this->ruta_logo = (string)$r_org_logo->registros[0]['doc_documento_ruta_absoluta'];
        }
        // inicio del logo dinamico

        $filtro = array();
        $filtro[$modelo_entidad->key_id] = $this->factura[$modelo_entidad->key_id];
        $this->cfdi_sellado = $modelo_sellado->filtro_and(filtro: $filtro);
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al obtener cfdi_sellado', data: $this->cfdi_sellado);
            return;
        }

        $this->data = $this->data_factura(name_entidad_sellado: $modelo_sellado->tabla);
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al asignar datos', data: $this->data);
            return;
        }

        $this->relacionadas = $modelo_entidad->get_data_relaciones(modelo_relacion: $modelo_relacion,
            modelo_relacionada: $modelo_relacionada, modelo_uuid_ext: $modelo_uuid_ext, registro_entidad_id: $registro_id);
        if (errores::$error) {
            $this->error->error(mensaje: 'Error al obtener relacionadas', data: $this->relacionadas);
            return;
        }

        $key_observaciones = $modelo_entidad->tabla . '_observaciones';
        if (!isset($this->factura[$key_observaciones])) {
            $this->factura[$key_observaciones] = '';
        }

    }

    private function init(Fpdi $pdf): true|array
    {
        $plantilla = 'factura_aguaban.pdf';
        if ($this->tipo_documento === 'nota_credito') {
            $plantilla = 'nota_credito_aguaban.pdf';
        }

        try {
            $pdf->addPage();
            $pdf->setSourceFile($this->config_generales->path_base . '/plantillas/' . $plantilla);
            $tplIdx = $pdf->importPage(1);
            $pdf->useTemplate($tplIdx, 0, 0, null, null, true);
        } catch (Throwable $e) {
            return (new errores())->error(mensaje: 'Error al cargar template', data: $e);
        }
        return true;
    }

    private function set_fecha_hora_emision(Fpdi $pdf): void
    {
        $fecha_hora_emision = '';
        if (isset($this->data->fecha_timbrado)) {
            $fecha_hora_emision = $this->data->fecha_timbrado;
            $fecha_hora_emision = DateTime::createFromFormat('Y-m-d\TH:i:s', $fecha_hora_emision);
            if ($fecha_hora_emision) {
                $fecha_hora_emision = $fecha_hora_emision->format('d/m/Y H:i:s');
            }
        }

        $pdf->SetFont('DejaVuSans', '', '6');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY(166, 25);
        $pdf->cell(30,5, $fecha_hora_emision,0, 0, 'R');
    }

    private function set_folio(Fpdi $pdf): void
    {
        $pdf->SetFont('DejaVuSans', 'B', '10');
        $pdf->SetTextColor(18, 61, 112);
        $pdf->SetXY(166, 20);
        $pdf->cell(30,5, $this->factura[$this->tabla . "_folio"], 0, 0, 'R');

    }

    private function set_logo(Fpdi $pdf)
    {
        if ($this->ruta_logo !== '') {
            if (file_exists($this->ruta_logo)) {
                $pdf->SetXY(10, 10);
                $pdf->Image($this->ruta_logo, null, null, 35, 0, 'png');
            }
        }
    }

    private function set_receptor(__CUSTOM_FPDI $pdf): void
    {
        $factura = $this->factura;

        if (!isset($factura['com_sucursal_numero_interior'])) {
            $factura['com_sucursal_numero_interior'] = '';
        }


        $razon_social = mb_convert_encoding($factura['com_cliente_razon_social'], 'ISO-8859-1', 'UTF-8');

        $cliente_rfc = $factura['com_cliente_rfc'];

        $reg = mb_convert_encoding($factura['cat_sat_regimen_fiscal_cliente_codigo'] . ' ' . $factura['cat_sat_regimen_fiscal_cliente_descripcion'], 'ISO-8859-1', 'UTF-8');
        $regimen = trim($reg);

        $uso_cfdi = trim($factura['cat_sat_uso_cfdi_codigo']) . ' - ' . trim($factura['cat_sat_uso_cfdi_descripcion']);
        $uso_cfdi = trim($uso_cfdi);
        $uso_cfdi = mb_convert_encoding($uso_cfdi, 'ISO-8859-1', 'UTF-8');

        $border = 0;
        $x = 138;
        $h = 3.5;
        $y = 39;

        $pdf->SetFont('DejaVuSans', 'B', '8');
        $pdf->SetTextColor(18, 61, 112);
        $pdf->SetXY($x, $y);
        $pdf->multicell(60,$h, $razon_social,$border, 'L');
        $lineas_razon_social = $pdf->NbLines(60, $razon_social);
        $y += $h * $lineas_razon_social;

        $pdf->SetFont('DejaVuSans', '', '8');
        $pdf->SetTextColor(18, 61, 112);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, 'RFC ' . $cliente_rfc,$border, 0, 'L');
        $y += $h;

        $pdf->SetFont('DejaVuSans', '', '7');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, 'Regimen Fiscal '.$regimen,$border, 0, 'L');
        $y += $h;

        $pdf->SetFont('DejaVuSans', '', '7');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, 'Uso CFDI '.$uso_cfdi,$border, 0, 'L');

    }
    private function set_emisor(Fpdi $pdf): void
    {
        $tipo_de_comprobante = $this->factura['cat_sat_tipo_de_comprobante_codigo_bis']." - ";
        $tipo_de_comprobante .= $this->factura['cat_sat_tipo_de_comprobante_descripcion'];
        $tipo_de_comprobante = mb_convert_encoding($tipo_de_comprobante, 'ISO-8859-1', 'UTF-8');

        $border = 0;
        $x = 15;
        $h = 3.5;
        $y = 39;

        $pdf->SetFont('DejaVuSans', 'B', '8');
        $pdf->SetTextColor(18, 61, 112);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, mb_convert_encoding("AGUABAN · RFC AGU000614BI8", 'ISO-8859-1', 'UTF-8'),$border, 0, 'L');
        $y += $h;

        $pdf->SetFont('DejaVuSans', '', '8');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, mb_convert_encoding("Régimen fiscal 601 - General de Ley Personas Morales", 'ISO-8859-1', 'UTF-8'),$border, 0, 'L');
        $y += $h;

        $pdf->SetFont('DejaVuSans', '', '7');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, mb_convert_encoding("Lugar de expedición: CP 63734", 'ISO-8859-1', 'UTF-8'),$border, 0, 'L');
        $y += $h;

        $pdf->SetFont('DejaVuSans', '', '7');
        $pdf->SetTextColor(86, 117, 154);
        $pdf->SetXY($x, $y);
        $pdf->cell(60,$h, "CFDI 4.0 " . $tipo_de_comprobante, $border, 0, 'L');


    }

    private function set_partidas(__CUSTOM_FPDI $pdf, $tabla_partida): void
    {
        $partidas_array = $this->factura['partidas'];

        $border = 0;
        $h = 3;

        // Configuración de posiciones
        $y_base = 88.5;
        $y = $y_base;

        $limite_y = $y_base + 69; // Altura máxima disponible para las partidas

        $hay_partida_en_pagina = false; // Control de partidas dibujadas en la página actual

        $pdf->SetFont('DejaVuSans', '', '7');

        foreach ($partidas_array as $partida) {

            // ==========================================
            // 1. OBTENER DATOS DE LA PARTIDA
            // ==========================================

            $partida_descripcion = mb_convert_encoding($partida[$tabla_partida . '_descripcion'], 'ISO-8859-1', 'UTF-8');
            $unidad = mb_convert_encoding($partida['cat_sat_unidad_descripcion'], 'ISO-8859-1', 'UTF-8');

            // ==========================================
            // 2. CALCULAR ALTURA DE LA PARTIDA
            // ==========================================

            $w_descripcion = 52;
            $w_unidad = 13;

            $lineas_descripcion = $pdf->NbLines($w_descripcion, $partida_descripcion);

            $lineas_unidad = $pdf->NbLines($w_unidad, $unidad);

            // Tomar la mayor cantidad de líneas
            $lineas_maximas = max($lineas_unidad, $lineas_descripcion);

            $altoFila = max($h, $lineas_maximas * $h);

            // ==========================================
            // 3. COMPROBAR SI LA PARTIDA CABE
            // ==========================================

            $espacio_separador = $hay_partida_en_pagina ? 2 : 0;

            if (($y + $espacio_separador + $altoFila) > $limite_y) {
                $pdf->ocultar_area(10,$limite_y+2,185,120);
                $this->base_pdf(pdf: $pdf); // Crear nueva página
                $y = $y_base; // Reiniciar posición vertical
                $hay_partida_en_pagina = false; // Reiniciar control de partidas
                $espacio_separador = 0;
            }

            // ==========================================
            // 4. DIBUJAR SEPARADOR ENTRE PARTIDAS
            // ==========================================

            if ($hay_partida_en_pagina) {
                $y++;
                $pdf->SetDrawColor(220, 232, 242);
                $pdf->SetLineWidth(0.2);
                $pdf->Line(15, $y, 195, $y);
                $y++;
            }

            // ==========================================
            // 5. DIBUJAR COLUMNAS
            // ==========================================

            $x = 15; // Cantidad
            $w = 12;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $partida[$tabla_partida . '_cantidad'], $border, 0, 'C');

            $x += $w; // Unidad
            $w = $w_unidad;
            $y_texto = $y + (($altoFila - ($lineas_unidad * $h)) / 2);
            $pdf->SetXY($x, $y_texto);
            $pdf->MultiCell($w, $h, $unidad, $border, 'C');

            $x += $w; // Clave SAT
            $w = 12;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $partida['cat_sat_unidad_codigo'], $border, 0, 'C');


            $x += $w; // Clave producto/servicio
            $w = 18;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $partida['com_producto_codigo'], $border, 0, 'C');


            $x += $w; // Concepto / Descripción
            $w = $w_descripcion;
            $y_texto = $y + (($altoFila - ($lineas_descripcion * $h)) / 2);
            $pdf->SetXY($x, $y_texto);
            $pdf->MultiCell($w, $h, $partida_descripcion, $border, 'C');


            $x += $w; // Valor unitario
            $w = 16;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $this->mx_currency($partida[$tabla_partida . '_valor_unitario']), $border, 0, 'C');


            $x += $w; // Descuentos
            $w = 18;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $this->mx_currency($partida[$tabla_partida . '_descuento']), $border, 0, 'C');

            $x += $w; // Impuestos / Traslados
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $this->mx_currency($partida[$tabla_partida . '_total_traslados']), $border, 0, 'C');


            $x += $w; // Importe
            $w = 20;
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $altoFila, $this->mx_currency($partida[$tabla_partida . '_sub_total']), $border, 0, 'C');

            // ==========================================
            // 6. ACTUALIZAR POSICIÓN
            // ==========================================

            $y += $altoFila;
            $hay_partida_en_pagina = true;
        }
    }

    private function set_pago(Fpdi $pdf): void
    {
        $factura = $this->factura;

        $exportacion = "EXPORTACIÓN 01 - No aplica";
        if ((int)$factura[$this->tabla.'_exportacion'] !== 1) {
            $exportacion = "EXPORTACIÓN 00 - Aplica";
        }
        $exportacion = mb_convert_encoding($exportacion, 'ISO-8859-1', 'UTF-8');

        $forma_pago = mb_convert_encoding($factura['cat_sat_forma_pago_codigo'] . ' - ' . $factura['cat_sat_forma_pago_descripcion'], 'ISO-8859-1', 'UTF-8');
        $metodo_pago = mb_convert_encoding($factura['cat_sat_metodo_pago_codigo'] . ' - ' . $factura['cat_sat_metodo_pago_descripcion'], 'ISO-8859-1', 'UTF-8');
        $moneda = mb_convert_encoding($factura['cat_sat_moneda_codigo'] . ' - ' . $factura['cat_sat_moneda_descripcion'], 'ISO-8859-1', 'UTF-8');

        $pdf->SetFont('DejaVuSans', '', '8');
        $pdf->SetTextColor(90, 128, 192);

        $y = 62;
        $border = 0;
        $pdf->SetXY(15, $y);
        $pdf->cell(90,5, "FORMA DE PAGO ".$forma_pago, $border, 0, 'L');

        $pdf->SetXY(105, $y);
        $pdf->cell(90,5, "METODO DE PAGO ".$metodo_pago, $border, 0, 'L');

        $y = 67;
        $pdf->SetXY(15, $y);
        $pdf->cell(90,5, $exportacion, $border, 'L');

        $pdf->SetXY(105, $y);
        $pdf->cell(90,5, "MONEDA ".$moneda, $border, 0, 'L');

    }

    private function set_montos(Fpdi $pdf): void
    {
        $tabla = $this->tabla;
        $factura = $this->factura;

        $pdf->SetFont('DejaVuSans', 'B', 9);
        $pdf->SetTextColor(0, 128, 192);

        // Subtotal
        $fc_factura_sub_total = $this->mx_currency($factura[$tabla.'_sub_total']);
        $pdf->SetXY(165, 160.7);
        $pdf->Cell(30, 9, $fc_factura_sub_total, 0, 0, 'R');

        // Total de traslados
        $fc_factura_total_traslados = $this->mx_currency($factura[$tabla.'_total_traslados']);
        $pdf->SetXY(165, 170.7);
        $pdf->Cell(30, 9, $fc_factura_total_traslados, 0, 0, 'R');

        // Total
        $total = (float)$factura[$tabla.'_total'];

        $fc_factura_total = $this->mx_currency($factura[$tabla.'_total']);
        $pdf->SetXY(165, 181.7);
        $pdf->Cell(30, 9, $fc_factura_total, 0, 0, 'R');

        // Total en letras
        $letra = $this->monto_a_letras($total);

        $pdf->SetFont('DejaVuSans', '', 7);
        $pdf->SetTextColor(0, 0, 0);

        $letra = mb_convert_encoding($letra, 'ISO-8859-1', 'UTF-8');

        $pdf->SetXY(15, 190);
        $pdf->MultiCell(144, 5, $letra, 0, 'L');
    }

    private function set_relacionadas(Fpdi $pdf): void
    {

        if (count($this->relacionadas) > 0) {
            $relacionada = $this->relacionadas[0];

            $cat_sat_tipo_relacion_codigo = trim($relacionada['cat_sat_tipo_relacion_codigo']);
            $cat_sat_tipo_relacion_descripcion = trim($relacionada['cat_sat_tipo_relacion_descripcion']);
            $tipo_relacion = "$cat_sat_tipo_relacion_codigo - $cat_sat_tipo_relacion_descripcion";
            $tipo_relacion = mb_convert_encoding($tipo_relacion, 'ISO-8859-1', 'UTF-8');

            $y = 202.5;

            $pdf->SetFont('DejaVuSans', '', '7');
            $pdf->SetTextColor(12, 53, 107);
            $pdf->SetXY(x:16.8, y: $y);
            $pdf->cell(85, 3.5, $tipo_relacion);


            $folio_rel = '';

            if (isset($relacionada['fc_facturas_relacionadas'][0]['fc_factura_uuid'])) {
                $folio_rel = $relacionada['fc_facturas_relacionadas'][0]['fc_factura_uuid'];
            }

            $folio_rel = strtoupper($folio_rel);

            $pdf->SetXY(x: 101.8, y: $y);
            $pdf->cell(90, 3.5, $folio_rel, 0, 0, 'R');

        }
    }

    private function set_datos_fiscales(Fpdi $pdf): void
    {
        $data = $this->data;

        $folio_fiscal = '';
        if (isset($data->folio_fiscal)) {
            $folio_fiscal = $data->folio_fiscal;
        }

        $fecha_timbrado = '';
        if (isset($data->fecha_timbrado)) {
            $fecha_timbrado = $data->fecha_timbrado;
            $fecha = DateTime::createFromFormat('Y-m-d\TH:i:s', $fecha_timbrado);
            if ($fecha) {
                $fecha_timbrado = $fecha->format('d/m/Y H:i:s');
            }
        }

        $no_certificado = '';
        if (isset($data->no_certificado)) {
            $no_certificado = $data->no_certificado;
        }

        $no_certificado_sat = '';
        if (isset($data->no_certificado_sat)) {
            $no_certificado_sat = $data->no_certificado_sat;
        }

        $rfc_proveedor = '';
        if (isset($data->rfc_proveedor)) {
            $rfc_proveedor = $data->rfc_proveedor;
        }

        $pdf->SetFont('DejaVuSans', 'B', '7');
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(36, 216);
        $pdf->cell(50,3, ': ' . mb_strtoupper($folio_fiscal),0, 0, 'L');


        $pdf->SetFont('DejaVuSans', 'B', '7');
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(48, 220.1);
        $pdf->cell(50,3, ': ' . $fecha_timbrado, 0, 0, 'L');

        $pdf->SetFont('DejaVuSans', 'B', '7');
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(41, 224);
        $pdf->cell(50,3, ': ' . $no_certificado,0, 0, 'L');

        $pdf->SetFont('DejaVuSans', 'B', '7');
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(37, 228);
        $pdf->cell(50,3, ': ' . $no_certificado_sat,0, 0, 'L');

        $pdf->SetFont('DejaVuSans', 'B', '7');
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(54.5, 232.1);
        $pdf->cell(50,3, ': ' . $rfc_proveedor,0, 0, 'L');

    }

    private function set_sellos(Fpdi $pdf): void
    {
        $data = $this->data;
        $x = 15;
        $pdf->SetFont('DejaVuSans', '', '6');
        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetXY($x, 241);
        $pdf->MultiCell(140, 2.6, $data->sello_cfdi, 0);

        $pdf->SetXY($x, 256);
        $pdf->MultiCell(140, 2.6, $data->sello_sat, 0);

        $pdf->SetFont('DejaVuSans', '', '6');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetXY($x, 270);
        $pdf->MultiCell(140, 2.6, $data->complento);
        $pdf->SetAutoPageBreak(true);

    }

    private function set_qrcode(Fpdi $pdf): void
    {
        if ($this->ruta_qr !== '') {
            if (file_exists($this->ruta_qr)) {
                $pdf->Image($this->ruta_qr, 159.5, 243, 29.5, 29.5, 'png');
            }
        }
    }

    private function monto_a_letras(float $monto): string
    {
        $monto = round($monto, 2);

        $izquierda = (int) floor($monto);
        $derecha = (int) round(($monto - $izquierda) * 100);

        if ($derecha === 100) {
            $izquierda++;
            $derecha = 0;
        }

        $formatterES = new NumberFormatter(
            "es-ES",
            NumberFormatter::SPELLOUT
        );

        $letra = $formatterES->format($izquierda) . " pesos ";

        $letra .= str_pad(
                (string)$derecha,
                2,
                '0',
                STR_PAD_LEFT
            ) . "/100 M.N.";

        return mb_strtoupper($letra, 'UTF-8');
    }

    private function mx_currency(float|int|string|null $cantidad): string
    {
        return \gamboamartin\facturacion\models\_importe_pdf::paraFpdi(
            $cantidad,(string)($this->factura['cat_sat_moneda_codigo'] ?? 'MXN'));
    }

}
