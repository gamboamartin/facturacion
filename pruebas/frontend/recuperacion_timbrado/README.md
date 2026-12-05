# Recuperación: interfaz sintética

```sh
NODE_BINARY=/ruta/node python3 pruebas/frontend/recuperacion_timbrado/probar_recuperacion.py
```

Cuatro pruebas Python verifican la plantilla PHP real con configuración ficticia y ejecutan doce casos del JavaScript real en un DOM mínimo Node/vm. El DOM ofrece los controles identificados en la plantilla, eventos y respuestas de transporte controladas; no abre navegador ni utiliza servicios.

Comprueba ausencia de envíos automáticos, mismo origen, POST/CSRF/contexto, confirmación explícita, bloqueo por UUID/estado ocupado/respuestas contradictorias, token estricto, exclusión de dobles clics, invalidación de una revisión anterior, fallos HTTP/JSON/timeout, render como texto, no reutilización tras fallo e inicialización idempotente.

Resultado esperado: `PASS_UI_RECUPERACION_TIMBRADO`, 12 casos JavaScript, más cuatro pruebas Python aprobadas. No equivale a una prueba visual ni de navegador real, ni acredita BD/PAC; complementa las unitarias e integración del guardián. No cambia diseños ni datos.
