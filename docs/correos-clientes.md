# Correos para facturación

Desde las acciones de la lista de Clientes, abre **Correo**, o modifica el cliente y utiliza la tarjeta **Correos para facturación**. Agrega una dirección por registro y actívala o desactívala según corresponda. Guardar no envía mensajes.

En **Nuevo cliente**, la sección opcional **Correos para facturación** permite capturar hasta diez destinatarios con **Agregar otro correo** y **Quitar**. El contador resume las direcciones capturadas; los duplicados se rechazan sin distinguir mayúsculas. Al pulsar **Guardar cliente**, el cliente y todos sus correos se guardan en una misma transacción. Si falla un destinatario, no queda un cliente creado a medias. También funciona la captura de una dirección sin JavaScript.

El bloque requiere los mismos permisos de consulta y escritura de correos. Se conservan las altas sin destinatarios, la precarga por CIF y los campos particulares de cada interfaz. No se requieren permisos adicionales ni nuevas tablas.

La fuente sigue siendo `com_email_cte`. No se mezcla con `com_contacto.correo`, cuya validación tiene otro propósito. Facturas, notas de crédito y complementos nuevos toman los correos activos del cliente. Para documentos existentes se conserva la selección de destinatarios y se administra desde **Agregar correos**; un correo maestro inactivo queda excluido de próximos envíos, incluso si el documento conserva su vínculo. Las notificaciones históricas permanecen intactas.

La desactivación se aplica al preparar nuevos envíos. No cancela ni cambia destinatarios de mensajes previamente preparados o solicitados.

Para corregir una dirección, agrega la nueva y desactiva la anterior. No se borra ni reemplaza el registro usado por comprobantes. Se rechazan duplicados del mismo cliente ignorando espacios exteriores y mayúsculas. Las operaciones se serializan por cliente, requieren POST, token de sesión, permiso explícito y pertenencia del correo al cliente.

La captura admite hasta 195 caracteres, compatibles con los campos del catálogo y el código heredado. Los códigos de vínculos documentales nuevos se forman con sus IDs; las etiquetas auxiliares no duplican la dirección ni la truncan. Los folios y códigos de documentos existentes no se modifican.

## Habilitación controlada

No se concede acceso al visitar una pantalla. El catálogo debe registrar `com_cliente:correo` y `com_cliente:guarda_correo_bd`. La migración CLI admite únicamente perfiles explícitos que ya tengan permisos activos para modificar clientes y guardar modificaciones. Nunca reactiva acciones o permisos revocados ni modifica permisos anteriores.

Primero revisa el plan, sustituyendo la base y los IDs reales:

```sh
php tools/migrations/correos_clientes.php --database=BASE --groups=2,6
```

Después de respaldar código y base, aplica con un diario absoluto nuevo en un directorio privado fuera de la web:

```sh
php tools/migrations/correos_clientes.php --database=BASE --groups=2,6 --apply --journal=/directorio-privado/correos-permisos.json
```

El diario identifica exclusivamente filas nuevas. Una reversa debe comprobar que esas filas siguen intactas antes de retirarlas; no debe restaurar una base completa sobre operaciones posteriores. Después de cambiar permisos, inicia una sesión nueva para evitar permisos negativos guardados en la sesión anterior.

Las pruebas de esta función usan direcciones ficticias y no deben enviar SMTP, crear mensajes reales ni invocar servicios PAC.
