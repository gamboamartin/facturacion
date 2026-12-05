# Instalación del control durable de correo

`correo_seguro.php --database NOMBRE` presenta un plan sin DDL. Añadir `--apply` instala las dos tablas operativas verificadas contra el manifiesto y el esquema esperado. No modifica permisos, configuración SMTP, PDF, facturas, notas, pagos ni notificaciones históricas. Una instalación parcial se detiene y requiere revisión; no se afirma que DDL sea reversible mediante rollback SQL.

La aplicación falla de forma cerrada si falta el esquema. Cada destinatario nuevo se registra como `preparado` dentro de la transacción de preparación. Solo `preparado` o `no_enviado` habilitan el inicio del transporte. Antes de cualquier conexión SMTP se conserva `enviando` y su evento fuera de una transacción ajena.

- `no_enviado`: el adaptador acreditó no haber entrado en DATA; se permite reutilizar la misma ALTA.
- `revision_requerida` o `enviando`: resultado incierto; no hay nuevo envío automático ni expiración por tiempo.
- `aceptado`: SMTP devolvió éxito, falta confirmar etapa; se puede reconciliar la etapa sin enviar otra vez.
- `completo`: confirmada la etapa ENVIADO. Una operación posterior puede preparar un reenvío intencional con identidad nueva.

Los estados guardan únicamente identificadores internos, código operativo, código SMTP, fecha y usuario. No guardan contenido, destinatarios, credenciales ni excepciones serializadas. Cada transición agrega un evento, incluso los reintentos inequívocamente anteriores a DATA.

Una ALTA histórica sin evidencia durable puede corresponder a un envío anterior cuyo registro se revirtió. Se bloquea hasta revisión; nunca se rellena automáticamente como “no enviado”. Múltiples pendientes o destinatarios cambiados también requieren revisión.

Para retroceder, suspender primero los envíos y conservar ambas tablas con sus eventos. No borrar, liberar ni modificar estados inciertos para hacer funcionar una versión anterior. La reversa de código requiere revisar previamente los intentos existentes: una versión sin guardia podría reenviar un correo ya entregado. No hay procedimiento automático de conciliación que invente el resultado de SMTP.
