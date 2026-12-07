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
