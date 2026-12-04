# Actualización segura de PHPMailer

Facturación requiere `phpmailer/phpmailer:^7.4`; el lockfile fija el parche oficial probado. La rama 6 queda excluida por la restricción de la aplicación. Los diez paquetes Gamboa que declaraban exclusivamente PHPMailer 6 admiten ahora también 7.4 mediante nuevas versiones; su código PHP permanece intacto. Administrador y Documento mantienen su distribución en Satis; los otros ocho conservan GitHub y Packagist.

No se utilizan alias de versiones, excepciones de auditoría ni desactivación del bloqueo de dependencias vulnerables. La actualización debe pasar con las políticas predeterminadas de Composer y auditoría sin alertas:

```sh
composer update -W --no-plugins --no-scripts
composer check-platform-reqs
composer audit --locked --format=json
```

Las versiones antiguas publicadas se conservan inmutables. Nunca se parchea `vendor` para resolver restricciones o aparentar una versión diferente. Una publicación futura requiere resolver de nuevo, comprobar el origen oficial y volver a ejecutar las pruebas pertinentes.

## Comprobaciones

La puerta unitaria se ejecuta desde una copia aislada sin configuración privada:

```sh
python3 pruebas/regresion/ejecutar_phpunit.py
```

La integración SMTP utiliza el código real de PHPMailer, Notificaciones y Errores, un servidor exclusivo de loopback y certificados efímeros confiables. No carga configuración productiva ni transmite correos fuera de la máquina:

```sh
FUENTE_VENDOR=/ruta/al/vendor/probado python3 pruebas/phpmailer_integracion/ejecutar.py
```

Su registro documenta los hashes del release probado. Cubre autenticación, SMTPS/STARTTLS con verificación de certificado, destinatarios y copias, adjuntos XML/PDF y rechazo seguro de errores e inyecciones. Para actualizar el release de referencia, revisar primero las fuentes oficiales y adaptar expresamente los hashes del registro. Esta integración no certifica credenciales ni conectividad de proveedores SMTP productivos.

En el despliegue se conservan las configuraciones SMTP y PDF privadas, los usuarios y todos los permisos existentes, incluidos los de timbrado masivo. Se respaldan aplicación y base de datos antes de activar el candidato. La reversa restaura únicamente código y dependencias de esta operación; no revierte facturas ni permisos mediante una restauración indiscriminada de SQL.
