<?php

namespace base_movil\v1\src;

use finfo;
use gamboamartin\errores\errores;
use PDO;

/**
 * Servicio genérico de recepción de archivos y evidencias para la base móvil.
 *
 * - Exige sesión JWT activa (app_sesion::valida_token).
 * - Verifica integridad del archivo recibido contra el hash SHA-256 esperado.
 * - Restringe extensiones permitidas y valida el tipo MIME real del contenido.
 * - Persiste el archivo con un identificador único seguro y permisos defensivos.
 */
class app_archivo
{
    private const EXTENSIONES_PERMITIDAS = array('jpg', 'jpeg', 'png', 'webp', 'pdf');

    private const EXTENSION_MIMETYPES = array(
        'jpg' => array('image/jpeg'),
        'jpeg' => array('image/jpeg'),
        'png' => array('image/png'),
        'webp' => array('image/webp'),
        'pdf' => array('application/pdf'),
    );

    private const RUTA_RELATIVA_BASE = 'archivos/base_movil';

    private PDO $link;
    private errores $errores;
    private app_sesion $sesion;

    public function __construct(PDO $link, ?errores $errores = null, ?app_sesion $sesion = null)
    {
        $this->link = $link;
        $this->errores = $errores ?? new errores();
        $this->sesion = $sesion ?? new app_sesion($this->link);
    }

