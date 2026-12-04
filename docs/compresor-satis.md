# Compresor v6.0.0 mediante Satis

La distribución privada conserva el tag v6.0.0 y el commit `f2275617c6280c92873a5bc761b6cea7cd9066c0`. Los seis archivos originales se verifican por SHA256 contra el archivo oficial; el código no cambia. `src/compresor.php` conserva SHA256 `e916c7d53d903d24baf0738f5a63850ff2094a01cb2cb2b2928109903c1f66e5`.

La raíz de cada consumidor debe declarar `https://paquetes.ivitec.mx` como repositorio Composer canonical, incluyendo `gamboa.martin/compresor` en `only`. Las declaraciones de repositorios dentro de bibliotecas no se heredan. Red y credenciales se configuran fuera de Git. No se desactivan TLS, auditorías ni protecciones de Composer.

El lock utiliza el ZIP HTTPS de Satis con checksum, sin fallback source a GitHub ni notificación a Packagist. El resto de paquetes, versiones y referencias se conserva. La instalación en uso sigue ejecutando exactamente el mismo código; migrar sus referencias no requiere DDL, cambios de permisos o formatos ni emitir comprobantes.

Para un consumidor compatible, actualizar solo este paquete con Composer moderno y plugins/scripts deshabilitados. Revisar el diff del lock y probar una instalación sin caché desde Satis, comparando todos los archivos del paquete. Conservar una reversa privada de composer.json y composer.lock y no copiar el lock completo de otra interfaz.

Validación de esta migración: puerta unitaria registrada de Facturación (646 casos), ZIP reales con datos sintéticos para lotes de 1, 100 y 1,000 archivos con verificación de cada contenido y rechazo de un lote vacío, instalación del paquete con caché vacía e instalación completa aislada de dependencias. Estas pruebas no emiten CFDI ni envían correos.

Alcance autorizado de consumidores: IVITEC, Guttell, FinArq y Aguaban (pruebas y VPN). Facturación 3 queda excluida expresamente hasta nueva indicación. Las interfaces antiguas tampoco se migran: sus instalaciones actuales se conservan, pero los locks con URLs de GitHub requieren adaptación antes de reinstalar dependencias del repositorio privado.

La reversa del catálogo Satis es el enlace al release anterior, conservado en el informe privado de publicación. Las versiones estables retiradas en Packagist se mantienen recuperables allí; la rama de desarrollo requiere confirmación específica para su eliminación permanente desde navegador. El código y los tags se conservan en GitHub privado.
