# Correo de comprobantes: preparación y reintento seguro

Ejecutar desde la raíz con recursos explícitos:

```sh
QA_CSD_ENGINE_ROOT=/ruta/motor-verificado \
QA_CSD_DEPS=/ruta/dependencias-del-lock \
QA_CORREO_PHPMAILER_612=/ruta/fuentes-publicas-phpmailer-6.12.0 \
QA_CORREO_PHPMAILER_741=/ruta/phpmailer-7.4.1/src \
python3 pruebas/correo_envio_seguro/ejecutar.py
```

El recurso 6.12.0 debe contener los archivos de `phpmailer612-pins.json`. Se verifica cada SHA-256 antes del arranque. La versión 7.4.1 utiliza el recurso externo `QA_CORREO_PHPMAILER_741`, cuyos archivos se contrastan con `phpmailer741-pins.json`. No se descarga ni instala nada en este ejecutor.

Cada versión usa un motor MariaDB efímero en tmpfs, socket privado, namespace sin ruta exterior y fakeSMTP exclusivamente en loopback. El certificado local se verifica mediante una CA explícita. No se desactiva la verificación TLS. No se carga configuración privada, PAC, sesiones reales ni datos fiscales. Los XML/PDF y direcciones son ficticios. El servidor SMTP captura datos en memoria y nunca hace relay.

El registro declara 16 casos por versión (32 en total). La prueba falla si faltan o sobran identidades, cambia la versión solicitada, se modifican fuentes durante la ejecución, no se verifica la identidad del motor o su cierre. Los resultados quedan fuera del repositorio en `QA_CORREO_EVIDENCIA` o `/tmp/qa-correo-envio-seguro`.

Cobertura: PDF persistido mediante ORM real y adjuntos MIME; preparación repetida en el mismo segundo; asunto largo completo; validaciones de modelos conservadas; rechazo AUTH y reintento de la misma notificación; concurrencia; transacciones ajenas y savepoints; caída después de DATA; aceptación durable seguida de fallo al registrar etapa; reconciliación sin reenviar; dos destinatarios con éxito parcial; ALTA histórica sin evidencia; múltiples pendientes; cambio de destinatarios.

El contrato efectivo de notificaciones 21.1.0 y 21.1.1 usa SMTPS con autenticación. El adaptador lo conserva, con validación de certificado activa. No activa la columna histórica `smtp_secure`, que esas versiones no consultan, ni incorpora fallback a texto plano.

La prueba de contrato no envía correo real ni demuestra una entrega externa de un comprobante productivo. La revisión operativa debe consultar sus destinatarios, pendientes y archivos antes del despliegue, sin reenviarlo automáticamente.

## Baselines y versión instalada

Los 32 casos históricos permanecen sin cambios: 6.12.0 y 7.4.1 se cargan desde recursos externos de laboratorio fijados por SHA-256, montados en solo lectura. `QA_CORREO_PHPMAILER_741` apunta al directorio `src` de PHPMailer 7.4.1; sus tres archivos principales se verificaron contra el registro oficial previo y los siete archivos PHP tienen pins. Una fuente ausente o distinta bloquea el laboratorio; no se sustituye por la versión instalada.

La suite adicional `correo_envio_resuelto` repite los 16 contratos contra la versión efectiva del lock de la aplicación, sin cambiar los baselines ni sus expectativas. No modifica `vendor`.
