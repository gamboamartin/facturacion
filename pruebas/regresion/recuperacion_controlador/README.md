# Recuperación: contrato del controlador y despacho

`RecuperacionControladorTest` tiene 16 casos. Ejecutar desde una copia aislada:

```sh
php pruebas/herramientas/vendor/bin/phpunit -c phpunit.xml pruebas/regresion/recuperacion_controlador/RecuperacionControladorTest.php
```

El trait real se ejecuta con PDO/PDOStatement ficticios y servicios de consulta/reinicio sustituidos por dobles. Se comprueban los dos permisos y cláusulas activas, usuario de sesión, POST, CSRF, datos inválidos, intento exacto, confirmación explícita, rechazo genérico de fallos y serialización HTML segura.

`dispatch.php` carga el controlador real sin constructor y usa una base ficticia cuyo timbrado está prohibido. Marcadores GET/POST inválidos deben terminar con JSON de rechazo antes de inicializar modelos fiscales. Se ejecuta en subprocesos aislados para comprobar la rama que termina con `exit`.

Los registros de error sintéticos se dirigen a un archivo temporal privado y se verifican sin secretos antes de eliminarlos. No hay aplicación, configuración privada, BD, SMTP ni PAC. No acredita ACL SQL real ni concurrencia entre conexiones; esas capas corresponden a la integración desechable del guardián.

El caso específico de PAC "sin timbres" no se declara resuelto por estos tests: un rechazo desconocido y sin evidencia inequívoca permanece bloqueado.