    /**
     * Recibe un archivo vía multipart/form-data ($_FILES['archivo']),
     * valida la sesión JWT, el hash SHA-256 ($_POST['sha256_hash']),
     * la extensión y el MIME real, y lo persiste en el servidor.
     */
    public function sube_archivo(): array
    {
        if (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'POST') {
            return $this->error_http(405, 'Método HTTP no permitido; se requiere POST');
        }

        $claims = $this->sesion->valida_token();
        if (isset($claims['error'])) {
            errores::$error = false;
            return $this->error_http(401, 'Sesión no válida o expirada');
        }

        $usuario_id = (int)($claims['sub'] ?? 0);
        if ($usuario_id <= 0) {
            return $this->error_http(401, 'Sesión no válida o expirada');
        }
        $this->sesion->usuario_para_modelos(usuario_id: $usuario_id);

        if (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
            return $this->error_http(400, 'Error debe enviarse el archivo en el campo "archivo"');
        }

        $archivo = $_FILES['archivo'];
        $codigo_error = $archivo['error'] ?? null;
        if (!is_int($codigo_error) || $codigo_error !== UPLOAD_ERR_OK) {
            return $this->error_http(400, $this->mensaje_error_upload($codigo_error));
        }

        $tmp_name = $archivo['tmp_name'] ?? '';
        if (!is_string($tmp_name) || $tmp_name === '' || !is_file($tmp_name)) {
            return $this->error_http(400, 'Error el archivo temporal no existe o no es válido');
        }

        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp_name)) {
            return $this->error_http(400, 'Error el archivo no corresponde a una carga HTTP válida');
        }

        $hash_recibido_raw = $_POST['sha256_hash'] ?? null;
        if (!is_string($hash_recibido_raw) || trim($hash_recibido_raw) === '') {
            return $this->error_http(400, 'Error el parámetro "sha256_hash" es obligatorio');
        }

        $hash_recibido = strtolower(trim($hash_recibido_raw));
        if (preg_match('/^[a-f0-9]{64}$/', $hash_recibido) !== 1) {
            return $this->error_http(400, 'Error el parámetro "sha256_hash" debe ser un SHA-256 hexadecimal válido');
        }

        $hash_calculado = hash_file('sha256', $tmp_name);
        if (!is_string($hash_calculado) || $hash_calculado === '') {
            return $this->error_http(500, 'Error al calcular el hash SHA-256 del archivo');
        }

        if (!hash_equals($hash_calculado, $hash_recibido)) {
            return $this->error_http(422, 'Error de integridad: el hash SHA-256 del archivo no coincide');
        }

        $nombre_original = $this->sanitiza_nombre_original((string)($archivo['name'] ?? ''));
        if ($nombre_original === '') {
            return $this->error_http(400, 'Error el nombre del archivo no es válido');
        }

        $extension = strtolower(pathinfo($nombre_original, PATHINFO_EXTENSION));
        if (!in_array($extension, self::EXTENSIONES_PERMITIDAS, true)) {
            return $this->error_http(
                400,
                'Error extensión no permitida. Extensiones válidas: ' . implode(', ', self::EXTENSIONES_PERMITIDAS)
            );
        }

        $tamano_bytes = filesize($tmp_name);
        if ($tamano_bytes === false || $tamano_bytes <= 0) {
            return $this->error_http(400, 'Error el archivo está vacío o no se pudo medir su tamaño');
        }

        $mimetype = $this->detecta_mimetype($tmp_name);
        if ($mimetype === '') {
            return $this->error_http(400, 'Error no se pudo determinar el tipo MIME del archivo');
        }

        $mimetypes_permitidos = self::EXTENSION_MIMETYPES[$extension] ?? array();
        if (!in_array($mimetype, $mimetypes_permitidos, true)) {
            return $this->error_http(415, 'Error el tipo de contenido del archivo no corresponde a la extensión');
        }

        $subcarpeta = date('Y') . '/' . date('m');
        $nombre_seguro = $this->genera_nombre_unico($extension);
        $ruta_relativa = self::RUTA_RELATIVA_BASE . '/' . $subcarpeta . '/' . $nombre_seguro;

        $directorio_destino = $this->directorio_raiz_proyecto() . '/' . self::RUTA_RELATIVA_BASE . '/' . $subcarpeta;
        if (!$this->asegura_directorio($directorio_destino)) {
            return $this->error_http(500, 'Error no se pudo crear el directorio de almacenamiento');
        }

        $ruta_absoluta = $directorio_destino . '/' . $nombre_seguro;
        if (!$this->persiste_archivo($tmp_name, $ruta_absoluta)) {
            return $this->error_http(500, 'Error al mover el archivo al almacenamiento del servidor');
        }

        @chmod($ruta_absoluta, 0640);

        return array(
            'exito' => true,
            'archivo' => array(
                'nombre_original' => $nombre_original,
                'ruta_relativa' => $ruta_relativa,
                'sha256_hash' => $hash_calculado,
                'tamano_bytes' => (int)$tamano_bytes,
                'mimetype' => $mimetype,
            ),
        );
    }

    private function sanitiza_nombre_original(string $nombre_raw): string
    {
        $sin_control = preg_replace('/[\x00-\x1F\x7F]/u', '', trim($nombre_raw));
        if (!is_string($sin_control) || $sin_control === '') {
            return '';
        }

        $limpio = basename(str_replace('\\', '/', $sin_control));
        if (in_array($limpio, array('', '.', '..'), true)) {
            return '';
        }

        return $limpio;
    }

    private function genera_nombre_unico(string $extension): string
    {
        return sprintf('%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(16)), $extension);
    }

    private function detecta_mimetype(string $ruta_archivo): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimetype = $finfo->file($ruta_archivo);
        if (!is_string($mimetype)) {
            return '';
        }

        return strtolower(trim($mimetype));
    }

    private function directorio_raiz_proyecto(): string
    {
        return str_replace('\\', '/', dirname(__DIR__, 3));
    }

    private function asegura_directorio(string $directorio): bool
    {
        if (is_dir($directorio)) {
            return true;
        }

        if (mkdir($directorio, 0750, true)) {
            return true;
        }

        return is_dir($directorio);
    }

    private function persiste_archivo(string $origen, string $destino): bool
    {
        if (is_uploaded_file($origen)) {
            return move_uploaded_file($origen, $destino);
        }

        if (PHP_SAPI !== 'cli') {
            return false;
        }

        if (rename($origen, $destino)) {
            return true;
        }

        if (!copy($origen, $destino)) {
            return false;
        }

        @unlink($origen);
        return true;
    }

    private function mensaje_error_upload(mixed $codigo): string
    {
        $mensajes = array(
            UPLOAD_ERR_INI_SIZE => 'Error el archivo excede el tamaño máximo permitido por el servidor',
            UPLOAD_ERR_FORM_SIZE => 'Error el archivo excede el tamaño máximo permitido por el formulario',
            UPLOAD_ERR_PARTIAL => 'Error el archivo se subió de forma incompleta',
            UPLOAD_ERR_NO_FILE => 'Error no se recibió ningún archivo',
            UPLOAD_ERR_NO_TMP_DIR => 'Error falta el directorio temporal en el servidor',
            UPLOAD_ERR_CANT_WRITE => 'Error no se pudo escribir el archivo en disco',
            UPLOAD_ERR_EXTENSION => 'Error una extensión del servidor detuvo la carga del archivo',
        );

        if (is_int($codigo) && isset($mensajes[$codigo])) {
            return $mensajes[$codigo];
        }

        return 'Error desconocido al recibir el archivo';
    }

    /**
     * Error del framework + código HTTP para el router.
     */
    private function error_http(int $http_code, string $mensaje, array $data = array()): array
    {
        $error = $this->errores->error(mensaje: $mensaje, data: $data);
        $error['http_code'] = $http_code;
        return $error;
    }
}
