# Encripta mediante Satis

Entrega del 8 de diciembre de 2026. `gamboa.martin/encripta` conserva **v6.8.0**, referencia `7521e894206fb55b8bd651e80ccebb2ad80bb740`. Cambia la distribución privada; no el cifrado, los valores de configuración, las contraseñas ni los datos existentes.

El inventario público contiene 15 versiones estables y `dev-master`. Todas se conservan en Satis con los contratos originales, ZIP contrastados contra las distribuciones oficiales y referencias exactas. Los 15 tags de Git y el bundle de recuperación se preservan sin moverlos. La clave de lectura del constructor privado queda fuera del código y limitada a este repositorio.

Despliegue autorizado únicamente en **facturacion.ivitec.mx**. El consumidor añade el nombre al filtro `only` del repositorio Satis canonical; el lock conserva versión y referencia. Las credenciales se mantienen fuera de Git, con TLS, autenticación y protecciones de Composer habilitadas. Las demás interfaces no se despliegan: antes de una instalación nueva deben tener preparada su referencia a Satis.

La suite `pruebas/encripta_satis/` caracteriza el paquete y sus dependencias reales con datos ficticios y configuración sintética explícita; no carga configuración privada, BD ni PAC. Los contratos históricos se conservan, incluso sus errores y terminaciones. Esta entrega no es una auditoría ni un cambio del diseño criptográfico.

La puerta registrada completa, la instalación limpia desde Satis, la construcción desde Git privado y las comprobaciones nativas en IVITEC son evidencias independientes. La reversa conserva los metadatos y archivos previos, junto con el catálogo anterior de Satis. No requiere publicar nuevamente el código para restaurar la aplicación.

La configuración actual de IVITEC no declara `clave`, `iv_encripta` ni `metodo_encriptacion`; el constructor directo original termina por esa ausencia incluso con parámetros explícitos. Se conserva ese comportamiento y no se añaden secretos ni se cambia configuración en esta entrega. Los 29 contratos prueban el constructor con fixture sintético y sus terminaciones originales. La sonda FPM caracteriza aparte los métodos reales mediante propiedades sintéticas explícitas, sin afirmar que el constructor de producción esté configurado. Los formularios reales y la conservación de usuarios/permisos se comprueban por separado.
