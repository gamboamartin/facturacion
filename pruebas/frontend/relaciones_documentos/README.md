# Relaciones, correos y adjuntos de comprobantes

```sh
QA_VENDOR=/ruta/vendor python3 pruebas/frontend/relaciones_documentos/probar_relaciones.py
```

Ejecutar desde una copia aislada. Se renderizan las nueve vistas reales con los mismos controladores ficticios que sus versiones históricas del commit `eb907309396b97c48193a9a9c96f314b35c6329d`. Los archivos históricos están completos, con hashes verificados, para no depender de `.git` o red al repetir la prueba.

La comparación cubre nombres, valores, tipos, campos deshabilitados/de solo lectura, formularios, rutas, parámetros de retorno, selección, montos y alias enviados a `tr_relacion`. Este método del fixture reproduce sus celdas y registra los argumentos; no ejecuta ORM. La nueva validación puede deshabilitar un botón de envío vacío o ambiguo, pero no cambiar los controles de negocio ni sus valores.

Chromium ejecuta Bootstrap/selectpicker, el JavaScript existente de relaciones de NC y el nuevo comportamiento compartido. Las solicitudes POST explícitas se interceptan antes de salir del navegador. No hay SQL, PAC, envíos de correo ni cargas de archivo reales. Se prueban también ramas sin candidatos, documentos mixtos, montos editables, teclado y diseño móvil; `QA_SCREENSHOTS` guarda capturas ficticias. Admite `NODE_BIN`, `PLAYWRIGHT_MODULE` y `CHROME_BIN`.

Los 45 casos verifican también que candidatos y vínculos guardados se presenten en bloques separados, con encabezados acordes a sus celdas y sin controles de selección o monto en los vínculos guardados. No se eliminan duplicados en la presentación: la elegibilidad corresponde al controlador.
