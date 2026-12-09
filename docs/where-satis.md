# Where mediante Satis privado

Migración del 8 de diciembre de 2026 para `gamboa.martin/where`: conserva **v3.5.1**, referencia `2d072cc51fa56d1e79868001abb8f717a0edf03f`. Solo cambia el origen de distribución; las consultas, firmas, espacios, resultados y errores originales no se modifican.

Se conservan las 54 versiones estables y `dev-main`, los tags y un bundle de recuperación. Cada archivo publicado se contrasta contra Git y el ZIP oficial de la versión. El constructor Satis accede al repositorio privado mediante una clave exclusiva de solo lectura, fuera de Git. El consumidor canonical limita Satis por nombre y no utiliza fallback a GitHub para este paquete. TLS, autenticación y protecciones de Composer permanecen habilitadas.

La suite `pruebas/where_satis/` caracteriza 41 contratos y dos escenarios de constructor con nueve fuentes reales y datos ficticios. Comprueba fragmentos SQL exactos, no los ejecuta: no equivale a auditoría de seguridad SQL ni acredita todos los motores, versiones históricas o consumidores. La batería completa registrada, instalación limpia sin caché, construcción desde Git privado y sondas nativas FPM/HTTP son verificaciones independientes.

El despliegue se limita a **facturacion.ivitec.mx**, conservando usuarios, permisos, configuración y formatos PDF. Las demás interfaces requieren preparar su consumidor Satis antes de una instalación nueva; esta entrega no las despliega. Se conserva respaldo de los metadatos anteriores y el catálogo Satis previo para reversa sin volver público el repositorio.
