# Descarga masiva: contratos de interfaz

El fixture renderiza el fragmento PHP real con configuración/CSRF ficticios. Chromium ejecuta el JS/CSS real sobre un doble pequeño de la API y lifecycle de DataTables; no sustituye la integración con el DataTables nativo, ORM, ZIP o archivos del servidor.

16 escenarios: FC/NC/CP a1280/390/320 (selección teclado, página/entre páginas, todos filtrados, snapshot último request dibujado, invalidación al consultar/cambiar criterios, límite1000, progreso, ZIP y resultados escapados), ausencia de permiso, sinJS,403, respuestaHTML, ocupado, cancelar y restaurar token de sessionStorage. Fetch/archivos son sintéticos; se bloquean solicitudes externas. Ninguna emisión ni correo.

Desde checkout aislado:

```sh
python3 pruebas/frontend/descarga_masiva/probar_descarga_masiva.py
```

Variables opcionales `NODE_BIN`, `PLAYWRIGHT_MODULE`, `CHROME_PATH`, `CAPTURAS_DESCARGA_MASIVA=/ruta/existente`. Sólo el token ficticio se almacena en sessionStorage. Requiere por separado validación de ACL/backend y render con DataTables real.

El contrato compacto también mide la barra cerrada (máximo90px escritorio y140px móvil), opciones de escritorio máximo230px, apertura nativa con Enter, selección persistente al plegar, selección de filas sin autoabrir, progreso/ZIP visibles con opciones cerradas y errores que despliegan opciones. No desmonta controles ni altera el token.
