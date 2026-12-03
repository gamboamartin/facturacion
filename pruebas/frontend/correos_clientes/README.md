# Correos para facturación del cliente

Fixture del PHP real con identidad y direcciones ficticias `example.test`, sin configuración, PDO ni correo saliente. Comprueba vacío, consulta sin escritura, activos/inactivos, error/éxito, HTML escapado, validación email, formularios POST con token y ancho sin desbordamiento a 1280/390/320 px. Las solicitudes distintas al CSS local se bloquean y deben ser cero. No pulsa envío ni prueba persistencia: esa capa requiere el laboratorio de integración.

Desde una copia aislada, con Node/Playwright y Chromium disponibles:

```sh
CHROME_PATH=/opt/google/chrome/chrome /ruta/node pruebas/frontend/correos_clientes/probar_navegador.js
```

`CHROME_PATH` es opcional si el Chromium de Playwright está instalado. `PLAYWRIGHT_MODULE` permite indicar el módulo instalado. `CAPTURAS_CORREOS=/ruta/existente` guarda capturas ficticias para inspección; no se versionan.
