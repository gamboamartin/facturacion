# Editor de factura

Ejecutar desde una copia aislada:

```sh
QA_VENDOR=/ruta/vendor python3 pruebas/frontend/editor_factura/probar_editor.py
```

Renderiza `views/fc_factura/modifica.php` con datos ficticios y sus fragmentos reales. Chromium usa jQuery y selectpicker locales, la vista y los scripts reales. Verifica edición progresiva, modal con teclado, conservación de la captura, producto automático dentro del modal, permisos por ausencia de acciones, aviso de cambios pendientes y distribución de escritorio/móvil. Las solicitudes están interceptadas y no se permiten acciones fiscales.

Requiere PHP, Node y Playwright (`PLAYWRIGHT_MODULE` opcional); `CHROME_BIN` permite indicar Chromium. No carga configuración privada ni conecta SQL o PAC. No sustituye las pruebas del controlador/modelo ni el timbrado.
