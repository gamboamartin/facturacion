# Descripción de partidas

Ejecutar en una copia local aislada con el vendor del candidato:

```sh
python3 pruebas/frontend/descripcion_partida/probar_descripcion.py
```

La prueba ejecuta los scripts completos `fc_factura/modifica.js` y `nueva_partida.js` en Chromium, con jQuery y Bootstrap Select reales del vendor local. Sus 31 casos cubren descripción exacta del producto preseleccionado, conservación de texto manual y montos al iniciar, eventos repetidos del mismo producto, cambio de producto, ausencia de metadata, placeholder y selectores deshabilitados. También comprueba unidad, objeto y configuración de impuesto, precio, predial, aislamiento del encabezado, ausencia de IMask, máscara real y edición de precio, placeholder y precio ausente o inválido sin NaN. Verifica la descripción editada en el payload AJAX de modificación y en FormData del alta independiente.

El HTML y los catálogos son ficticios. Sólo se sustituyen los helpers externos de navegación y operaciones de otras partidas; la máscara se sustituye en los casos históricos y se carga desde el archivo local IMask 6.4.3 en los casos de integración de precio. no se simulan jQuery, selectpicker ni la lógica probada. La solicitud AJAX se captura antes de transportarse y todas las conexiones ajenas se abortan. No carga configuración privada, BD ni PAC. No certifica el render PHP real de los campos ni persistencia SQL; esas capas se verifican por separado.

El agregador descubre automáticamente este ejecutor. Requiere Node y Playwright/Chromium locales; acepta `NODE_BIN`, `PLAYWRIGHT_MODULE`, `CHROME_BIN` y `QA_VENDOR` para utilizar las herramientas y dependencias del laboratorio.
