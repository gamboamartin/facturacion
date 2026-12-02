# Captura de notas de crédito y complementos de pago

Desde una copia aislada:

```sh
QA_VENDOR=/ruta/vendor python3 pruebas/frontend/documentos_comerciales/probar_documentos.py
```

Renderiza las vistas y fragmentos PHP reales con controladores ficticios; ejecuta Bootstrap, selectpicker y JavaScript nativo de cada sección. Prueba alta, edición, formularios particulares, permisos de captura, conceptos de NC y las ramas sin pago, vacía y con múltiples pagos/documentos de CP. Los POST explícitos se interceptan y las respuestas AJAX son sintéticas. No consulta SQL, certificados, PAC ni configuración privada, ni crea documentos.

Valida rutas y nombres de los formularios, parámetros ocultos de retorno, controles de solo lectura, edición del monto por documento, selección aislada por pago, teclado, foco y distribución a 1280/390 píxeles. `QA_SCREENSHOTS` permite guardar capturas ficticias; admite `NODE_BIN`, `PLAYWRIGHT_MODULE` y `CHROME_BIN`.

Los rediseños solicitados sustituyen la restricción histórica de modificar exclusivamente CSS. Las suites de contraste conservan sus comprobaciones de colores y selectores; su prueba de vista verifica ahora la integración de la hoja y el contrato de envío. Esta batería de navegador verifica los campos, rutas y controles completos. Los snapshots históricos se mantienen como referencia.
