<?php

declare (strict_types=1);
namespace gamboamartin\facturacion\models;

use base\orm\_modelo_parent_sin_codigo;
use gamboamartin\errores\errores;
use gamboamartin\notificaciones\models\{not_emisor, not_mensaje, not_mensaje_etapa, not_receptor, not_rel_mensaje, not_rel_mensaje_etapa};
use gamboamartin\proceso\models\pr_proceso;
use PDO;
use stdClass;
/**
 * Adaptación local de notificaciones 21.1.0: conserva el ORM, sus validaciones y
 * el proceso configurado. Solo sustituye las identidades técnicas temporales.
 * Las etapas del paquete no ofrecen una fábrica inyectable (propiedad privada).
 * No altera asunto, cuerpo, alias recibidos, destinatarios ni reglas de etapas.
 */
final class _correo_notificacion
{
    public static function mensaje(PDO $pdo): not_mensaje
    {
        return new _correo_mensaje($pdo);
    }
    public static function destinatario(PDO $pdo): not_rel_mensaje
    {
        return new _correo_destinatario($pdo);
    }
    public static function etapa(PDO $pdo, bool $destinatario): not_mensaje_etapa|not_rel_mensaje_etapa
    {
        return $destinatario ? new _correo_destinatario_etapa($pdo) : new _correo_mensaje_etapa($pdo);
    }
}
trait _correo_identidad_etapa
{
    private function identidad(): void
    {
        // El nonce al principio sobrevive a columnas antiguas de 200 caracteres.
        $codigo = 'FC-ETAPA-' . bin2hex(random_bytes(16));
        $this->registro['codigo'] = $codigo;
        $this->registro['descripcion'] = $codigo;
    }
}
final class _correo_mensaje_etapa extends not_mensaje_etapa
{
    use _correo_identidad_etapa;
    public function alta_bd(array $keys_integra_ds = ['descripcion']): array|stdClass
    {
        $this->identidad();
        // Incluye validaciones del mensaje/proceso/fecha originales del paquete.
        return parent::alta_bd($keys_integra_ds);
    }
}
final class _correo_destinatario_etapa extends not_rel_mensaje_etapa
{
    use _correo_identidad_etapa;
    public function alta_bd(array $keys_integra_ds = ['descripcion']): array|stdClass
    {
        $this->identidad();
        return parent::alta_bd($keys_integra_ds);
    }
}
final class _correo_mensaje extends not_mensaje
{
    public function alta_bd(array $keys_integra_ds = ['descripcion']): array|stdClass
    {
        $r = $this->validacion->valida_ids(keys: ['not_emisor_id'], registro: $this->registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar emisor', data: $r);
        }
        $r = $this->validacion->valida_existencia_keys(keys: ['asunto'], registro: $this->registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar asunto', data: $r);
        }
        $r = (new not_emisor($this->link))->registro(registro_id: (int) $this->registro['not_emisor_id']);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $r);
        }
        // Se llama explícitamente al mismo alta ORM del padre del paquete;
        // evita únicamente la fábrica privada de etapa con clave truncable.
        $r = _modelo_parent_sin_codigo::alta_bd($keys_integra_ds);
        if (errores::$error) {
            return $r;
        }
        $e = (new pr_proceso($this->link))->inserta_etapa(adm_accion: 'alta_bd', fecha: '', modelo: $this, modelo_etapa: _correo_notificacion::etapa($this->link, false), registro_id: $r->registro_id, valida_existencia_etapa: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar etapa', data: $e);
        }
        return $r;
    }
}
final class _correo_destinatario extends not_rel_mensaje
{
    public function alta_bd(array $keys_integra_ds = ['descripcion']): array|stdClass
    {
        $r = (new not_mensaje($this->link))->registro(registro_id: (int) $this->registro['not_mensaje_id']);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener mensaje', data: $r);
        }
        $r = (new not_receptor($this->link))->registro(registro_id: (int) $this->registro['not_receptor_id']);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $r);
        }
        $r = _modelo_parent_sin_codigo::alta_bd($keys_integra_ds);
        if (errores::$error) {
            return $r;
        }
        $e = (new pr_proceso($this->link))->inserta_etapa(adm_accion: 'alta_bd', fecha: '', modelo: $this, modelo_etapa: _correo_notificacion::etapa($this->link, true), registro_id: $r->registro_id, valida_existencia_etapa: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar etapa', data: $e);
        }
        return $r;
    }
}
