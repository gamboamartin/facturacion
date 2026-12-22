<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use finfo;
use InvalidArgumentException;
use RuntimeException;

/** Almacén privado de fotos y videos de lectura. La base conserva sólo la clave opaca. */
final class _aguaban_archivo_medicion
{
    public const MAX_BYTES = _prefactura_evidencia_archivo::MAX_BYTES;
    private const EXTENSIONES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4',
    ];
    private readonly _prefactura_evidencia_archivo $almacen;

    public function __construct(
        string $raiz,
        private readonly int $maxBytes = self::MAX_BYTES,
        private readonly ?Closure $esHttp = null,
        ?Closure $mover = null
    ) {
        $raizWeb = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $base = realpath(dirname(__DIR__));
        $documentRoot = is_string($raizWeb) && $raizWeb !== '' ? realpath($raizWeb) : false;
        foreach ([$base, $documentRoot] as $publico) {
            if ($publico !== false && ($raiz === $publico || str_starts_with($raiz, $publico . '/'))) {
                throw new RuntimeException('El almacén de medición debe quedar fuera del directorio web.', 503);
            }
        }
        if ($maxBytes < 1 || $maxBytes > self::MAX_BYTES) {
            throw new RuntimeException('El límite de carga de medición debe ser de 1 byte a 20 MiB.', 503);
        }
        $this->almacen = new _prefactura_evidencia_archivo($raiz, $esHttp, $mover);
    }

    public static function configurado(): self
    {
        $base = dirname(__DIR__);
        $config = new \config\generales();
        $configurado = getenv('AGUABAN_MEDICION_STORAGE') ?: ($config->path_evidencias_medicion ?? null);
        $predeterminado = '/var/lib/facturacion/' . substr(hash('sha256', $base), 0, 16) . '/medicion';
        $raiz = _prefactura_evidencia_http::directorio($base, $configurado ?? $predeterminado);
        $limite = getenv('AGUABAN_MEDICION_MAX_BYTES');
        $limite = $limite === false ? self::MAX_BYTES : filter_var($limite, FILTER_VALIDATE_INT);
        return new self($raiz, (int)$limite);
    }

    public function validar(array $archivo): array
    {
        if (in_array($archivo['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgumentException('El archivo supera el límite de carga del servidor.', 413);
        }
        if (($archivo['error'] ?? null) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('No se recibió el archivo completo.', 422);
        }
        $ruta = $this->ruta_recibida($archivo['tmp_name'] ?? null);
        $tamano = filesize($ruta);
        if ($tamano === false || $tamano < 1 || $tamano !== ($archivo['size'] ?? null)) {
            throw new InvalidArgumentException('No se pudo confirmar el tamaño de la evidencia.', 422);
        }
        if ($tamano > $this->maxBytes) {
            throw new InvalidArgumentException('El archivo supera el límite de ' . $this->maxBytes . ' bytes para medición.', 413);
        }
        return $this->validar_formato($archivo, $ruta, $tamano);
    }

    private function ruta_recibida(mixed $ruta): string
    {
        if (!is_string($ruta) || !($this->esHttp ?? is_uploaded_file(...))($ruta) || !is_file($ruta) || is_link($ruta)) {
            throw new InvalidArgumentException('Selecciona un archivo recibido por el formulario.', 422);
        }
        return $ruta;
    }

    private function validar_formato(array $archivo, string $ruta, int $tamano): array
    {
        $nombre = _prefactura_evidencia_archivo::nombre($archivo['name'] ?? null);
        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
        $extensionEsperada = self::EXTENSIONES[$mime] ?? null;
        if ($extensionEsperada === null || ($extension === 'jpeg' ? 'jpg' : $extension) !== $extensionEsperada) {
            throw new InvalidArgumentException('Selecciona una foto JPG, PNG o WebP, o un video MP4 válido.', 415);
        }
        if ($extension !== 'mp4') {
            return $this->almacen->validar($archivo);
        }
        if (!$this->es_contenedor_mp4($ruta, $tamano)) {
            throw new InvalidArgumentException('El video MP4 no está completo o no es compatible.', 415);
        }
        return ['nombre_original' => $nombre, 'extension' => $extension, 'mime' => $mime, 'tamano' => $tamano,
            'sha256' => hash_file('sha256', $ruta), 'tmp_name' => $ruta];
    }

    private function es_contenedor_mp4(string $ruta, int $tamano): bool
    {
        $archivo = fopen($ruta, 'rb');
        if ($archivo === false) {
            return false;
        }
        $bloques = [];
        try {
            $posicion = 0;
            while ($posicion < $tamano && count($bloques) < 128) {
                $bloque = $this->cabecera_mp4($archivo, $posicion, $tamano);
                if ($bloque === null) {
                    return false;
                }
                $bloques[] = $bloque['tipo'];
                $posicion += $bloque['tamano'];
            }
            return $posicion === $tamano && ($bloques[0] ?? '') === 'ftyp'
                && in_array('moov', $bloques, true) && in_array('mdat', $bloques, true);
        } finally {
            fclose($archivo);
        }
    }

    private function cabecera_mp4(mixed $archivo, int $posicion, int $limite): ?array
    {
        if ($limite - $posicion < 8 || fseek($archivo, $posicion) !== 0) {
            return null;
        }
        $bytes = fread($archivo, 8);
        if ($bytes === false || strlen($bytes) !== 8) {
            return null;
        }
        $datos = unpack('Ntamano/a4tipo', $bytes);
        if ($datos['tamano'] === 1) {
            return $this->cabecera_mp4_extensa($archivo, $datos, $limite - $posicion);
        }
        if ($datos['tamano'] === 0) {
            $datos['tamano'] = $limite - $posicion;
        }
        return $datos['tamano'] >= 8 && $datos['tamano'] <= $limite - $posicion ? $datos : null;
    }

    private function cabecera_mp4_extensa(mixed $archivo, array $datos, int $restante): ?array
    {
        $bytes = fread($archivo, 8);
        if ($bytes === false || strlen($bytes) !== 8) {
            return null;
        }
        $extenso = unpack('Nalto/Nbajo', $bytes);
        if ($extenso['alto'] !== 0 || $extenso['bajo'] < 16 || $extenso['bajo'] > $restante) {
            return null;
        }
        return ['tipo' => $datos['tipo'], 'tamano' => $extenso['bajo']];
    }

    public function guardar(array $validado): string
    {
        return $this->almacen->guardar($validado);
    }

    public function compensar(string $clave): void
    {
        $this->almacen->compensar($clave);
    }

    public static function nombre(array $fila): string
    {
        try {
            $original = _prefactura_evidencia_archivo::nombre($fila['nombre_original'] ?? null);
            $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if (($extension === 'jpeg' ? 'jpg' : $extension) === (self::EXTENSIONES[$fila['mimetype']] ?? null)) {
                return $original;
            }
        } catch (InvalidArgumentException) {
            // Los registros históricos no necesariamente guardaron el nombre original.
        }
        return 'Evidencia-' . (int)$fila['id'] . '.' . (self::EXTENSIONES[$fila['mimetype']] ?? 'archivo');
    }

    public function obtener(array $fila, bool $comprobarHuella = true): array
    {
        $mime = $fila['mimetype'];
        $clave = (string)$fila['ruta_almacenamiento'];
        if (!isset(self::EXTENSIONES[$mime]) || !preg_match('/^medicion:([0-9a-f]{64})\z/D', $clave, $partes)) {
            throw new RuntimeException('El archivo histórico no está disponible en el almacén privado.', 404);
        }
        try {
            $ruta = $this->almacen->ruta($partes[1]);
        } catch (RuntimeException) {
            throw new RuntimeException('El archivo de evidencia no está disponible.', 404);
        }
        return $this->datos_confirmados($fila, $ruta, $comprobarHuella);
    }

    private function datos_confirmados(array $fila, string $ruta, bool $comprobarHuella): array
    {
        $tamano = (int)$fila['tamano_bytes'];
        $huella = (string)$fila['sha256_hash'];
        if ($tamano < 1 || $tamano > self::MAX_BYTES || filesize($ruta) !== $tamano) {
            throw new RuntimeException('No se pudo confirmar la integridad de la evidencia.', 409);
        }
        if ($comprobarHuella && !hash_equals($huella, (string)hash_file('sha256', $ruta))) {
            throw new RuntimeException('No se pudo confirmar la integridad de la evidencia.', 409);
        }
        return ['ruta' => $ruta, 'mime' => $fila['mimetype'], 'nombre' => self::nombre($fila),
            'tamano' => $tamano, 'sha256' => $huella];
    }
}
