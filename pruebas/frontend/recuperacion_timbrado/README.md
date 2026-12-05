# Recuperación: interfaz sintética

```sh
NODE_BINARY=/ruta/node python3 pruebas/frontend/recuperacion_timbrado/probar_recuperacion.py
```

Cuatro pruebas Python verifican la plantilla PHP real con configuración ficticia y ejecutan doce casos del JavaScript real en un DOM mínimo Node/vm. El DOM ofrece los controles identificados en la plantilla, eventos y respuestas de transporte controladas; no abre navegador ni utiliza servicios.

Comprueba ausencia de envíos automáticos, mismo origen, POST/CSRF/contexto, confirmación explícita, bloqueo por UUID/estado ocupado/respuestas contradictorias, token estricto, exclusión de dobles clics, invalidación de una revisión anterior, fallos HTTP/JSON/timeout, render como texto, no reutilización tras fallo e inicialización idempotente.

Resultado esperado: `PASS_UI_RECUPERACION_TIMBRADO`, 12 casos JavaScript, más cuatro pruebas Python aprobadas. No equivale a una prueba visual ni de navegador real, ni acredita BD/PAC; complementa las unitarias e integración del guardián. No cambia diseños ni datos.

## Autorización excepcional

La plantilla sólo incluye el formulario excepcional cuando la configuración confirma el permiso específico. El JS requiere además elegibilidad fiscal estricta, intento vigente, ausencia de UUID y evidencia `confirmado_no_emitido=false`; conserva el reinicio por rechazo confirmado como un flujo separado.

El ejecutor Python contiene seis pruebas: cuatro contratos anteriores y dos ampliaciones. Conserva los 12 escenarios del DOM sintético y añade siete escenarios con Chromium: teclado en 1280/390, ACL y elegibilidad, motivo y controles Unicode, XSS literal, doble clic y error que invalida la confirmación. Todas las respuestas son sintéticas; no carga aplicación, configuración privada, BD, SMTP ni PAC. Una autorización exitosa nunca afirma rechazo confirmado ni envía un timbrado.
