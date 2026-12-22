# API REST para preparar y consultar la emisión de facturas

El contrato candidato usa `/api/v1` en IVITEC y Konsulta 3. La sesión se obtiene en `POST /api/sesion`. A continuación, cada operación requiere HTTPS, `Authorization: Bearer <sesión>` y los permisos vigentes en `adm_accion_grupo`. Los identificadores de catálogos se consultan en cada instalación.

Para las rutas preexistentes de factura se selecciona el contrato ampliado con `X-Contrato-Emision: 1`. La selección conserva la compatibilidad de consumidores del contrato original. Las operaciones fiscales del contrato original siguen integrándose con sus controles nativos.

[Contrato OpenAPI 3](emision-facturas.openapi.json)

## Consultas y validaciones

| Método y recurso | Permisos principales | Resultado |
| --- | --- | --- |
| `GET /facturas/capacidades` | `fc_factura/lista` | Habilitación efectiva del contrato y permisos fiscales nativos separados |
| `GET /facturas/configuracion` | Lista, alta o modificación de facturas | Emisor, serie, CSD público, lugar de expedición, PAC configurado y bloqueos |
| `GET /facturas/catalogos/{nombre}` | Lista, alta o modificación de facturas | Registros activos, paginación y opciones fiscales |
| `GET /clientes/{id}/sucursales` y `GET /clientes/{id}/datos-facturacion` | Captura de facturas más `com_cliente/lista` y alcance del cliente | Sucursales activas, datos fiscales y sugerencias |
| `POST /facturas/validar` | `alta_bd` o `modifica_bd` según operación | Requeridos, faltantes, errores y valores de referencia |
| `GET /facturas/{id}/resumen` | `lista`; `relaciones` para consultar las relacionadas | Cabecera, receptor, partidas paginadas, totales, aprobación y versión |
| `POST /facturas/{id}/partidas/validar` | `lista` y acción de partida correspondiente | Partida proyectada y totales simulados |
| `POST /facturas/{id}/recalcular` | Consulta y modificación de partidas | Diferencias en simulación y aplicación confirmada |
| `GET /facturas/{id}/aprobacion`, `POST /facturas/{id}/aprobaciones` y `GET /facturas/{id}/aprobaciones/{id_solicitud}` | `lista` y el acceso que corresponda en el proceso nativo | Estado, envío y decisión cuando la instalación tiene el módulo |
| `POST /facturas/{id}/duplicar` con encabezado de contrato | `lista`, `alta_bd`, `alta_partida_bd`; relación 04 según permisos de relaciones | Borrador con folio nuevo y recálculo de precios desde el catálogo, con relación opcional al original |
| `POST /facturas/{id}/prevalidar` | `lista`, `timbra_xml` | Revisión fiscal de solo lectura, ETag y referencia vinculada al actor y al CFDI efectivo |
| `GET /facturas/{id}/timbrados` con el encabezado de selección; `GET /timbrados/{operacion_id}` | `lista` | Estado acreditado por el intento y sello locales |
| `POST /facturas/{id}/cancelaciones/validar` y `POST /facturas/{id}/sustituciones/validar` | `lista`, `cancela_bd` | Motivos, dependencias, sustituto y bloqueos, sin envío |
| `GET /facturas/{id}/cancelaciones` y `GET /cancelaciones/{operacion_id}/acuse` | `lista`, `verifica_cancelacion` | Solicitudes locales y acuse XML cuando existe y coincide con el UUID |
| `GET /facturas/{id}/historial` | `lista`, `historial_emision_api` | Cambios confirmados mediante la API de borradores |

Catálogos disponibles: `emisores`, `certificados`, `series`, `lugares-de-expedicion`, `formas-pago`, `metodos-pago`, `monedas`, `tipos-cambio`, `usos-cfdi`, `regimenes-fiscales`, `tipos-comprobante`, `exportaciones` y `tipos-relacion`. Usan `id`, `q`, `limite` y `offset`. Los catálogos con dependencias aceptan el identificador asociado. La compatibilidad de Uso CFDI y régimen fiscal requiere una fuente de datos vigente adicional en los esquemas que carezcan de esa relación.

