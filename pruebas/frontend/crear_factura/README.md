# Crear factura

Desde una copia aislada:

```sh
QA_VENDOR=/ruta/vendor python3 pruebas/frontend/crear_factura/probar_crear.py
```

La prueba renderiza la vista y los fragmentos PHP reales con un controlador ficticio. Renderiza también `alta.js.php` con la matriz de métodos y formas de pago de la clase nativa del vendor indicado. Chromium ejecuta jQuery, Bootstrap, selectpicker y los scripts reales; los tipos de cambio se simulan y el único POST de alta se intercepta antes de salir del navegador. No carga configuración privada, SQL ni PAC, y no crea comprobantes.

Comprueba la conservación de campos, valores, controles de solo lectura, opciones de plantilla/layout, autollenado, información global, validación de pagos, navegación por teclado y distribución móvil. `NODE_BIN`, `PLAYWRIGHT_MODULE`, `CHROME_BIN` y `QA_SCREENSHOTS` son opcionales para seleccionar herramientas y guardar capturas sintéticas.
