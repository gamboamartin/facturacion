# Contratos de `gamboa.martin/js_base` v5.3.0

Referencia `6c863300d9b900edb35476650a882f97e613db06`. La migración modifica exclusivamente la distribución hacia Satis; conserva código, API y generación de eventos/selectores históricos.

```sh
FUENTE_VENDOR=/ruta/absoluta/vendor python3 pruebas/js_base_satis/ejecutar.py
```

El vendor es obligatorio. La batería ejecuta 31 contratos PHP, dos escenarios aislados del constructor heredado de `valida` y ocho casos Chromium: **41 casos**. Verifica hashes de siete PHP, seis JavaScript, tres dependencias PHP y jQuery real antes/después; Composer PSR-4 restringido a diez clases. PHP arranca sin INI, solo mbstring, sin BD/configuración privada/red/PAC/sesión persistente. El navegador usa HTML sintético y scripts reales, intercepta AJAX en memoria y bloquea cualquier petición; `selectpicker` es un adaptador observable, no una certificación del plugin Bootstrap Select.

El runner usa Node/Playwright/Chrome instalados en el laboratorio, sin descargarlos. Se admiten `NODE_BIN`, `PLAYWRIGHT_MODULE` y `CHROME_PATH` para sus rutas. Los dumps originales del constructor se conservan privados (0700/0600), nunca se publica configuración ni credenciales.

Límites históricos fijados por lectura antes de ejecutar: URL PHP es una expresión JavaScript parcial; varios parámetros se concatenan sin normalizarlos ni codificarlos. El option por defecto genera el atributo `-1` sin `value`; el generador de selects calcula una guardia de error pero no la incorpora a su salida. Se conservan estas conductas, sin prometer sanitización XSS ni corregir la biblioteca. Los eventos de menú/sección/acción sí se ejecutan con respuestas sintéticas para comprobar URL, opciones, selección, refresco y callback de error.

El constructor `valida` con error global previo termina en la dependencia `validacion`: se acredita el dump original y que no llega al marcador final; un exit cero no se confunde con finalización. Los demás constructores no cargan configuración privada. No se llama al método privado `base::url_base`, que sí requiere configuración real.

Ante fallo se detiene la integración; no adaptar expectativas ni modificar vendor. Esta suite no certifica endpoints reales, todos los assets externos, plugins UI, permisos ni operación fiscal. La identidad del artefacto Satis y la batería completa se validan aparte.
