# Correo con la versión resuelta por Composer

`python3 pruebas/correo_envio_resuelto/ejecutar.py` requiere los recursos del laboratorio de `correo_envio_seguro`, y `QA_CSD_DEPS` con el vendor candidato. Exige correspondencia exacta entre versión y referencia en el lock y `vendor/composer/installed.json`, conserva hashes de fuentes durante la prueba, y comprueba que cada fase ejecutó la misma versión de PHPMailer.

Repite los 16 contratos originales sin modificar sus condiciones: validación, persistencia atómica, concurrencia, rechazos SMTP, estados inciertos, reconciliación y reintentos por destinatario. Los 32 casos de 6.12.0 y 7.4.1 siguen registrados por separado. No se omiten ni relajan ante una actualización. El resultado no acredita conectividad SMTP de producción ni envíos fiscales reales.

El ejecutor marca explícitamente la fuente resuelta: no monta ni activa los overrides de baselines, incluso si el lock coincide con 7.4.1 o 6.12.0. Por tanto, un vendor distinto no puede quedar validado por ejecutar silenciosamente una copia histórica.
