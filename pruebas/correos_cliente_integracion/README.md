# Correos fiscales de clientes: integración real sin envío

```sh
QA_CSD_ENGINE_ROOT=/ruta/motor-validado QA_CSD_DEPS=/ruta/checkout-con-vendor python3 pruebas/correos_cliente_integracion/ejecutar.py
```

El motor MariaDB debe coincidir con `pruebas/csd_integral/infra/engine-pins.json`. `QA_CORREOS_OUTPUT` selecciona el directorio de evidencia. El ejecutor monta fuentes y dependencias como lectura, configuración exclusivamente ficticia y datos en tmpfs; utiliza namespaces de red/PID y bloquea las funciones de transporte de PHP. No necesita credenciales SMTP, clientes reales, configuración privada ni certificados.

Se ejecutan `_correos_cliente`, `com_email_cte` y sus padres ORM reales. Se reutiliza el esquema y generador de datos ficticios de `complemento_orm_real`; `esquema_adicional.json` contiene únicamente DDL, sin filas, obtenido del catálogo Aguaban el 3 de diciembre de 2026. Se eliminaron los contadores AUTO_INCREMENT. Solo se crean las tablas adicionales requeridas por el escenario.

La prueba comprueba el límite de 195 caracteres de la dirección, persistencia sin truncar en modo SQL estricto con folios de 24 y 255 caracteres, normalización, deduplicación, destinatario compartido entre clientes con vínculo propio, rechazo de identificadores ajenos, activación y desactivación, filtro previo a nuevas notificaciones y conservación de vínculos y comprobantes existentes. Un trigger de fallo controlado verifica la reversión de la alta completa cuando falla el receptor. También ejecuta el instalador de permisos: planificación sin escrituras, diario antes del commit, rollback, idempotencia, perfiles explícitos y conservación de permisos revocados.

El resultado exigido es `PASS_CORREOS_CLIENTE_INTEGRACION`, cierre identificado del motor y hashes de fuentes sin cambios. No certifica entrega SMTP, configuración del proveedor, envío real, notificaciones previamente encoladas ni operación fiscal. Esas acciones no se ejecutan.

El alta de clientes se amplía con cuatro escenarios: `com_cliente` y su sucursal heredada reales, guardado de varios correos dentro de la misma transacción, fallo controlado del segundo destinatario con reversión completa, savepoint y reversión externa, y alta nativa sin destinatarios. La configuración de régimen/tipo de persona es ficticia y explícita. El controlador se verifica aparte con dobles: este laboratorio no simula una petición HTTP completa ni certifica la lectura CIF, carga de fotos o integración de calendario.
