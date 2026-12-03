# Motor privado de descargas

La suite ejecuta el motor real y ZIP reales con archivos ficticios bajo una carpeta temporal propia. No carga configuración privada ni modelos fiscales. Verifica alcance por usuario, sesión y módulo; revocación de permisos; nombres seguros; rutas y enlaces simbólicos; modos XML/PDF; procesamiento acotado; límites de tamaño; cancelación; locks; reportes y expiración por inactividad.

Tres procesos PHP terminados durante el resolver verifican el límite de reintentos. Se simula una interrupción después de escribir el ZIP para comprobar que un folio cambiado no deja entradas antiguas ni duplicadas. La limpieza offline cruza sesiones expiradas, pero preserva trabajos activos, ocupados y directorios con archivos desconocidos o enlaces; su planificación no escribe.

El caso de 512 MiB usa un archivo disperso comprimido de ceros: no requiere reservar 512 MiB de memoria PHP. Se elimina al finalizar la fixture. El motor no certifica la validez del XML ni los formatos PDF; esos contratos corresponden al adaptador y sus pruebas separadas.
