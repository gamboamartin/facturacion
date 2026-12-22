<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DOMDocument;
use DOMXPath;
use finfo;
use gamboamartin\errores\errores;
use gamboamartin\plugins\imagen;
use PDO;

final class _cliente_cif_api
{
    public const TAMANO_PDF = 8 * 1024 * 1024;
    private const HOST = 'siat.sat.gob.mx';
    private const RUTA = '/app/qr/faces/pages/mobile/validadorqr.jsf';
    private const TAMANO_HTML = 1024 * 1024;

    public function __construct(
        private readonly PDO $link,
        private readonly int $grupo,
        private readonly int $usuario,
    ) {
    }

    public function leer(array $archivo): array
    {
        $validacion = new _cliente_validacion_api($this->link, $this->grupo, $this->usuario);
        $validacion->permiso('alta_bd');
        $ruta = self::validar_archivo($archivo);
        $url = $this->obtener_url($ruta);
        $fiscal = self::identidad($this->consultar($url), $url);
        $datos = $this->datos_captura($fiscal);
        $regimenes = $this->regimenes($fiscal['regimenes']);
        if (count($regimenes) === 1 && count($fiscal['regimenes']) === 1) {
            $datos['cat_sat_regimen_fiscal_id'] = $regimenes[0]['id'];
        }
        $respuesta = $validacion->validar_datos('alta', $datos);
        if (count($regimenes) !== 1 || count($fiscal['regimenes']) !== 1) {
            unset($respuesta['datos']['cat_sat_regimen_fiscal_id'],
                $respuesta['valores_predeterminados']->cat_sat_regimen_fiscal_id);
            $respuesta['listo_para_guardar'] = false;
            $respuesta['faltantes'] = array_values(array_unique([...$respuesta['faltantes'], 'cat_sat_regimen_fiscal_id']));
            $respuesta['advertencias'][] = $regimenes
                ? 'Seleccione el régimen fiscal correspondiente.' : 'No se encontró un régimen fiscal en el catálogo.';
        }
        $respuesta['datos'] = (object)$respuesta['datos'];
        return $respuesta + [
            'origen' => 'cif',
            'regimenes_fiscales' => $regimenes,
            'identificacion' => $fiscal['identificacion'],
            'domicilio' => $fiscal['domicilio'],
        ];
    }

    private static function validar_archivo(array $archivo): string
    {
        $estado = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($estado === UPLOAD_ERR_INI_SIZE || $estado === UPLOAD_ERR_FORM_SIZE) {
            throw new _cliente_error_api('La constancia excede el tamaño permitido.', 413, 'ARCHIVO_DEMASIADO_GRANDE');
        }
        $ruta = $archivo['tmp_name'] ?? null;
        if ($estado !== UPLOAD_ERR_OK || !is_string($ruta) || !is_uploaded_file($ruta)) {
            throw new _cliente_error_api('Adjunte el PDF en el campo documento.', 400, 'ARCHIVO_INVALIDO');
        }
        $tamano = filesize($ruta);
        if ($tamano === false || $tamano === 0) {
            throw new _cliente_error_api('No se pudo leer la constancia.', 422, 'PDF_ILEGIBLE');
        }
        if ($tamano > self::TAMANO_PDF) {
            throw new _cliente_error_api('La constancia excede 8 MiB.', 413, 'ARCHIVO_DEMASIADO_GRANDE');
        }
        if ((new finfo(FILEINFO_MIME_TYPE))->file($ruta) !== 'application/pdf'
            || file_get_contents($ruta, false, null, 0, 5) !== '%PDF-') {
            throw new _cliente_error_api('El documento debe ser un PDF.', 415, 'TIPO_ARCHIVO_INVALIDO');
        }
        return $ruta;
    }

