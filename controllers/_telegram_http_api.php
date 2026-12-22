<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_telegram_sesion_api;
use gamboamartin\facturacion\models\_telegram_usuarios_api;
use gamboamartin\facturacion\models\_telegram_vinculos_api;
use PDO;

final class _telegram_http_api
{
    public static function ruta(string $ruta): ?array
    {
        return match (true) {
            $ruta === '/api/v1/telegram/usuarios' => ['usuarios',null,['GET']],
            preg_match('#\A/api/v1/telegram/usuarios/([1-9][0-9]{0,19})/permisos\z#D',$ruta,$m) === 1
                => ['permisos',$m[1],['GET']],
            preg_match('#\A/api/v1/telegram/vinculos/([1-9][0-9]{0,19})\z#D',$ruta,$m) === 1
                => ['vinculos',$m[1],['GET','PUT','DELETE']],
            preg_match('#\A/api/v1/telegram/vinculos/([a-f0-9]{32})/sesiones\z#D',$ruta,$m) === 1
                => ['sesiones',$m[1],['POST']],
            default => null,
        };
    }

    /** Lista cerrada de recursos para las sesiones delegadas. El enrutador y la ACL nativa hacen la validación final. */
    public static function negocio(string $ruta,string $metodo,bool $confirmado): ?string
    {
        if (!in_array($metodo,['GET','POST','PATCH','PUT','DELETE'],true)) {
            return null;
        }
        if (preg_match('#\A/api/v1/(clientes|productos)(?:/[A-Za-z0-9_:%-]+){0,4}\z#D',$ruta,$m)) {
            return $m[1];
        }
        if ($metodo === 'GET' && in_array($ruta,['/api/facturas','/api/v1/motivos-cancelacion'],true)) {
            return 'facturas';
        }
        if ($metodo === 'GET' && preg_match('#\A/api/v1/(timbrados/TIM-[1-9][0-9]*-[a-f0-9]{32}|cancelaciones/CAN-[a-f0-9]{32}(?:/acuse)?)\z#D',$ruta)) {
            return 'facturas';
        }
        if (preg_match('#\A/api/v1/facturas/(validar|capacidades|configuracion|catalogos/[a-z-]+|[1-9][0-9]*/(?:resumen|prevalidar|vista-previa|recalcular|partidas/validar|cancelaciones/validar|sustituciones/validar|historial|aprobacion))\z#D',$ruta)) {
            return $metodo === 'GET' || ($metodo === 'POST' && $confirmado) ? 'facturas' : null;
        }
        if (preg_match('#\A/api/v1/facturas(?:/[1-9][0-9]*(?:/(?:partidas|relaciones)(?:/[1-9][0-9]*)?|/(?:pdf|xml|correos|timbrados|cancelaciones|duplicar))?)?\z#D',$ruta)) {
            return $metodo === 'GET' || $confirmado ? 'facturas' : null;
        }
        return null;
    }

    public function __construct(private readonly PDO $link,private readonly int $integrador,private readonly int $grupo)
    {
    }

    public function atiende(string $metodo,string $recurso,?string $id,array $datos,array $cabeceras): array
    {
        $sesiones = new _telegram_sesion_api($this->link);
        $sesiones->exigeIntegrador($this->grupo);
        $interfaz = $sesiones->interfaz();
        $usuarios = new _telegram_usuarios_api($this->link,$this->integrador,$interfaz);
        if ($recurso === 'usuarios') {
            return [200,$usuarios->buscar($datos)];
        }
        if ($recurso === 'permisos') {
            $usuario = filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($datos !== [] || $usuario === false) {
                throw new _cliente_error_api('La consulta requiere un ID interno válido.',400,'SOLICITUD_INVALIDA');
            }
            return [200,$usuarios->permisos($usuario)];
        }
        if ($recurso === 'sesiones') {
            return [201,$sesiones->emite($id,$datos,$this->integrador,$this->grupo,$interfaz)];
        }
        $vinculos = new _telegram_vinculos_api($this->link,$this->integrador,$interfaz);
        $id = _telegram_sesion_api::decimal($id);
        return match ($metodo) {
            'GET' => [200,$vinculos->consulta($id)],
            'PUT' => [200,$vinculos->put($id,$datos,$cabeceras['HTTP_IF_MATCH'] ?? null,
                $cabeceras['HTTP_IF_NONE_MATCH'] ?? null,$cabeceras['HTTP_IDEMPOTENCY_KEY'] ?? null)],
            'DELETE' => [200,$vinculos->delete($id,$cabeceras['HTTP_IF_MATCH'] ?? null,
                $cabeceras['HTTP_IDEMPOTENCY_KEY'] ?? null)],
        };
    }
}
