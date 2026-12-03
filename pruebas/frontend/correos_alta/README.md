# Correos opcionales en alta de cliente

Renderiza el fragmento PHP real dentro de un único formulario sintético. No carga configuración, CIF, PDO, correo ni servicios fiscales. Nueve escenarios Chromium (normal, sin JavaScript y sin permiso en 1280/390/320) verifican formulario único, contrato POST/CSRF, teclado, foco, duplicados sin distinguir mayúsculas, email,195/196 caracteres, máximo10 filas, eliminar/limpiar última fila y ancho. Todas las solicitudes externas se bloquean y deben ser cero.

Desde checkout aislado:

```sh
python3 pruebas/frontend/correos_alta/probar_correos_alta.py
```

Acepta `NODE_BIN`, `PLAYWRIGHT_MODULE` y `CHROME_PATH`. `CAPTURAS_CORREOS_ALTA=/ruta/existente` guarda capturas ficticias. No acredita persistencia ni envío real.
