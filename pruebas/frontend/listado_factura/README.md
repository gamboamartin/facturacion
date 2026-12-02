# Lista y acciones de factura

Desde una copia aislada:

```sh
QA_VENDOR=/ruta/vendor python3 pruebas/frontend/listado_factura/probar_listado.py
```

Renderiza la vista PHP real con indicadores sintéticos y ejecuta DataTables, su inicializador nativo y los scripts de la aplicación. El servidor de datos está interceptado: paginación, filtros y respuestas vacías se simulan en el navegador. Las acciones de cada fila proceden de anclas de servidor ficticias; ninguna operación fiscal se envía.

Comprueba permisos por ausencia de acciones, parámetros y destinos originales, redibujado, búsqueda en el diálogo, teclado y foco, confirmación de eliminación, filtros y diseño móvil. Requiere PHP, Node y Playwright; admite `NODE_BIN`, `PLAYWRIGHT_MODULE`, `CHROME_BIN` y `QA_SCREENSHOTS`.
