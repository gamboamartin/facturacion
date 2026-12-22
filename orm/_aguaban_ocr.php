<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Reconoce una foto sin registrar ni validar la lectura de Medición. */
final class _aguaban_ocr
{
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
    }

    public static function opciones(): array
    {
        return ['habilitado' => self::bandera('AGUABAN_OCR_ENABLED', false),
            'max_bytes' => self::entero('AGUABAN_OCR_MAX_BYTES', 2097152, 1024, 6291456),
            'revision_ia' => self::bandera('AGUABAN_OCR_REVIEW_ENABLED', false)];
    }

    public function reconocer(int $punto, int $medidor, array $archivo): array
    {
        $acceso = new _aguaban_medicion_acceso($this->link, $this->usuario);
        $alcance = $acceso->punto($punto, 'registrar_lectura');
        if (!self::opciones()['habilitado']) {
            throw new RuntimeException('El lector de fotos está desactivado. Puedes capturar la lectura manualmente.', 503);
        }
        if ($alcance['status'] !== 'activo' || $alcance['tipo_punto'] === 'cisterna') {
            throw new RuntimeException('Selecciona un punto con un medidor activo para leer la foto.', 409);
        }
        $formato = $this->medidor($punto, $medidor);
        [$ruta, $mime] = self::foto_recibida($archivo);
        $opciones = self::opciones();
        $digitos = (int)$formato['digitos'];
        $decimales = (int)$formato['decimales'];
        $openai = $opciones['revision_ia'] && getenv('AGUABAN_OCR_REVIEW_PROVIDER') === 'openai';
        $resultado = self::procesar($ruta, $mime, $opciones['revision_ia'] && !$openai);
        if ($openai) {
            return self::contrastar_openai($resultado, _aguaban_ocr_openai::leer($ruta, $digitos, $decimales),
                $digitos, $decimales, self::umbral('AGUABAN_OCR_UMBRAL', 0.85),
                self::bandera('AGUABAN_OCR_COINCIDENCIA_OBLIGATORIA', true),
                self::umbral('AGUABAN_OCR_OPENAI_PREFERIR_OCR_DESDE', 0.97));
        }
        return self::sugerir($resultado, $digitos, $decimales,
            $opciones['revision_ia'], self::umbral('AGUABAN_OCR_UMBRAL', 0.85),
            self::umbral('AGUABAN_OCR_UMBRAL_REVISION', 0.75),
            self::bandera('AGUABAN_OCR_COINCIDENCIA_OBLIGATORIA', true));
    }

    private function medidor(int $punto, int $medidor): array
    {
        $consulta = $this->link->prepare("SELECT digitos,decimales FROM aguaban_medidor
            WHERE id=? AND aguaban_punto_medicion_id=? AND status='activo'
            AND LOWER(TRIM(propietario)) IN ('aguaban','cliente')");
        $consulta->execute([$medidor, $punto]);
        $equipo = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$equipo) {
            throw new RuntimeException('El medidor no está activo o no pertenece al punto seleccionado.', 404);
        }
        if (!self::formato_valido((int)$equipo['digitos'], (int)$equipo['decimales'])) {
            throw new RuntimeException('Configura el total de dígitos del visor y sus decimales antes de usar OCR.', 409);
        }
        return $equipo;
    }

    private static function foto_recibida(array $archivo): array
    {
        $ruta = $archivo['tmp_name'] ?? null;
        if (in_array($archivo['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgumentException('La foto supera el límite de carga.', 413);
        }
        if (($archivo['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($ruta) || !is_uploaded_file($ruta)) {
            throw new InvalidArgumentException('Selecciona una foto para sugerir la lectura.', 422);
        }
        $peso = filesize($ruta);
        if ($peso === false || $peso < 1 || $peso > self::opciones()['max_bytes']) {
            throw new InvalidArgumentException('La foto supera el tamaño admitido por el lector.', 413);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if (!in_array($mime, self::MIMES, true)) {
            throw new InvalidArgumentException('El lector admite fotos JPG, PNG o WebP.', 415);
        }
        return [$ruta, $mime];
    }

    private static function procesar(string $ruta, string $mime, bool $revisar): array
    {
        $socket = getenv('AGUABAN_OCR_SOCKET') ?: '/run/aguaban-ocr/ocr.sock';
        if (!preg_match('#\A/(?:[a-zA-Z0-9_.-]+/)+[a-zA-Z0-9_.-]+\.sock\z#D', $socket)
            || realpath(dirname($socket)) !== dirname($socket) || is_link($socket)) {
            throw new RuntimeException('El lector de fotos no está configurado. Puedes capturar manualmente.', 503);
        }
        $imagen = file_get_contents($ruta);
        if (!is_string($imagen) || $imagen === '') {
            throw new InvalidArgumentException('No se pudo abrir la foto recibida.', 422);
        }
        $curl = curl_init('http://localhost/v1/lectura');
        $cuerpo = '';
        curl_setopt_array($curl, [
            CURLOPT_UNIX_SOCKET_PATH => $socket,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => 750,
            CURLOPT_TIMEOUT_MS => self::entero('AGUABAN_OCR_TIMEOUT_MS', 4500, 750, 15000),
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $imagen,
            CURLOPT_HTTPHEADER => ['Content-Type: '.$mime, 'X-OCR-Review: '.($revisar ? '1' : '0')],
            CURLOPT_WRITEFUNCTION => static function ($manejador, string $fragmento) use (&$cuerpo): int {
                if (strlen($cuerpo) + strlen($fragmento) > 8192) {
                    return 0;
                }
                $cuerpo .= $fragmento;
                return strlen($fragmento);
            },
        ]);
        try {
            $ok = curl_exec($curl);
            $codigo = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($curl);
        }
        return self::respuesta_servicio($ok, $codigo, $cuerpo);
    }

    private static function respuesta_servicio(bool $ok, int $codigo, string $cuerpo): array
    {
        if ($ok && in_array($codigo, [400, 413, 415, 422], true)) {
            throw new InvalidArgumentException('No se pudo procesar la foto. Prueba con un recorte más claro del visor.', $codigo);
        }
        $respuesta = json_decode($cuerpo, true, 8);
        if (!$ok || $codigo !== 200 || !is_array($respuesta) || !is_array($respuesta['candidatos'] ?? null)) {
            throw new RuntimeException('El lector está ocupado o no está disponible. Puedes capturar manualmente.', 503);
        }
        return $respuesta;
    }

    public static function sugerir(array $resultado, int $digitos, int $decimales, bool $revisar,
        float $umbral, float $umbralRevision, bool $obligatoria): array
    {
        $candidatos = self::candidatos($resultado['candidatos'] ?? [], $digitos, $decimales, $revisar);
        $principal = self::candidato_fiable($candidatos['principal'] ?? null, $umbral);
        $revision = self::candidato_fiable($candidatos['revision'] ?? null, $umbralRevision);
        $estado = self::estado($principal, $revision, $revisar, $obligatoria, $candidatos);
        return [
            'estado' => $estado,
            'lectura' => in_array($estado, ['sugerida', 'coincide'], true) ? $principal : null,
            'revision_ia' => $revisar,
            'candidatos' => array_values($candidatos),
        ];
    }

    public static function contrastar_openai(array $resultado, ?string $respuesta, int $digitos, int $decimales,
        float $umbral, bool $obligatoria, float $preferirOcrDesde): array
    {
        $candidatos = self::candidatos($resultado['candidatos'] ?? [], $digitos, $decimales, false);
        $principal = $candidatos['principal'] ?? null;
        $ocr = self::candidato_fiable($principal, $umbral);
        $revision = $respuesta === null ? null : self::normalizar($respuesta, $digitos, $decimales);
        [$estado, $lectura] = self::decidir_revision_openai($principal, $ocr, $revision, $obligatoria, $preferirOcrDesde);
        if ($revision !== null) {
            $candidatos['revision'] = ['origen' => 'revision', 'texto' => $respuesta, 'lectura' => $revision];
        }
        return ['estado' => $estado, 'lectura' => $lectura, 'revision_ia' => true,
            'proveedor_revision' => 'openai', 'candidatos' => array_values($candidatos)];
    }

    private static function decidir_revision_openai(?array $principal, ?string $ocr, ?string $revision,
        bool $obligatoria, float $preferirOcrDesde): array
    {
        if ($revision === null) {
            return [self::estado($ocr, null, true, $obligatoria, $principal === null ? [] : [$principal]),
                $obligatoria ? null : $ocr];
        }
        if ($ocr === $revision) {
            return ['coincide', $ocr];
        }
        if (($principal['lectura'] ?? null) === null || $principal['lectura'] === $revision) {
            return ['revisar', null];
        }
        $sugerencia = self::candidato_fiable($principal, $preferirOcrDesde) ?? $revision;
        return ['discrepancia', $sugerencia];
    }

    private static function candidatos(array $entradas, int $digitos, int $decimales, bool $revisar): array
    {
        $candidatos = [];
        foreach (array_slice($entradas, 0, 8) as $entrada) {
            $fila = self::presentar_candidato($entrada, $digitos, $decimales, $revisar);
            if ($fila !== null && $fila['confianza'] >= ($candidatos[$fila['origen']]['confianza'] ?? -1)) {
                $candidatos[$fila['origen']] = $fila;
            }
        }
        return $candidatos;
    }

    private static function presentar_candidato(mixed $entrada, int $digitos, int $decimales, bool $revisar): ?array
    {
        if (!is_array($entrada) || !in_array($entrada['origen'] ?? null, $revisar ? ['principal', 'revision'] : ['principal'], true)) {
            return null;
        }
        $texto = $entrada['texto'] ?? null;
        $confianza = $entrada['confianza'] ?? null;
        if (!is_string($texto) || strlen($texto) > 48 || trim($texto) === ''
            || !self::confianza_valida($confianza)) {
            return null;
        }
        return ['origen' => $entrada['origen'], 'texto' => trim($texto), 'confianza' => $confianza,
            'lectura' => self::normalizar($texto, $digitos, $decimales)];
    }

    private static function confianza_valida(mixed $valor): bool
    {
        return (is_float($valor) || is_int($valor)) && is_finite($valor) && $valor >= 0 && $valor <= 1;
    }

    private static function candidato_fiable(?array $fila, float $umbral): ?string
    {
        return ($fila['confianza'] ?? -1) >= $umbral ? ($fila['lectura'] ?? null) : null;
    }

    private static function estado(?string $principal, ?string $revision, bool $revisar, bool $obligatoria, array $candidatos): string
    {
        if ($principal === null) {
            return $candidatos === [] ? 'ilegible' : 'revisar';
        }
        if (!$revisar) {
            return 'sugerida';
        }
        if ($revision !== null) {
            return $principal === $revision ? 'coincide' : 'revisar';
        }
        $alternativa = $candidatos['revision']['lectura'] ?? null;
        return $obligatoria || ($alternativa !== null && $alternativa !== $principal) ? 'revisar' : 'sugerida';
    }

    private static function formato_valido(int $digitos, int $decimales): bool
    {
        return $decimales >= 0 && $decimales <= 3 && $digitos > $decimales && ($digitos - $decimales) <= 9;
    }

    public static function normalizar(string $texto, int $digitos, int $decimales): ?string
    {
        $texto = trim($texto);
        if (!self::formato_valido($digitos, $decimales)
            || !preg_match('/\A([0-9]+)(?:[.,]([0-9]+))?\z/D', $texto, $partes)) {
            return null;
        }
        $fraccion = $partes[2] ?? '';
        if ($fraccion !== '') {
            return strlen($partes[1]) === ($digitos - $decimales) && strlen($fraccion) === $decimales
                ? $partes[1].'.'.$fraccion : null;
        }
        if (strlen($texto) !== $digitos) {
            return null;
        }
        return $decimales === 0 ? $texto : substr($texto, 0, -$decimales).'.'.substr($texto, -$decimales);
    }

    private static function bandera(string $nombre, bool $defecto): bool
    {
        $valor = getenv($nombre);
        return $valor === false ? $defecto : (filter_var($valor, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $defecto);
    }

    private static function entero(string $nombre, int $defecto, int $min, int $max): int
    {
        $valor = filter_var(getenv($nombre), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $valor === false ? $defecto : $valor;
    }

    private static function umbral(string $nombre, float $defecto): float
    {
        $valor = filter_var(getenv($nombre), FILTER_VALIDATE_FLOAT);
        return $valor !== false && $valor >= 0 && $valor <= 1 ? $valor : $defecto;
    }
}
