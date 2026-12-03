# Integración SQL de precios por producto

Ejecuta el modelo y la política reales, con el manejador de errores instalado, en MariaDB efímero. Los padres SQL contienen únicamente identificador/estado ficticios; la tabla de precios se crea usando directamente la DDL canónica `tools/migrations/sql/precios_producto_vigencia.sql`, montada como lectura. La suite verifica metadata, FK y CHECK reales. No acredita por sí mismo el instalador de migración/ACL, la interfaz ni consultas de facturación reales.

```sh
QA_CSD_ENGINE_ROOT=/ruta/motor-validado QA_CSD_DEPS=/ruta/copia-con-vendor python3 pruebas/precios_producto_integracion/ejecutar.py
```

Requiere PHP 8.3 con PDO MySQL, MariaDB extraído conforme a `engine-pins.json`, mysql, unshare y bwrap. `QA_PRECIOS_OUTPUT` permite elegir el directorio de evidencia (por defecto `/tmp/precios-producto-sql-20261202`). Monta solamente dos clases de la aplicación y errores.php como lectura. No carga configuración privada ni autoload de la aplicación. Motor y socket viven en tmpfs, dentro de namespaces de red y PID, sin acceso a bases existentes ni exportaciones.

Los escenarios comprueban cero, rechazos, fechas inclusivas, alcance cliente/global, programación, expiración, desactivación, reversión de transacciones externas, precisión SQL y FK. Tres carreras usan conexiones y procesos independientes: transacción propia global y snapshot anterior al bloqueo para global/cliente. La segunda operación debe esperar al producto bloqueado y rechazar el periodo solapado después de confirmar la primera; solo puede persistir una fila. Las barreras evitan depender del orden accidental de ejecución.

El resultado exigido es `PASS_PRECIOS_PRODUCTO_INTEGRACION`, con cierre del motor verificado y hashes de fuentes sin cambios. Un requisito ausente o un escenario fallido produce estado bloqueado y salida distinta de cero. Los importes de los fixtures son ficticios; el caso límite verifica almacenamiento SQL exacto del máximo explícito de la política y rechazo de importes superiores para preservar el contrato de salida float.