```bash
curl -sS "$BASE/api/v1/facturas/validar" \
  -H 'Authorization: Bearer SESION_FICTICIA' \
  -H 'Content-Type: application/json' \
  --data '{"operacion":"alta","datos":{}}'

curl -sS "$BASE/api/v1/facturas/123/partidas/validar" \
  -H 'Authorization: Bearer SESION_FICTICIA' \
  -H 'Content-Type: application/json' \
  --data '{"operacion":"alta","datos":{"com_producto_id":100,"cantidad":"2"}}'
```

La captura inicial requiere `fc_csd_id`, `com_sucursal_id`, `cat_sat_forma_pago_id`, `cat_sat_metodo_pago_id`, `cat_sat_moneda_id`, `com_tipo_cambio_id` y `cat_sat_uso_cfdi_id`. El resultado indica las opciones adicionales y el origen de sus valores.

## Cambios de borrador

El contrato de alta o edición usa `Idempotency-Key` de 1 a 120 caracteres alfanuméricos o `_.:-`, con unicidad por usuario y base de datos. Una clave confirmada devuelve la respuesta original al repetir la misma operación con los mismos datos y la misma versión. Un cambio de contenido devuelve `409 IDEMPOTENCIA_CONFLICTO`. Las ediciones, retiros de partidas y relaciones deben incluir en `If-Match` el `ETag` fuerte obtenido mediante `GET /facturas/{id}` con el mismo contrato o mediante el resumen. Se devuelve `412` si falta la versión vigente. `X-Correlation-ID` permite asociar la operación a una referencia externa. Los importes se devuelven en cadenas.

```bash
curl -sS -X PATCH "$BASE/api/v1/facturas/123" \
  -H 'Authorization: Bearer SESION_FICTICIA' \
  -H 'X-Contrato-Emision: 1' \
  -H 'Idempotency-Key: borrador-ficticio-123-observaciones' \
  -H "If-Match: $ETAG" \
  -H 'Content-Type: application/json' \
  --data '{"observaciones":"Referencia de prueba"}'
```

Para descartar, envía `DELETE /facturas/{id}` con `X-Contrato-Emision: 1`, `X-Confirmar-Descarte: 1`, `If-Match` e `Idempotency-Key`. El registro queda inactivo y conserva su folio y relaciones. El listado ampliado por etapa ALTA muestra los borradores activos.

Para recalcular, primero envía `{"simular":true}` a `POST /facturas/{id}/recalcular`. El resultado incluye las opciones revisadas, `ETag` y `referencia_recalculo`. Envía después las mismas opciones con `simular:false`, `confirmar:true`, la referencia, `If-Match` e `Idempotency-Key`. Para sustituir precios almacenados por el precio automático, indica sus identificadores en `restaurar_precios` en ambas solicitudes y usa una cuenta con `precio_manual_api`. El recálculo mantiene los IDs de las partidas y cancela la transacción si los totales escritos difieren de la revisión confirmada.

Las partidas reutilizan el cálculo de precio, impuestos y descuento. El precio manual requiere `fc_factura/precio_manual_api`. El descuento directo o porcentual requiere `fc_factura/descuento_partida_api`. Los dos ajustes generan datos de auditoría con su motivo. Los cambios de CSD, sucursal, serie o folio quedan bloqueados en esta entrega para verificar el cambio de identidad y evitar conservar destinatarios o numeración anteriores.

## Errores y estados

```json
{"exito":false,"codigo":"VERSION_DESACTUALIZADA","mensaje":"La factura cambió. Consulta la versión vigente."}
```

| HTTP | Uso |
| --- | --- |
| 400 | Filtros, referencias o encabezados de solicitud inválidos |
| 401 / 403 | Sesión inválida o falta de la acción requerida |
| 404 | Factura, catálogo, intento o recurso no visible |
| 409 | Clave reutilizada con otra solicitud, intento en curso, acuse pendiente o transición bloqueada |
| 412 | Falta de versión o versión anterior |
| 422 | Datos del encabezado o de una partida incompatibles |
| 503 | Módulo, migración o capacidad fiscal sin disponibilidad |

