# Diseño de Facturación 3 de Konsulta

El usuario indicó el 3 de diciembre de 2026 que el diseño de `facturacion3.konsulta.ivitec.mx` debe permanecer como está desplegado, hasta que solicite expresamente un cambio visual. El diseño aprobado es el de esa instalación; no se debe asumir que coincide con el último `main` ni con Aguaban.

Al corregir un error funcional, desplegar únicamente lo necesario. Un pull o una actualización de dependencias no autoriza por sí mismo cambios visuales. Revisar las diferencias de vistas, plantillas, JavaScript, CSS, recursos del tema y formatos PDF antes de actuar; conservar la configuración y los permisos particulares. Si una corrección modifica un controlador que también construye la pantalla, comprobar su efecto visual.

Antes y después del ajuste, contrastar hashes de los archivos que deben conservarse y verificar el funcionamiento pertinente. No reemplazar el diseño por archivos de otra interfaz ni restaurar una base de datos sobre operaciones posteriores. La indicación puede cambiar cuando el usuario pida expresamente un rediseño.

## Regresiones para cambios de timbrado y correo

El protocolo de incidentes y despliegues está en [Regresión de Facturación](../regresion/PROTOCOLO.md). La puerta unitaria incluye el cierre de timbrado y el envío de factura desde la interfaz con el parche de la proyección. Esa prueba requiere GNU Patch. La batería completa incluye el contrato HTTP de las descargas y de correo.

| Flujo | Comprobación |
| --- | --- |
| Timbrado | Tras la aceptación del PAC simulado, factura, nota de crédito y complemento registran `TIMBRADO` mediante `timbra_xml`, después de guardar XML y sello. También se comprueban rechazos, timeout, fallo de persistencia y prevención de duplicados. |
| Correo desde la interfaz | El controlador adquiere la protección desde el modelo ya inicializado, prepara el PDF y la notificación y llega al transporte simulado. Los casos de envío incierto y de envío de una notificación preparada conservan sus protecciones. |
| API de documentos | Las 46 peticiones prueban Bearer, permisos, PDF, XML timbrado, destinatarios y reintentos controlados sobre datos ficticios. |

Para preparar un despliegue, verifica las huellas de la base y del candidato en los procedimientos de [render de documentos](facturacion3-render-api.md) y [correo](facturacion3-correo-api.md) cuando correspondan. Si la proyección activa difiere de la base esperada, revisa y prueba el parche sobre una copia aislada de esa base antes de aplicar el cambio.

## Incidencia SMTP del 3 de diciembre

El error de conexión de correo se reprodujo desde el PHP-FPM exclusivo de esta instalación. El servidor podía conectar con IONOS, pero la política de salida de ese proceso no contemplaba SMTP. La configuración activa utilizaba `smtp.ionos.mx:465` con SSL/TLS; el rechazo se producía antes de autenticar.

La corrección se limita a la política de red de Facturación 3: destinos SMTP del proveedor en el puerto 465, para el usuario de servicio exclusivo, manteniendo las restricciones restantes. Se incluye en el refresco DNS persistente para que una actualización de destinos del PAC no suprima el ajuste. No requiere actualizar PHP, Composer o la interfaz.

Evidencia y respaldo de esta intervención en el servidor: `/srv/fc3-smtp-20261203/`. La configuración de red está fuera de la web, en `/etc/facturacion3/egress.nft`; su refresco se ejecuta mediante `/usr/local/sbin/facturacion3-pac-egress-refresh`. No copiar esas reglas a otras instalaciones sin revisar sus usuarios de servicio y destinos autorizados.

Las comprobaciones de correo deben limitarse a conexión, TLS y autenticación sin transmisión de mensajes, salvo instrucción explícita para enviar. No reenviar facturas pendientes como prueba automática.
