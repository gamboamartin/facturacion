# Control de correo en Facturación 3

El [parche de correo](facturacion3-correo-api.patch) adapta únicamente `envia_cfdi()` y `envia_factura()` en el controlador activo de Facturación 3. Toma los dos métodos de `66c3da7`, que incorporó la guardia nativa. Conserva el resto de `controllers/_base_system_fc.php` de `57c599d`. La interfaz utiliza la guardia al preparar y enviar y el reenvío nativo deja a la guardia registrar la evidencia de SMTP fuera de una transacción ajena.

## Preparar el controlador

Define `COPIA_FC3` con la ruta absoluta de la copia aislada de la instalación y `RAIZ_REPO` con la raíz del checkout que contiene el parche. Copia a la primera el controlador de Facturación 3. Si la huella inicial no coincide, revisa la nueva base antes de integrar.

```bash
set -euo pipefail
: "${COPIA_FC3:?Indica la copia aislada de Facturación 3}"
: "${RAIZ_REPO:?Indica el checkout con el parche}"
parche_correo_fc3="$RAIZ_REPO/docs/operacion/facturacion3-correo-api.patch"
cd "$COPIA_FC3"

sha256sum --check --strict <<'BASE_CORREO_FC3'
701c38611d0bec3c65c331583759de564e78055c197a619f69b855f72ec225e9  controllers/_base_system_fc.php
BASE_CORREO_FC3

patch --dry-run --batch --forward --fuzz=0 -p1 < "$parche_correo_fc3"
patch --batch --forward --fuzz=0 -p1 < "$parche_correo_fc3"

sha256sum --check --strict <<'CANDIDATO_CORREO_FC3'
0cfbe2cd47043dc90e33241c66919731694cfe51fad18549dbf60b27b8416605  controllers/_base_system_fc.php
CANDIDATO_CORREO_FC3
php -l controllers/_base_system_fc.php
```

## Activación y reversión

El bloqueo de `envia_cfdi()` toma la sección del modelo inicializado por el controlador. `genera_pdf()` prepara sus modelos después de adquirir el bloqueo, antes de crear la notificación.

Antes de activar el controlador, usa el [procedimiento de correo seguro](../../tools/migrations/CORREO-SEGURO.md) para verificar el esquema de la instalación. Si faltan ambas tablas y está autorizada la migración, aplica exclusivamente el SQL del manifiesto con acceso DBA al esquema exacto de Facturación 3 y valida ambas tablas con el usuario de aplicación. Un esquema parcial requiere revisión previa.

Activa el controlador junto con el código de correo y sus dependencias de la misma revisión. Verifica el permiso vigente `fc_factura → envia_cfdi` y comprueba la consulta de destinatarios. Usa destinatarios controlados para probar un envío autorizado. Registra revisión, esquema validado, resultados y referencia del respaldo en Drive.

Si hay que revertir, suspende los envíos mientras se revisa la evidencia de los intentos y conserva ambas tablas. Restaura el código respaldado y recarga el PHP-FPM del sitio cuando se haya confirmado cómo preservar la protección frente a reenvíos, conforme al procedimiento de correo seguro.
