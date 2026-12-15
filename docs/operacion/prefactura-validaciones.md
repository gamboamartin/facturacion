# Validación administrable de prefacturas

La instalación del circuito es opcional por base/interfaz. La captura y la facturación directa permanecen disponibles cuando la política global está apagada y no hay un proceso restrictivo aplicable. No contiene llamadas nuevas al PAC.

## Instalación y reversa

La migración requiere la instalación previa de Prefacturas. Ejecutar primero el plan sin escrituras:

```sh
php tools/migrations/prefactura_validacion.php --database=BASE_EXACTA --groups=ID_ADMIN
```

Después del respaldo y la revisión del plan, autorizar explícitamente la creación de seis acciones y cinco concesiones ordinarias al perfil administrador:

```sh
php tools/migrations/prefactura_validacion.php --database=BASE_EXACTA --groups=ID_ADMIN --apply --create-actions --journal=/directorio-privado/nuevo-diario.json
```

El directorio del diario debe ser privado (0700), estar fuera de la aplicación y el archivo debe ser nuevo. Las acciones o concesiones revocadas se conservan revocadas: la instalación se detiene para revisión. No se crean procesos activos, no se exige prefactura globalmente y no se conceden excepciones.

La reversa granular utiliza el diario y solo retira metadatos intactos creados por la instalación. Conserva las cinco tablas, sus configuraciones, solicitudes y decisiones. No restaura una base histórica sobre actividad posterior:

```sh
php tools/migrations/prefactura_validacion.php --database=BASE_EXACTA --rollback-journal=/directorio-privado/nuevo-diario.json
```

## Responsabilidades y estados

`_prefactura_validacion_reglas` normaliza condiciones, dependencias sin ciclos y reglas uno/todos. `_prefactura_validacion_documento` captura y bloquea documentos y referencias para comparar su contenido. `_prefactura_validacion` administra procesos versionados, solicitudes, decisiones y eventos. `_prefactura_validacion_guardia` integra el control con la preparación fiscal existente.

Cada solicitud conserva una versión del proceso y una captura de los datos revisados. Las decisiones no conceden permisos de captura o timbrado. El revisor necesita tanto su capacidad vigente como asignación individual a la etapa. La autovalidación está apagada por defecto. La habilitación explícita de revisores afecta a su perfil y no reactiva permisos retirados.

Las devoluciones exigen motivo. Una corrección requiere reenviar y obtener las nuevas aprobaciones. Las excepciones son una capacidad separada, requieren habilitación global y motivo, y no están concedidas en la instalación.

## Integración con factura

Crear o vincular una factura comprueba la política de creación dentro de la transacción de Prefactura. El vínculo sigue siendo uno a uno y congela la prefactura histórica.

El timbrado individual y masivo usan la misma guarda en `fc_factura::timbra_xml`. Si la política exige aprobación, se mantienen bloqueos durante la generación del XML, se revalida el contenido y se confirma la transacción antes de registrar el envío durable y contactar al PAC. Nunca se mantiene esa transacción durante la llamada de red. El fallo previo al envío revierte únicamente la transacción de esta operación.

La política aplicable a una emisión se determina al iniciar su preparación. Los cambios administrativos posteriores rigen las operaciones nuevas. Los controles del intento fiscal, sus evidencias y la protección contra reenvíos permanecen independientes.

Si una factura vinculada necesita cambios, la nueva solicitud revisa una captura de esa factura actual; no altera la prefactura histórica. Las aprobaciones corresponden al contenido revisado, no a una autorización ilimitada sobre un identificador.

## Verificación

Ejecutar PHPUnit registrado, la integración nativa de Prefactura (incluye migración y circuito), las pruebas de navegador de validaciones y las baterías registradas con sus recursos aislados. No se deben usar documentos productivos ni emitir facturas para estas pruebas. Validar Composer, auditoría y requisitos de plataforma del candidato antes de activar por interfaz.

## Configurar el circuito desde la interfaz

En **Prefacturas → Procesos de revisión**, las áreas separan cuatro tareas:

