# Descarga masiva de comprobantes

Desde las listas de Factura, Nota de crédito y Complemento de pago, el usuario autorizado puede seleccionar comprobantes entre páginas o descargar todos los resultados de los filtros aplicados. El máximo es 1,000 comprobantes por trabajo. Los formatos son XML, PDF o ambos, según los permisos individuales existentes.

La barra de descarga permanece compacta para dejar espacio al listado. Desplegar sus opciones para elegir el alcance y los formatos; se puede cerrar el panel y seguir seleccionando en la tabla sin perder la selección. El progreso de un trabajo permanece visible aunque las opciones estén plegadas, y el detalle de resultados se abre cuando se necesita.

«Preparar ZIP» inicia el procesamiento incremental. Mantener la pantalla abierta; si se cierra, volver a la misma lista y sesión y pulsar «Continuar preparación». Se muestra el resultado de cada comprobante, incluidos archivos faltantes, errores y documentos sin timbrar. El ZIP contiene carpetas XML/PDF y reportes CSV/JSON. No timbra, cancela ni envía correos. El PDF usa el renderizador y formato particular de cada instalación sin registrar nuevos documentos en la base.

## Permisos

Se requiere la acción activa `descarga_masiva`, además de `lista` y `descarga_xml` y/o `genera_pdf`. Se verifica el usuario, grupo y acciones en cada petición; los trabajos pertenecen a un usuario, sesión y módulo. No basta conocer el token de otro trabajo. La selección y cada comprobante se consultan mediante el modelo y sus filtros de seguridad.

Instalación explícita de permisos, primero sin aplicar:

```sh
php tools/migrations/descarga_masiva_permisos.php --database=BASE --groups=IDS
php tools/migrations/descarga_masiva_permisos.php --database=BASE --groups=IDS --apply --journal=/ruta/privada/nuevo-diario.json
```

El directorio del diario debe ser privado y estar fuera de la web. El instalador no concede permisos individuales de XML/PDF ni reactiva permisos revocados. `DescargaMasivaPermisos::revertir()` recibe el diario y elimina únicamente los registros creados por esa ejecución, verificando su identidad actual. Conservar el diario con el respaldo del despliegue.

## Almacenamiento y limpieza

Los trabajos se guardan fuera de la web, en el temporal de PHP, con directorios 0700 y archivos 0600. El límite es 512 MiB de archivos por trabajo. Caducan tras cuatro horas sin procesamiento; consultar el progreso no prolonga la vigencia. Un reinicio que elimine el temporal requiere preparar de nuevo la descarga.

Ejecutar cada 30 minutos, dentro del mismo contenedor y con el mismo usuario que PHP:

```sh
php tools/limpiar_descargas.php          # simulación
php tools/limpiar_descargas.php --apply  # sólo trabajos vencidos reconocidos
```

La limpieza omite trabajos vigentes, bloqueados, enlaces y contenidos desconocidos. Los trabajos no continúan por un servicio en segundo plano: el navegador solicita unidades acotadas y permite reanudarlas.

## Validación y rendimiento

Las pruebas específicas están en `pruebas/regresion/descarga_lote`, `descarga_documentos`, `pdf_temporal`, `pruebas/descarga_masiva_integracion` y `pruebas/frontend/descarga_masiva`. Sus README distinguen motor, SQL, render y navegador simulado. La puerta unitaria no sustituye esas capas ni acredita timbrado real.

Las optimizaciones de esta entrega reducen consultas de precios al preparar partidas nativas de los tres módulos, evitan consultas duplicadas en alta y agregan indicadores de facturas en SQL cuando no hay filtros de seguridad particulares. Los modelos personalizados o con seguridad conservan la ruta compatible. Las métricas del laboratorio de indicadores no representan por sí solas la latencia de una página completa.

Se identificó además una carga temprana de estructuras en el inicializador de la dependencia administrador, anterior a la apertura de sesión. Esta entrega no adelanta la lectura de sesiones ni modifica autenticación para ocultar ese coste; requiere una corrección separada en el ciclo de inicialización del paquete.
