# Verificación de runtime de Facturación 3

El servicio `facturacion3-php.service` ejecuta PHP-FPM con `opcache.validate_timestamps=0`.
Después de publicar código PHP o reemplazar `vendor`, el despliegue debe invalidar su
OPcache mediante FastCGI o reiniciar este servicio y esperar una respuesta HTTP 200.
La comprobación de archivos en disco o el acceso al login no acredita la vista nueva:
verificar también el HTML renderizado por FPM para alta y modificación.

El inicializador histórico de tablas de `template_1` se llama
`assets/js/datatables_init.js.php`, pero contiene únicamente JavaScript. La lista
permitida de Nginx necesita esta ubicación exacta dentro del virtual host:

```nginx
location = /vendor/gamboa.martin/template_1/assets/js/datatables_init.js.php {
    types { }
    default_type application/javascript;
    try_files $uri =404;
}
```

Comprobar que el archivo instalado no contiene etiquetas PHP antes de habilitar
su entrega estática. Conservar el bloqueo general de PHP fuera de `index.php`.
Ejecutar `nginx -t` antes de recargar y comprobar HTTP 200 con tipo
`application/javascript` en ese recurso. No abrir el directorio `vendor` completo.

El catálogo depende de este inicializador; un 404 deja la tabla sin iniciar aunque
`com_producto/get_data` entregue registros correctamente. Las configuraciones de
producto se navegan con los botones hijos que genera el controlador conforme a ACL.
No reconstruir enlaces ni conceder permisos para corregir una omisión de la vista.

La política CSP de Facturación 3 permite scripts del mismo origen. La biblioteca
IMask 6.4.3 se entrega desde `js/lib/imask-6.4.3.min.js`, con licencia MIT y SRI,
antes de los scripts del formulario en `templates/principal.php`. No depender del
CDN para inicializar campos de partidas: si IMask no existe, la máscara debe
omitirse sin interrumpir los eventos que cargan los datos del producto.
