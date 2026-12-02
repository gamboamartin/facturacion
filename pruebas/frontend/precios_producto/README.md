# Precios por vigencia: interfaz

Desde una copia aislada del repositorio con vendor de la aplicación:

```sh
python3 pruebas/frontend/precios_producto/probar_precios.py
```

Renderiza la vista PHP real con un controlador ficticio y ejecuta 19 casos Chromium usando Bootstrap/selectpicker existentes. Verifica alcance, cliente buscable, POST explícito y nombres/URL/CSRF, precio cero, fechas inclusivas, campos recuperados tras errores, consulta sin permiso, desactivación explícita con confirmación y CSRF, historial sin edición, escape de textos, no JavaScript y anchos 390/1280. Los POST se interceptan; no conecta SQL, servicios ni PAC. La elegibilidad, solapamientos y prioridades se validan en las pruebas del backend, no se simulan como reglas de negocio de esta interfaz.

Admite QA_VENDOR, NODE_BIN, PLAYWRIGHT_MODULE, CHROME_BIN y QA_SCREENSHOTS.
