# PHPMailer: integración SMTP aislada

Desde una copia local de pruebas con el vendor candidato:

```sh
FUENTE_VENDOR=/ruta/aislada/vendor \
QA_CORREO_PHPMAILER_741=/ruta/phpmailer-7.4.1/src \
python3 pruebas/phpmailer_integracion/ejecutar.py
```

La suite ejecuta 12 casos registrados mediante PHP y un servidor SMTP real exclusivo de `127.0.0.1`, en un puerto efímero. Genera un certificado TLS de un día, lo confía únicamente al cliente de pruebas y verifica el nombre del servidor; no desactiva la validación del certificado. El servidor captura mensajes ficticios en memoria y carece de relay. Al terminar se cierran sockets/hilos y se eliminan certificados y adjuntos temporales.

Carga sólo PHPMailer, `notificaciones/src/_mail.php` y `errores/src/errores.php` reales, mediante un autoloader limitado. No carga el autoload/configuración de Facturación, no inicia sesiones persistentes, no conecta BD/PAC y no utiliza cuentas SMTP productivas.

Los casos verifican autenticación LOGIN/PLAIN sobre SMTPS/STARTTLS, destinatarios del sobre y encabezados TO/CC/BCC, confidencialidad de BCC, asunto/cuerpo UTF-8 y adjuntos XML/PDF decodificados byte por byte. También prueban errores de autenticación, destinatario, certificado y adjunto; rechazo de STARTTLS indisponible o con datos ajenos antes del túnel; y ausencia de inyección mediante MIME-type/nombre de adjunto.

El wrapper `_mail` tiene un único destinatario TO por mensaje; la prueba con varios TO usa la API real de PHPMailer. `_mail` conserva su elección de SMTPS; el ensayo STARTTLS usa el prefijo `tls://` de Host que PHPMailer admite, sin cambiar configuración ni código productivo.

## Versión y compatibilidad

La fuente queda fijada al [release oficial v7.4.1](https://github.com/PHPMailer/PHPMailer/releases/tag/v7.4.1), commit `4ddb1d8485a4216f8a97beaf185361669c619dc2`. Se verifican los hashes exactos de `PHPMailer.php`, `SMTP.php` y `Exception.php` del registro, además de su constante interna de versión. Un ensayo previo con v7.4.0 detectó que upstream había conservado VERSION=7.3.0; v7.4.1 corrige las constantes. Los 12 casos históricos permanecen sobre este release fijado. La suite adicional `phpmailer_resuelto` repite las mismas condiciones contra el release instalado por Composer, con su registro y hashes propios, sin modificar vendor ni limitar los manifests de aplicación al tag anterior.

El [changelog oficial](https://github.com/PHPMailer/PHPMailer/blob/v7.4.1/changelog.md) documenta que en 7.0 `lang()`, `setLanguage()` y `$language` pasan a estáticos. El wrapper no redefine ni usa esos miembros, ni hereda de PHPMailer. Las APIs que emplea (`isSMTP`, propiedades SMTP, `setFrom`, `addAddress`, `addCC`, `addBCC`, `addAttachment`, `send`) se ejercitan sin adaptaciones.

Acepta `FUENTE_VENDOR` (prioritario), `QA_VENDOR` o, en ausencia de ambos, el vendor del checkout. La ejecución es offline y nunca descarga paquetes; un release futuro requiere revisar la fuente y actualizar explícitamente el registro y sus hashes antes de usarlo.

El resultado se guarda en `pruebas/resultados/phpmailer_integracion.json`, con identidades de casos y hashes de las cinco fuentes reales. Esta prueba acredita compatibilidad local de transporte y MIME; no certifica credenciales, cuotas, DNS, reputación o conectividad de proveedores SMTP productivos.

## Recurso histórico independiente

`QA_CORREO_PHPMAILER_741` apunta al directorio externo `src` del release 7.4.1. El autoloader restringido carga PHPMailer desde allí, mientras el wrapper de notificaciones y errores procede del vendor candidato. Se conservan los tres hashes y las doce expectativas originales; el cliente verifica tanto los hashes como la ruta real de la clase ejecutada. Un recurso ausente, alterado o una clase cargada desde otro lugar bloquea la prueba.

El módulo permite reutilizar `main` con registro, vendor y fuente explícitos para la suite nueva; las condiciones SMTP, TLS y MIME se comparten sin duplicarlas. El modo histórico predeterminado nunca toma automáticamente un release posterior del vendor.
