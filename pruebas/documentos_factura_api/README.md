# Contrato HTTP de documentos y correo de factura

Desde el checkout aislado de cada versión, ejecuta:

```sh
python3 pruebas/documentos_factura_api/ejecutar.py
```

Requiere PHP 8.3 con PDO MySQL, DOM y libxml, MySQL local y Python 3. Inicia procesos de MySQL y PHP en puertos de loopback y usa un directorio desechable. El esquema de sesión, permisos y facturas procede de los datos ficticios de búsqueda. Las tablas de evidencia se crean con el SQL de correo seguro sobre ese esquema desechable.

La batería completa ejecuta esta integración automáticamente. El ejecutor compara el número de peticiones con el registro de esta suite.

La suite ejecuta las rutas HTTP, Bearer, permisos, resolución de recursos, validación de descargas, consulta de destinatarios, preparación nativa y guardia de correo. Comprueba contenido y cabeceras de PDF y XML, rechazo de XML de borrador o con UUID ajeno, limpieza del render, estado de destinatarios y visibilidad. Para correo verifica la ausencia de efectos en GET, el rechazo si faltan datos, la exclusión de un envío por revisar, la respuesta idempotente y una entrega simulada por factura con las dos huellas esperadas. Incluye un reintento seguro de una notificación pendiente y el rechazo de otra preparación pendiente con un XML histórico adicional.

El fixture aplica una restricción de visibilidad de ejemplo y genera un PDF válido de una página y un XML sintético con el elemento de timbre. Emplea dobles de modelos, renderizado y transporte. La suite no valida el PAC, la firma o el XSD, los formatos visuales de cada instalación, las configuraciones de sus grupos reales ni la entrega SMTP. La batería separada de correo resuelto comprueba el SMTP local con los modelos nativos cuando están disponibles los recursos aislados del laboratorio.
