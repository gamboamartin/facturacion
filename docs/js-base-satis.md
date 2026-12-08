# JS Base mediante Satis

Entrega del 8 de diciembre de 2026. `gamboa.martin/js_base` conserva **v5.3.0**, referencia `6c863300d9b900edb35476650a882f97e613db06`. Cambia únicamente la distribución privada: conservar todas las versiones y referencias originales en Satis, sin reemplazar ZIP publicados ni mover tags.

El inventario de publicación identifica 41 versiones estables y `dev-master` en Packagist. Se conservan sus referencias y archivos en Satis. Los 42 tags se conservan íntegros en Git y en el bundle de recuperación: `v2.20.0` no figuraba como versión publicada en Packagist y permanece en Git/bundle, sin añadir una publicación nueva ni corregir su metadata. No se establece aquí la causa de esa diferencia.

Despliegue autorizado únicamente en **facturacion.ivitec.mx**. Las demás interfaces no cambian. La raíz consumidora debe incluir el nombre en el `only` del repositorio Satis canonical y conservar el lock con la versión exacta; las credenciales permanecen fuera de Git, sin desactivar TLS ni protecciones de Composer.

`pruebas/js_base_satis/ejecutar.py` verifica los contratos actuales de siete clases PHP, generación de JS y eventos/selectores en Chromium aislado con jQuery real. No usa BD, red real, configuración privada ni PAC; las respuestas AJAX se simulan y el refresco Bootstrap Select se observa mediante un adaptador. Caracteriza también los comportamientos históricos descritos en su README, sin cambiarlos.

El resultado de contratos no acredita por sí mismo publicación de todas las versiones, autenticación Satis, procedencia del ZIP, login ni despliegue. Esas evidencias y la batería registrada completa deben verificarse independientemente. La reversa conserva Composer/lock/vendor probados y el release anterior de Satis, sin depender de acceso público a GitHub después de privatizar.
