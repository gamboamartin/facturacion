<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_timbrado_guardia;
use InvalidArgumentException;
use Throwable;

/** Revisión explícita: reutiliza el permiso de timbrado, nunca envía documentos al PAC. */
trait _recuperacion_timbrado
{
    protected function permiso_recuperacion_timbrado(bool $excepcion = false): bool
    {
        $usuario = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$usuario || $usuario <= 0) return false;
        $acciones = $excepcion ? "'lista','timbra_xml','autoriza_reintento'" : "'lista','timbra_xml'";
        $sql = "SELECT COUNT(DISTINCT a.descripcion) FROM adm_usuario u
            INNER JOIN adm_grupo g ON g.id=u.adm_grupo_id
            INNER JOIN adm_accion_grupo ag ON ag.adm_grupo_id=g.id
            INNER JOIN adm_accion a ON a.id=ag.adm_accion_id
            INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo' AND ag.status='activo'
            AND a.status='activo' AND a.seguridad='activo' AND s.status='activo' AND s.descripcion='fc_factura'
            AND a.descripcion IN ($acciones)";
        $q = $this->link->prepare($sql);
        return $q && $q->execute([$usuario]) && (int)$q->fetchColumn() === ($excepcion ? 3 : 2);
    }

    public function configuracion_recuperacion_timbrado(): array
    {
        try {
            if ($this->registro_id <= 0 || !$this->permiso_recuperacion_timbrado()) return [];
            if (!is_string($_SESSION['fc_recuperacion_csrf'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['fc_recuperacion_csrf'])) {
                $_SESSION['fc_recuperacion_csrf'] = bin2hex(random_bytes(32));
            }
            $url = $this->link_factura_timbra_xml;
            if (!is_string($url) || $url === '') return [];
            return ['url' => $url, 'factura_id' => (int)$this->registro_id,
                'csrf' => $_SESSION['fc_recuperacion_csrf'],
                'permite_excepcion' => $this->permiso_recuperacion_timbrado(true)];
        } catch (Throwable) {
            error_log('[facturacion.recuperacion] No se pudo preparar la revisión.');
            return [];
        }
    }

    protected function consultar_intento_recuperacion(int $id): array
    {
        return (new _timbrado_guardia($this->link))->revisar($id);
    }

    protected function reiniciar_intento_recuperacion(int $id, string $intento, int $usuario): array
    {
        return (new _timbrado_guardia($this->link))->reinicializar($id, $intento, $usuario);
    }

    protected function autorizar_excepcion_recuperacion(int $id, string $intento, int $usuario, string $motivo): array
    {
        return (new _timbrado_guardia($this->link))->autorizar_excepcion($id, $intento, $usuario, $motivo);
    }

    /** Acción de autorización independiente. Sólo revisa/autoriza; jamás invoca timbrado. */
    public function autoriza_reintento(bool $header, bool $ws = false): array|\stdClass
    {
        $this->respuesta_recuperacion_timbrado();
    }

    /** Devuelve datos de transporte para poder probar sin exit, red ni configuración privada. */
    protected function procesar_recuperacion_timbrado(array $post, array $server): array
    {
        $operacion = $post['recuperacion_operacion'] ?? null;
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') {
            return ['codigo' => 405, 'respuesta' => ['ok' => false, 'mensaje' => 'La revisión requiere un formulario POST.']];
        }
        try {
            if (!$this->permiso_recuperacion_timbrado()) {
                return ['codigo' => 403, 'respuesta' => ['ok' => false, 'mensaje' => 'No tienes permiso para revisar y timbrar esta factura.']];
            }
            $csrf = $post['csrf'] ?? null;
            if (!is_string($csrf) || !preg_match('/^[a-f0-9]{64}$/D', $csrf)
                || !is_string($_SESSION['fc_recuperacion_csrf'] ?? null)
                || !hash_equals($_SESSION['fc_recuperacion_csrf'], $csrf)) {
                return ['codigo' => 403, 'respuesta' => ['ok' => false, 'mensaje' => 'Actualiza la pantalla para renovar la sesión del formulario.']];
            }
            if (!is_string($operacion) || !in_array($operacion, ['consultar', 'reinicializar', 'autorizar_excepcion'], true)
                || $this->registro_id <= 0) {
                throw new InvalidArgumentException('La operación de revisión no es válida.');
            }
            if ($operacion === 'consultar') {
                $datos = $this->consultar_intento_recuperacion((int)$this->registro_id);
            } else {
                $intento = $post['intento'] ?? null;
                if (!is_string($intento) || !preg_match('/^[a-f0-9]{32}$/D', $intento)
                    || ($post['confirmar'] ?? null) !== '1') {
                    throw new InvalidArgumentException('Actualiza la revisión y confirma la operación del intento mostrado.');
                }
                if ($operacion === 'autorizar_excepcion') {
                    if (!$this->permiso_recuperacion_timbrado(true)) {
                        return ['codigo' => 403, 'respuesta' => ['ok' => false,
                            'mensaje' => 'No tienes el permiso específico para autorizar un nuevo intento excepcional.']];
                    }
                    $motivo = $post['motivo'] ?? null;
                    if (!is_string($motivo) || !mb_check_encoding($motivo, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', $motivo)
                        || mb_strlen(trim($motivo), 'UTF-8') < 20 || mb_strlen(trim($motivo), 'UTF-8') > 400
                        || ($post['aceptar_riesgo'] ?? null) !== '1') {
                        throw new InvalidArgumentException('Escribe un motivo de 20 a 400 caracteres en una sola línea, sin caracteres de control, y acepta expresamente el riesgo de duplicidad.');
                    }
                    $datos = $this->autorizar_excepcion_recuperacion((int)$this->registro_id, $intento,
                        (int)$_SESSION['usuario_id'], trim($motivo));
                } else {
                    $datos = $this->reiniciar_intento_recuperacion((int)$this->registro_id, $intento,
                        (int)$_SESSION['usuario_id']);
                }
            }
            return ['codigo' => 200, 'respuesta' => ['ok' => true, 'datos' => $datos]];
        } catch (InvalidArgumentException $error) {
            return ['codigo' => 422, 'respuesta' => ['ok' => false, 'mensaje' => $error->getMessage()]];
        } catch (Throwable) {
            error_log('[facturacion.recuperacion] Revisión interrumpida; no se habilitó otro envío.');
            return ['codigo' => 409, 'respuesta' => ['ok' => false,
                'mensaje' => 'No se pudo completar la revisión. Actualiza el estado y consulta al responsable antes de volver a timbrar.']];
        }
    }

    private function respuesta_recuperacion_timbrado(): never
    {
        $nivel = ob_get_level();
        ob_start(static fn(string $salida): string => '');
        $r = $this->procesar_recuperacion_timbrado($_POST, $_SERVER);
        while (ob_get_level() > $nivel) ob_end_clean();
        http_response_code($r['codigo']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($r['respuesta'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
