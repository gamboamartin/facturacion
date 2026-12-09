# Administrador y actualización general de Composer

Entrega del 9 de diciembre de 2026 para `facturacion.ivitec.mx`. Se conserva `gamboa.martin/administrador v22.44.7`, referencia `7855ef462804acfb6593576c83dc0e7f28345266`. El lock utiliza el ZIP Satis existente y elimina únicamente su alternativa `source` de GitHub. No cambia el código de administrador ni sus contratos.

El historial publicado comprende 1,094 versiones estables y `dev-main`; los 1,100 tags de Git se respaldan sin mover referencias. Los seis tags con nombres que no son versiones Composer se conservan en el bundle y no se inventan versiones nuevas. Cada ZIP histórico se contrasta archivo por archivo con los blobs del árbol Git correspondiente. La comparación con ZIP oficiales se limita a una muestra por versión mayor; no se presenta esa muestra como comparación oficial de todo el historial.

Satis conserva los ZIP anteriores y sus URLs. El constructor utiliza Git SSH con una llave exclusiva de lectura, fuera del repositorio. Los artefactos ya verificados se copian sin recomprimir; las referencias, restricciones y autoload de cada versión se conservan, incluidas las versiones históricas para otros PHP. La privatización y el retiro de Packagist se verifican aparte del respaldo y del catálogo.

El `composer update` general se resuelve en aislamiento con PHP 8.3, sin scripts ni plugins y sin cambiar restricciones o desactivar protecciones. En esta resolución se mantienen 103 paquetes; Guzzle cambia de 7.17.4 a 7.17.5. Los 16 paquetes de Gamboa seleccionados por el consumidor se distribuyen desde Satis; los otros 13 paquetes siguen su origen público. La advertencia de validación estricta por el pin exacto de Dompdf ya existía y no se corrige ampliando el alcance.

El despliegue completo se prepara desde el commit probado y una instalación nueva del lock. Antes de activar requiere la batería completa registrada, comprobación de plataforma, auditoría y equivalencia entre el vendor probado y el vendor preparado para producción. Se respaldan aplicación, base de datos, configuración y ACL. La reversa del código no restaura una base de datos anterior.

Solo se despliega en IVITEC. Se conservan usuarios, permisos, configuración privada, documentos, evidencias y plantillas PDF. Facturación3 queda fuera del despliegue y mantiene su diseño. No se ejecutan migraciones SQL, timbrados, cancelaciones ni envíos como comprobaciones. Las credenciales y evidencias privadas se guardan fuera de Git.