    private function obtener_url(string $ruta): string
    {
        if (!function_exists('proc_open') && !function_exists('exec')) {
            throw new _cliente_error_api('El procesamiento de constancias no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        $directorio = sys_get_temp_dir() . '/cif-api-' . bin2hex(random_bytes(16));
        if (!mkdir($directorio, 0700)) {
            throw new _cliente_error_api('El procesamiento de constancias no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        try {
            $this->valida_imagenes($this->procesa_pdf(['-list', $ruta], $directorio));
            $this->procesa_pdf(['-png', $ruta, $directorio . '/imagen'], $directorio);
            return $this->identificar_qr(glob($directorio . '/imagen-*.png') ?: []);
        } finally {
            foreach (glob($directorio . '/*', GLOB_NOSORT) ?: [] as $temporal) {
                unlink($temporal);
            }
            rmdir($directorio);
        }
    }

    private function procesa_pdf(array $opciones, string $directorio): string
    {
        // Mismos límites en los pools de Facturación y de constancias.
        $comando = [
            '/usr/bin/timeout', '-k', '1s', '8s', '/usr/bin/prlimit',
            '--as=402653184', '--cpu=6', '--fsize=8388608', '--',
            '/usr/bin/pdfimages', '-f', '1', '-l', '2', ...$opciones,
        ];
        if (!function_exists('proc_open')) {
            return $this->procesa_pdf_en_pool_cif($comando, $directorio);
        }
        $proceso = proc_open($comando, [
            0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w'],
        ], $pipes, null, ['LANG' => 'C', 'PATH' => '/usr/bin:/bin']);
        if (!is_resource($proceso)) {
            throw new _cliente_error_api('El procesamiento de PDF no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        $salida = stream_get_contents($pipes[1], 16_385);
        fclose($pipes[1]);
        return self::resultado_pdf(proc_close($proceso), $salida);
    }

    private function procesa_pdf_en_pool_cif(array $comando, string $directorio): string
    {
        if (!function_exists('exec') || !function_exists('escapeshellarg')) {
            throw new _cliente_error_api('El procesamiento de PDF no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        $ruta = tempnam($directorio, 'salida-');
        if ($ruta === false) {
            throw new _cliente_error_api('El procesamiento de PDF no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        try {
            $argumentos = implode(' ', array_map(escapeshellarg(...), $comando));
            exec('LANG=C PATH=/usr/bin:/bin ' . $argumentos . ' < /dev/null > ' . escapeshellarg($ruta)
                . ' 2>/dev/null', $sin_salida, $estado);
            $salida = file_get_contents($ruta, false, null, 0, 16_385);
            return self::resultado_pdf($estado, $salida);
        } finally {
            unlink($ruta);
        }
    }

    private static function resultado_pdf(int $estado, string|false $salida): string
    {
        if (in_array($estado, [126,127], true)) {
            throw new _cliente_error_api('El procesamiento de PDF no está disponible.', 503, 'LECTOR_CIF_NO_DISPONIBLE');
        }
        if ($estado !== 0 || $salida === false || strlen($salida) > 16_384) {
            throw new _cliente_error_api('No se pudo leer el PDF dentro de los límites del servicio.', 422, 'PDF_ILEGIBLE');
        }
        return $salida;
    }

    private function valida_imagenes(string $listado): void
    {
        $lineas = preg_split('/\R/', trim($listado)) ?: [];
        $filas = array_slice($lineas, 2);
        if (count($filas) > 20) {
            throw new _cliente_error_api('El PDF contiene demasiadas imágenes.', 422, 'PDF_ILEGIBLE');
        }
        foreach ($filas as $fila) {
            $columnas = preg_split('/\s+/', trim($fila));
            if (count($columnas) < 5 || !ctype_digit($columnas[3]) || !ctype_digit($columnas[4])
                || (float)$columnas[3] * (float)$columnas[4] > 4_000_000) {
                throw new _cliente_error_api('El PDF contiene una imagen fuera de los límites.', 422, 'PDF_ILEGIBLE');
            }
        }
    }

    private function identificar_qr(array $imagenes): string
    {
        $urls = [];
        $encontrado = false;
        $nivel = error_reporting();
        try {
            foreach ($imagenes as $archivo) {
                $texto = (new imagen())->leer_codigo_qr($archivo);
                errores::$error = false;
                if (!is_string($texto) || $texto === '') {
                    continue;
                }
                $encontrado = true;
                $url = self::url_sat($texto);
                if ($url !== null) {
                    $urls[$url] = true;
                }
            }
        } finally {
            error_reporting($nivel);
            errores::$error = false;
        }
        if (count($urls) === 1) {
            return array_key_first($urls);
        }
        $codigo = $encontrado ? 'QR_INVALIDO' : 'QR_NO_ENCONTRADO';
        throw new _cliente_error_api('No se encontró un único QR de validación fiscal del SAT.', 422, $codigo);
    }

    /** Reconstruye la URL autorizada y descarta cualquier destino o parámetro no reconocido. */
    public static function url_sat(string $texto): ?string
    {
        if (strlen($texto) > 512 || preg_match('/[\x00-\x20\x7f]/', $texto)) {
            return null;
        }
        $partes = parse_url($texto);
        if ($partes === false || strcasecmp($partes['scheme'] ?? '', 'https') !== 0
            || strcasecmp($partes['host'] ?? '', self::HOST) !== 0 || ($partes['path'] ?? '') !== self::RUTA
            || array_intersect_key($partes, array_flip(['port', 'user', 'pass', 'fragment']))) {
            return null;
        }
        $parametros = [];
        foreach (explode('&', $partes['query'] ?? '') as $parametro) {
            [$clave, $valor] = array_pad(explode('=', $parametro, 2), 2, '');
            $clave = strtoupper(rawurldecode($clave));
            if (!in_array($clave, ['D1', 'D2', 'D3'], true) || isset($parametros[$clave])) {
                return null;
            }
            $parametros[$clave] = strtoupper(rawurldecode($valor));
        }
        if (($parametros['D1'] ?? '') !== '10' || ($parametros['D2'] ?? '') !== '1'
            || !preg_match('/\A[0-9]{7,15}_[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}\z/uD', $parametros['D3'] ?? '')) {
            return null;
        }
        $query = http_build_query(['D1'=>'10', 'D2'=>'1', 'D3'=>$parametros['D3']], '', '&', PHP_QUERY_RFC3986);
        return 'https://' . self::HOST . self::RUTA . '?' . $query;
    }

    private function consultar(string $url): string
    {
        if (!function_exists('curl_init')) {
            throw new _cliente_error_api('La consulta al SAT no está disponible.', 503, 'CONSULTA_CIF_NO_DISPONIBLE');
        }
        $curl = curl_init($url);
        $html = '';
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_SSL_CIPHER_LIST => 'ECDHE+AESGCM',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $bytes) use (&$html): int {
                if (strlen($html) + strlen($bytes) > self::TAMANO_HTML) {
                    return 0;
                }
                $html .= $bytes;
                return strlen($bytes);
            },
        ]);
        try {
            if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200 || $html === '') {
                throw new _cliente_error_api('El SAT no devolvió una respuesta disponible.', 503, 'CONSULTA_CIF_NO_DISPONIBLE');
            }
            return $html;
        } finally {
            curl_close($curl);
        }
    }

    /** Lee las mismas secciones del validador SAT que usa el cliente nativo y conserva los regímenes repetidos. */
    private static function identidad(string $html, string $url): array
    {
        $dom = new DOMDocument();
        if (!$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new _cliente_error_api('La respuesta fiscal no se pudo interpretar.', 422, 'DATOS_FISCALES_INCOMPLETOS');
        }
        $xp = new DOMXPath($dom);
        $encabezado = $xp->evaluate('string(//ul[@data-role="listview"][1]/li[contains(., "El RFC:")])');
        $rfc = preg_match('/El RFC:\s*([A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3})/u', $encabezado, $m) ? $m[1] : '';
        parse_str((string)parse_url($url, PHP_URL_QUERY), $parametros);
        $esperado = explode('_', $parametros['D3'], 2)[1];
        if ($rfc === '' || $rfc !== $esperado) {
            throw new _cliente_error_api('La respuesta fiscal no coincide con el RFC del QR.', 422, 'RFC_INVALIDO');
        }
        $identificacion = self::filas($xp, 2);
        $domicilio = self::filas($xp, 3);
        $fiscales = self::filas($xp, 4);
        if (!$identificacion) {
            throw new _cliente_error_api('El SAT no devolvió datos de identificación.', 422, 'DATOS_FISCALES_INCOMPLETOS');
        }
        $identidad = self::campos($identificacion, [
            'nombre' => ['nombre', 'nombre_s'],
            'apellido_paterno' => ['apellido_paterno', 'primer_apellido'],
            'apellido_materno' => ['apellido_materno', 'segundo_apellido'],
            'razon_social' => ['denominacion_o_razon_social', 'razon_social'],
            'nombre_comercial' => ['nombre_comercial'],
            'estatus_contribuyente' => ['situacion_del_contribuyente', 'estatus_en_el_padron', 'estatus_del_contribuyente'],
            'fecha_emision' => ['fecha_de_emision'],
        ]);
        return [
            'rfc' => $rfc,
            'identificacion' => $identidad,
            'domicilio' => self::campos($domicilio, [
                'cp' => ['cp', 'codigo_postal'],
                'calle' => ['nombre_de_la_vialidad', 'nombre_de_vialidad'],
                'numero_exterior' => ['numero_exterior'],
                'numero_interior' => ['numero_interior'],
                'colonia' => ['colonia', 'nombre_de_la_colonia'],
                'municipio' => ['municipio_o_delegacion', 'nombre_del_municipio_o_demarcacion_territorial'],
                'estado' => ['entidad_federativa', 'nombre_de_la_entidad_federativa'],
                'pais' => ['pais'],
            ]),
            'regimenes' => array_values(array_unique([...($fiscales['regimen'] ?? []), ...($fiscales['regimen_fiscal'] ?? [])])),
        ];
    }

    private static function filas(DOMXPath $xp, int $indice): array
    {
        $filas = [];
        foreach ($xp->query('//ul[@data-role="listview"][' . $indice . ']//table//tr') as $row) {
            $celdas = $xp->query('./td', $row);
            if ($celdas->length !== 2) {
                continue;
            }
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $celdas->item(0)->textContent);
            $clave = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($ascii ?: '')), '_');
            $valor = trim($celdas->item(1)->textContent);
            if ($clave !== '' && $valor !== '' && mb_strlen($valor) <= 255) {
                $filas[$clave][] = $valor;
            }
        }
        return $filas;
    }

    private static function campos(array $filas, array $permitidos): array
    {
        $resultado = [];
        foreach ($permitidos as $campo => $alias) {
            $valores = array_values(array_unique(array_merge(...array_map(
                static fn(string $nombre): array => $filas[$nombre] ?? [], $alias
            ))));
            if (count($valores) === 1) {
                $resultado[$campo] = $valores[0];
            }
        }
        return $resultado;
    }

    private function datos_captura(array $fiscal): array
    {
        $identificacion = $fiscal['identificacion'];
        $nombre = $identificacion['razon_social'] ?? trim(implode(' ', array_filter([
            $identificacion['nombre'] ?? '', $identificacion['apellido_paterno'] ?? '', $identificacion['apellido_materno'] ?? '',
        ])));
        $datos = array_intersect_key($fiscal['domicilio'], array_flip(['cp', 'calle', 'numero_exterior', 'numero_interior', 'colonia']));
        if ($nombre !== '') {
            $datos['razon_social'] = $nombre;
        }
        $municipio = $this->municipio($fiscal['domicilio']);
        if ($municipio !== null) {
            $datos['dp_municipio_id'] = $municipio;
        }
        return $datos + ['rfc' => $fiscal['rfc']];
    }

    private function municipio(array $domicilio): ?int
    {
        if (!isset($domicilio['cp'], $domicilio['municipio'])) {
            return null;
        }
        $q = $this->link->prepare("SELECT DISTINCT m.id FROM dp_cp cp
            JOIN dp_municipio m ON m.id=cp.dp_municipio_id AND m.status='activo'
            WHERE cp.status='activo' AND cp.descripcion=? AND m.descripcion=? LIMIT 2");
        $q->execute([$domicilio['cp'], $domicilio['municipio']]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        return count($ids) === 1 ? (int)$ids[0] : null;
    }

    private function regimenes(array $regimenes): array
    {
        $q = $this->link->prepare("SELECT id,codigo,descripcion FROM cat_sat_regimen_fiscal
            WHERE status='activo' AND (descripcion=? OR codigo=?) ORDER BY id");
        $resultado = [];
        foreach ($regimenes as $regimen) {
            preg_match('/\A[0-9]{3}(?=\s|[-:]|\z)/D', $regimen, $codigo);
            $q->execute([$regimen, $codigo[0] ?? '']);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $fila['id'] = (int)$fila['id'];
                $resultado[$fila['id']] = $fila;
            }
        }
        return array_values($resultado);
    }
}
