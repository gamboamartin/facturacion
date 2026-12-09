# Plugins mediante Satis privado

La migración del 9 de diciembre de 2026 conserva `gamboa.martin/plugins v6.22.11`, referencia `491c8067ff20cd37ac452a00e7c073ef7c58da8e`. Los 41 archivos del paquete instalado coinciden con el tag y su distribución oficial; no se modifica su lógica ni sus dependencias.

Se conservan las 50 versiones estables y `dev-main`, con sus referencias originales y bundle de recuperación. Satis mantiene el ZIP existente de v6.22.11 y sus metadatos de distribución; incorpora los históricos y elimina el origen GitHub como alternativa de descarga. El repositorio Composer canonical y su filtro `only` ya seleccionaban este paquete. El lock de Facturación conserva versiones, restricciones y referencias, y elimina únicamente `source` de plugins.

El constructor privado utiliza una llave de despliegue exclusiva de solo lectura, fuera de Git. La instalación limpia desde Satis y la equivalencia de los archivos se verifican por separado de la visibilidad de GitHub y del retiro de versiones en Packagist. No se mueven tags ni se reemplazan ZIP publicados.

La existencia de `vendor/` no acredita que un consumidor histórico pueda reconstruirse: deben revisarse su repositorio Composer, autenticación y lock. Los consumidores legacy detectados mantienen otras dependencias privadas con origen GitHub; resolverlas queda fuera de esta corrección de plugins. Las versiones históricas de plugins se preservan para no forzar actualizaciones.

No requiere migraciones de base de datos ni cambios visuales. Facturación3 conserva su diseño. Las credenciales permanecen fuera del código y del informe público.
