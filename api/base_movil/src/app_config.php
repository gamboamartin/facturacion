<?php
namespace base_movil\v1\src;

use config\generales;
use PDO;

/**
 * Configuración general de la app (Prototipo #6).
 *
 * La app la pide al arrancar, antes del login, así que es PÚBLICA: aquí
 * nunca va nada sensible (credenciales, datos de usuarios, rutas internas).
 *
 * Forma de la respuesta (mismo idioma que el resto del JSON de la app):
 *   {
 *     version: 1,
 *     ttl: 300,                      // segundos que la app la usa sin volver a pedirla
 *     parameters: {
 *       initialScreenId: 'home',      // primera pantalla al abrir la app
 *       requestTimeoutSeconds: 15,    // espera máxima por petición (5 a 120)
 *       offlinePrecache: true,        // descargar pantallas para usar sin conexión
 *       offlineIndicator: true,       // #7: franja de "sin conexión" en todas las pantallas
 *       offlineMessage: '...',        // #7: texto de esa franja
 *       gpsIndicator: true,          // mostrar aviso global si el GPS está apagado
 *       gpsMessage: '...',           // texto del aviso de GPS
 *       locationPermissionIndicator: true, // mostrar aviso de permisos de ubicación
 *       locationPermissionMessage: '...',  // texto del aviso de permisos
 *       pushNotifications: true       // #7: pedir permiso y registrar el dispositivo para notificaciones
 *     }
 *   }
 *
 * La app ignora claves que no conoce y, si un valor es inválido, usa su
 * valor por defecto. Agregar un parámetro = agregarlo aquí y en
 * src/config/appConfig.ts.
 */
class app_config
{
    /** Pantalla inicial. La usa también app_sesion::login para no repetirla. */
    public const PANTALLA_INICIAL = 'home';

    private const VERSION = 1;

    /** Con ttl corto, un cambio aquí llega a la app en máximo ese tiempo. */
    private const TTL = 300;

    private generales $generales;

    public function __construct(PDO $link)
    {
        // El router construye todas las clases con la conexión; esta no la usa.
        $this->generales = new generales();
    }

    public function configuracion_app(): array
    {
        return array(
            'version' => self::VERSION,
            'ttl' => self::TTL,
            'parameters' => array(
                'initialScreenId' => self::PANTALLA_INICIAL,
                'requestTimeoutSeconds' => 15,
                'offlinePrecache' => true,

                // Aviso global de conectividad.
                'offlineIndicator' => true,
                'offlineMessage' => 'Sin conexión, mostrando datos guardados',

                // Aviso global del estado del GPS.
                'gpsIndicator' => true,
                'gpsMessage' => 'El sensor de ubicación (GPS) está apagado. Actívalo en los ajustes rápidos de tu teléfono.',

                // Aviso global de permisos de ubicación.
                'locationPermissionIndicator' => true,
                'locationPermissionMessage' => 'La aplicación requiere permisos de ubicación.',

                // Notificaciones según la configuración del servidor.
                'pushNotifications' => $this->notificaciones_configuradas(),
            ),
        );
    }

    /** true si generales tiene la ruta de la cuenta de servicio. No dice cuál es: la respuesta es pública. */
    private function notificaciones_configuradas(): bool
    {
        $ruta = $this->generales->fcm_cuenta_servicio ?? '';
        return is_string($ruta) && trim($ruta) !== '';
    }
}