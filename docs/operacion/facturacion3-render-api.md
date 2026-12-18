# Render temporal de la API de Facturación 3

La descarga PDF necesita capturar los bytes del renderizador sin emitir encabezados ni guardar un documento fiscal. Esta proyección aplica esa capacidad al renderizador histórico de Facturación 3. Conserva su selección original de formato y permite que el PDF de la API use el mismo diseño que la interfaz. Sigue la [política de conservación del sitio](facturacion3-conservacion-interfaz.md).

El [parche](facturacion3-render-api.patch) cubre tres archivos. La base de `controllers/_doctos.php` corresponde a `57c599d`. La de `orm/_pdf.php` y `orm/_PDF/aguaban/_factura_and_nota_credito.php` corresponde a `d3779c0`. El artefacto se aplica sobre una copia aislada de la instalación con esas huellas. La revisión común de la API y los helpers `orm/_salida_pdf_temporal.php` y `orm/_descarga_documentos.php` deben salir de la revisión aprobada del despliegue.

## Preparar y verificar la copia

Asigna `COPIA_FC3` a la ruta absoluta de trabajo aislada y `RAIZ_REPO` a la raíz del checkout con el parche. Copia allí los tres PHP de la instalación. Ejecuta desde una shell con `patch`, `sha256sum` y PHP 8.3. Si alguna huella inicial difiere, revisa la nueva base y vuelve a validar el parche antes de integrarlo.

```bash
set -euo pipefail
: "${COPIA_FC3:?Indica la copia aislada de Facturación 3}"
: "${RAIZ_REPO:?Indica el checkout con el parche}"
parche_fc3="$RAIZ_REPO/docs/operacion/facturacion3-render-api.patch"
cd "$COPIA_FC3"

sha256sum --check --strict <<'BASE_FC3'
ddbc03958d1bab73819f4ae726177049063d2bfeac71985c15cc8fa8bd70326b  controllers/_doctos.php
ecbde74dd952a090b0be9f63c92571d27a5307a0835665d80b48736b84332fa0  orm/_pdf.php
a9f77556058a9d5a11ad7ab4f39b3412a73ebe6054e17b693cfe7632671ef6f5  orm/_PDF/aguaban/_factura_and_nota_credito.php
BASE_FC3

patch --dry-run --batch --forward --fuzz=0 -p1 < "$parche_fc3"
patch --batch --forward --fuzz=0 -p1 < "$parche_fc3"

sha256sum --check --strict <<'CANDIDATO_FC3'
4eedaee30b4b23824efc93813da5e1d5354df6e316ff3ea8bc73cef616703dfe  controllers/_doctos.php
a0c943f5717855353f1146069558fa66924498b66e6171b2b80f163e15ef710f  orm/_pdf.php
dcaf6d35f65b6926f67b2884dd9cef0838cd99f19a1f524c73bcf9de42209a1d  orm/_PDF/aguaban/_factura_and_nota_credito.php
CANDIDATO_FC3

php -l controllers/_doctos.php
php -l orm/_pdf.php
php -l orm/_PDF/aguaban/_factura_and_nota_credito.php
```

## Activación y reversión

Incorpora los tres PHP verificados a la proyección aprobada de Facturación 3. Respalda los archivos activos antes de sustituirlos y registra qué archivos eran nuevos. Después de activar la revisión, recarga el PHP-FPM de Facturación 3 y comprueba PDF y XML con una sesión y un documento autorizados. Contrasta las huellas de la configuración, plantillas y recursos de interfaz con las registradas antes del despliegue.

Si la revisión falla, restaura los archivos del respaldo, retira únicamente los archivos que la revisión añadió, recarga el mismo PHP-FPM y verifica que el sitio se recuperó. Conserva las huellas y el resultado en Drive.

La validación en laboratorio comparó el PDF estándar antes y después con una factura y una nota de crédito ficticias de dos páginas cada una. Las cuatro páginas rasterizadas coincidieron píxel por píxel. También se comprobó que la salida temporal entregó los bytes completos y que FPDI pudo abrir el PDF de dos páginas.