1. **Procesos:** consulta las versiones y su estado. Editar prepara una versión nueva; no cambia las solicitudes abiertas.
2. **Diseñar proceso:** define nombre, alcance, prioridad y modalidad; agrega etapas con responsables, regla de aprobación, dependencias y evidencias. Revisa el resumen antes de guardar.
3. **Política de emisión:** decide si toda emisión exige prefactura y si se permiten excepciones justificadas. Estos controles son independientes del proceso y tienen su propia confirmación.
4. **Revisores:** habilita las capacidades del perfil de un usuario. La asignación a una etapa sigue siendo individual; habilitar el perfil no asigna documentos ni concede administración general.

**Prioridad:** se aplica el proceso activo que cumpla las condiciones con el número más alto. Por ejemplo, 200 se evalúa antes que 100; a igual prioridad, prevalece el registro más reciente. Si existen procesos distintos para importes o empresas, revisa sus condiciones antes de activarlos.

**Secuencia:** las dependencias establecen el orden. Colocar «Dirección» debajo de «Comercial» no significa que deba esperar: selecciona «Comercial» en sus dependencias. Dos etapas sin dependencias pueden revisarse en paralelo. No se admiten ciclos.

**Modalidad:** informativa registra la revisión; bloquear creación exige aprobación antes de generar la factura; bloquear timbrado permite prepararla, pero exige aprobación para emitirla. La política general de emisión puede imponer controles adicionales. Guardar una versión no aprueba documentos.

### Ejemplos de configuración

- **Comercial y después Dirección:** Comercial sin dependencias; Dirección depende de Comercial. En cada etapa define si basta un responsable o deben aprobar todos.
- **Revisión paralela:** Finanzas y Comercial sin dependencias; Dirección depende de ambas.
- **Preparación sin acceso completo:** guarda inactivo, habilita los perfiles necesarios, revisa responsables y activa la última versión cuando esté lista.
- **Soporte opcional:** mínimo 0. **Orden de compra obligatoria:** mínimo 1 con instrucciones concretas. Una etapa obligatoria puede tener evidencia opcional: son requisitos diferentes.

## Resolver una revisión

1. En **Mis revisiones**, abre el documento asignado. Revisa su estado y qué etapa te corresponde.
2. Comprueba la copia del documento: cliente, conceptos, importes y datos fiscales. La decisión corresponde a esa copia guardada.
3. En la etapa disponible, abre la evidencia existente y adjunta lo que falte. Seleccionar archivos no los guarda: pulsa la acción para adjuntarlos y comprueba el contador actualizado.
4. Selecciona **Aprobar** o **Devolver para corrección**. Si devuelves, explica el motivo; la devolución no exige el mínimo de evidencias.
5. Confirma la decisión. Si existen más responsables o dependencias, la solicitud continúa hasta cumplir el circuito.

Si una etapa espera a otra, consulta su dependencia; no intentes aprobarla antes de tiempo. Si la copia fue modificada, debe enviarse otra revisión. El historial conserva decisiones, devoluciones y movimientos de evidencia; una excepción auditada no se presenta como aprobación de los revisores.

## Evidencias y adjuntos por etapa

En **Procesos de revisión → Diseñar proceso**, abre una etapa y configura **Evidencia de esta etapa**. La vista previa muestra al administrador la regla y las instrucciones que verá el revisor.

- **Opcional (mínimo 0):** se puede aprobar sin archivos.
- **Obligatoria:** indica un mínimo de 1 a 20 archivos. La aprobación se habilita al cumplirlo.
- **Instrucciones:** explica qué soporte espera el revisor, por ejemplo «Adjunta la orden de compra y la confirmación del cliente».

Guardar crea una versión nueva. Las solicitudes que ya comenzaron conservan su configuración y no reciben requisitos retroactivos. La obligatoriedad de una etapa y la obligatoriedad de sus evidencias son decisiones distintas.

### Operación del revisor

1. Abre **Mis revisiones**. La bandeja indica si le faltan evidencias a tu etapa y permite ir al lugar de carga.
2. En la etapa, revisa las instrucciones y el contador de archivos guardados. Puedes ver fotos y PDF en el visor o descargar los soportes.
3. Selecciona o arrastra los archivos y pulsa **Adjuntar archivos**. Después de guardar o retirar, la pantalla vuelve a la etapa y muestra su resultado y contador actualizado.
4. Registra la decisión. Si devuelves el documento, explica el motivo aunque falten archivos.
5. Antes de la primera decisión se pueden retirar adjuntos según permisos. Después de una decisión quedan congelados para conservar lo que revisó cada responsable, incluso si faltan otros responsables por aprobar.