El identificador de timbrado sigue el formato `TIM-{factura_id}-{intento_nativo}`. Un envío guardado sin respuesta alcanza `ENVIADO` o `POR_VERIFICAR`. Solo se informa `TIMBRADO` cuando el UUID local y el sello vinculado acreditan el resultado. El acuse se entrega en `application/xml`. Solo se entrega el acuse cuyo UUID corresponde al de la solicitud.

## Confirmación de timbrado y cancelación

Selecciona el contrato nuevo con `X-Contrato-Emision: 1`. Ambas confirmaciones exigen el `ETag` de su validación y una `Idempotency-Key` propia. Son operaciones distintas con referencias distintas.

```bash
curl -sS "$BASE/api/v1/facturas/123/timbrados" \
  -H 'Authorization: Bearer SESION_FICTICIA' -H 'X-Contrato-Emision: 1' \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: timbre-prueba-123' \
  -H "If-Match: $ETAG_DE_PREVALIDAR" \
  --data "{\"referencia_revision\":\"$REFERENCIA_REVISION\"}"
```

La prevalidación acepta `{}` o un objeto con `version`. El envío aplica la política de aprobación nativa y vuelve a comprobar los valores usados para construir el CFDI antes de solicitar al PAC. Consulta `GET /timbrados/{operacion_id}` para recuperar intentos pendientes. Una clave repetida recupera la operación nativa vinculada.

La prevalidación de cancelación acepta motivo, UUID y UUID de sustitución. Si `listo_para_solicitar` es verdadero, devuelve `version`, `referencia_confirmacion` e interfaz. Para solicitarla envía los mismos datos con `version: "v1"`, `confirmar: true` y la referencia de confirmación. El ETag va en `If-Match`. Los reintentos idénticos recuperan el mismo folio de cancelación y sus estados. El seguimiento y el acuse quedan vinculados con ese folio.

```json
{
  "motivo": "02",
  "uuid": "00000000-0000-4000-8000-000000000001",
  "uuid_sustitucion": null,
  "version": "v1",
  "confirmar": true,
  "referencia_confirmacion": "REFERENCIA_DE_LA_PREVALIDACION"
}
```

Para enviar a aprobación usa `{"operacion":"enviar","revision_prefactura":1,"motivo":"Corrección ficticia"}`. Para una decisión, envía la operación `aprobar` o `devolver` con `solicitud_id`, `revision`, `etapa` y `observaciones`. El motor nativo comprueba el vínculo de la solicitud con la factura, las etapas, la separación de funciones y las evidencias. La instalación debe tener los servicios y la configuración del módulo.

## Estado de entrega y preparación de despliegue

La vista previa PDF se informa como indisponible. La auditoría incluye escrituras de borrador y claves de confirmación. En Konsulta 3, las solicitudes nuevas de timbrado pueden recuperarse por la auditoría de la API aun cuando el intento ya no esté en la tabla nativa. Los intentos de la interfaz web histórica que fueron reemplazados antes de guardar auditoría no se pueden reconstruir. El módulo de aprobación se utiliza cuando esté instalado y su política se aplica al emitir.

Para preparar un entorno aislado, planificar y aplicar `tools/migrations/emision_facturas_api.php` con el esquema de destino y un diario privado. Verificar el esquema existente de precios, timbrado y cancelación. En el laboratorio usar solo servicios simulados. Registrar las acciones API nuevas bajo `fc_factura`; administrar sus asignaciones mediante acción por grupo. Cada instalación debe comprobar con datos ficticios el comportamiento del esquema y de sus dependencias instaladas. La regresión incluye `python3 pruebas/regresion/ejecutar_phpunit.py` y la integración HTTP aislada `python3 pruebas/emision_api/ejecutar.py`. Antes de desplegar, verificar la batería completa registrada y los casos de aceptación fiscal del documento de requisitos.

La reversión debe restaurar la revisión previa de la interfaz conservando las filas de `fc_emision_operacion_api` para trazabilidad. Konsulta 3 usa su propia rama, proyección y configuración. El cambio carece de dependencias nuevas de Composer y de archivos visuales.
