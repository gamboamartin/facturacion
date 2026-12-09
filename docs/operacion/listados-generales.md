# Presentación común de listados

La mejora se aplica a tablas reconocidas y conserva su motor: DataTables, FooTable o paginación PHP. No cambia consultas, índices de columnas, filtros, orden, datos monetarios ni permisos. Los registros de secciones sin implementación no se activan por instalar estos recursos.

## Configuración

`config\generales::$listados_experiencia` es opcional. Si no está declarada, se habilita la presentación común; si está declarada, únicamente el booleano `true` la habilita. No es una autorización de operaciones. Su desactivación retira la capa común y su confirmación adicional de automatismos. Las mejoras del componente fiscal existente y los controles de permisos conservan su flujo propio.

La vista genérica respeta `lista_v2`. Agentes respeta `com_agente_v2`; usuarios y perfiles respetan `seguridad_experiencia`. Las vistas propias mantienen sus opciones independientes. No se modifica la configuración privada al publicar estos archivos.

La plantilla principal carga los recursos locales y comunica únicamente la activación visual y la acción actual mediante atributos de página. Los componentes marcan las tablas reconocidas; no cambian globalmente la escala de `html` ni inicializan nuevamente sus motores. Las tablas genéricas de captura no se decoran como listados. Los listados manuales y de reportes conservan enlaces, formularios y paginación.

## Selección y acciones

En documentos fiscales, selección masiva y expansión Responsive tienen controles distintos aun cuando comparten la celda existente. No se añade una columna que desplace los índices de ordenación del servidor. Marcar una casilla no debe desplegar detalles ni perder selección tras redibujar o cambiar de página.

Las acciones siguen procediendo de los enlaces autorizados del servidor. Consulta y modificación conservan sus destinos originales; la presentación no concede una acción porque otra falte. Los enlaces deshabilitados conservan su estado. Se distinguen las consecuencias fiscales, la eliminación y las acciones de consulta/archivos. El servidor mantiene la comprobación definitiva de permisos, ámbito y estado del documento.

En automatismos heredados, ninguna selección puede significar todas las facturas de la ejecución. La confirmación explica ese alcance sin modificar el contrato ni ejecutar consultas nuevas. Las descargas manuales, de página y de resultados filtrados conservan sus permisos, formato, límite y CSRF.

## Errores y accesibilidad

Las consultas estándar de DataTables conservan la tabla y los filtros ante errores y ofrecen reintentar la misma consulta. No se inserta el cuerpo de una respuesta de error como HTML de la página. Los contratos Ajax personalizados conservan su procesamiento. Los tres listados fiscales mantienen su adaptación específica.

La presentación común utiliza una base legible propia, importes alineados sin reformatear los datos, selección con texto legible, foco visible y desplazamiento dentro de la región de tabla. Los controles de consulta no incorporan filtros ni operaciones que la vista no tenga.

La tipografía de sistema mantiene el cuerpo a 14px y los encabezados a 13px, sin descargar fuentes adicionales. Las clases de columna se deducen del campo o del encabezado: folios, fechas, RFC, UUID y estados conservan sus valores completos sin cortes por guiones; cliente y descripción admiten varias líneas. La clasificación utiliza los encabezados y nodos de columna de DataTables, también cuando Responsive oculta columnas; no cambia sus prioridades, búsqueda, exportación ni datos. Las bandas de fila eliminan la sombra gris del tema para mantener contraste con la selección lila.

## Verificación y despliegue

La batería registrada cubre configuración, familias de tablas, controles reales Responsive/Select, permisos de presentación, estados deshabilitados, errores de consulta, móvil y contratos existentes. Usa respuestas, documentos e identidades sintéticas; no realiza timbrados ni envíos productivos. La comprobación por familias no equivale a navegar individualmente cada sección registrada con cada usuario.

Desplegar solamente en la interfaz autorizada, respaldando aplicación, configuración, base y evidencias. Conservar ACL, datos, plantillas PDF, dependencias y configuración. Facturación3 mantiene su diseño congelado y queda fuera de esta publicación. No se necesitan migraciones ni cambios de permisos para esta mejora.