Se admiten fotografías JPG, PNG y WebP, PDF, documentos Word DOC/DOCX, Excel XLS/XLSX y correos EML/MSG. No se admite cualquier archivo cambiándole el nombre: el servidor comprueba su contenido. No se admiten documentos con macros, cifrados o contenedores no compatibles.

La carga muestra el máximo de archivos y bytes por envío según los límites de PHP y de Facturación. La etapa admite hasta 20 archivos activos. Se pueden realizar varios envíos antes de decidir. Los archivos idénticos no cuentan como evidencia adicional. Un intento incompleto o fallido no debe dejar aprobaciones ni adjuntos contados a medias.

### Consulta y conservación

Los adjuntos aparecen en la revisión y en el resumen de validación de la prefactura. La pantalla de adjuntos de una factura vinculada incluye un acceso a su expediente, cuando el usuario tiene permiso sobre la prefactura. No se duplican los soportes en una carpeta pública. El acceso a un enlace de descarga se vuelve a autorizar en cada petición.

Retirar un archivo lo excluye del mínimo y registra el movimiento; su conservación física permite mantener la auditoría. Cambiar la prefactura invalida la revisión anterior según las reglas existentes. Los archivos anteriores permanecen en su solicitud histórica y no se consideran automáticamente evidencia de una nueva captura.

### Instalación por interfaz

La ampliación es optativa: `tools/migrations/prefactura_evidencia.php` presenta primero un plan y crea únicamente `fc_prefactura_validacion_evidencia` al aplicar. No concede acciones nuevas ni cambia permisos existentes. Una regla que exige evidencia falla de forma cerrada si falta su instalación; las reglas históricas sin evidencias siguen siendo opcionales.

El almacenamiento debe estar **fuera de la raíz web**, separado por interfaz. Se puede indicar una ruta absoluta privada mediante `config\generales::$path_evidencias_prefactura`. Si no se configura, se usa `/var/lib/facturacion/<identificador de la ruta de la interfaz>/evidencias`. El operador crea el directorio y concede acceso únicamente al servicio PHP de esa interfaz. Deben respaldarse tanto la tabla como los archivos privados; el respaldo de la aplicación pública no los incluye.

Los límites de PHP y del servidor web deben aceptar el tamaño anunciado en la pantalla. El despliegue ajusta solo la interfaz autorizada, conserva las reglas de acceso y no ejecuta timbrados ni envía correos como prueba.

Ante una confirmación de base de datos incierta, se conservan los archivos privados para conciliación administrativa; no deben eliminarse automáticamente. El diario de evidencias y la base de datos permiten determinar qué archivos pertenecen a una operación confirmada.

## Orientación de configuración y revisión

La pantalla diferencia el estado de una revisión de los requisitos para crear o timbrar. La orientación consulta la modalidad del proceso aplicable y la política de emisión; para solicitudes iniciadas conserva la modalidad de la copia registrada. Un proceso informativo pendiente no supone por sí solo un bloqueo fiscal. La aprobación tampoco garantiza el timbrado: el flujo existente vuelve a comprobar permisos, vigencia y demás requisitos al ejecutarse.

El diseñador muestra una comprobación orientativa de datos, responsables habilitados, dependencias y mínimos de evidencia. El alcance, la prioridad y la autovalidación requieren revisión del administrador. Esta comprobación no concede accesos, no activa procesos y no sustituye las validaciones del servidor. El botón distingue «Guardar inactivo» de «Guardar y activar» según la opción existente de activación.

Al resolver una solicitud, la copia del documento y su resumen aparecen antes de las evidencias y la decisión. La navegación conserva los mismos destinos y sigue el orden «Datos del documento» y después «Evidencias y decisión».

Si la prefactura ya está facturada y la revisión de factura está instalada, el acceso de solicitud abre el mismo panel de la factura vinculada: permite consultar el expediente autorizado y justificar el envío. El servidor comprueba el vínculo y los permisos tanto al consultar como al confirmar. Sin la ampliación opcional se conserva el procedimiento anterior.
