# Precios por producto con vigencia

En la lista de Productos, abre las acciones de un producto y selecciona **Aplicar precio**. Esta pantalla permite programar un precio general o uno exclusivo para un cliente, consultar el historial y desactivar una vigencia sin borrarla.

El inicio es obligatorio; el fin es opcional. Ambos días están incluidos, con calendario de Ciudad de México. Se permiten precios desde cero y hasta 999999999999.99, con dos decimales. Para sustituir un periodo del mismo producto y alcance, primero desactiva el anterior o utiliza fechas que no se solapen. Los periodos de clientes distintos son independientes.

La prioridad, de mayor a menor, es:

1. Precio individual vigente del producto para el cliente.
2. Precio individual del cliente ya configurado en el sistema anterior.
3. Precio por tipo de cliente ya configurado.
4. Precio general vigente del producto.
5. Precio base del catálogo.

Al vencer o desactivar una vigencia se utiliza el siguiente precio disponible. No se recalculan partidas capturadas ni documentos existentes. Se conserva la configuración de impuestos del producto y los acuerdos fiscales existentes por cliente.

## Activación por interfaz

El código es general, pero la tabla y los permisos se activan explícitamente en cada instalación. Si todavía no existe la tabla nueva, la lectura mantiene los precios anteriores. No se incorporan precios de ejemplo a producción.

La migración CLI `tools/migrations/precios_producto_vigencia.php` requiere el nombre exacto de la base, el host de la interfaz y el código del grupo administrador. Sin `--apply` presenta el plan. La aplicación exige además `--journal` con ruta nueva en un directorio privado fuera de la aplicación. Respaldar antes la base y la aplicación; el diario conserva las acciones y permisos previos. La creación de tabla es DDL y no se revierte con el rollback de las concesiones.

Acciones de la sección `com_producto`: `aplicar_precio` (consulta), `aplicar_precio_bd` (guardar mediante POST) y `desactivar_precio_bd` (desactivar mediante POST). La migración concede únicamente a los administradores generales activos y al grupo administrador indicado, sin cambiar permisos previos. Los POST verifican sesión, permiso actual y token CSRF; producto y usuario se obtienen de la ruta y sesión. Los perfiles pueden retirar estos permisos posteriormente.

Las pruebas usan productos, usuarios y clientes ficticios. Las pruebas SQL comprueban transacciones y rechazan solapamientos concurrentes; las pruebas de navegador verifican formulario, fechas, permisos visuales, confirmación de desactivación y mensajes. Ninguna prueba requiere timbrar, cancelar o enviar comprobantes reales.
