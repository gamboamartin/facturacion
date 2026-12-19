# API REST para preparar y consultar la emisión de facturas

El contrato candidato usa `/api/v1` en IVITEC y Konsulta 3. La sesión se obtiene en `POST /api/sesion`. A continuación, cada operación requiere HTTPS, `Authorization: Bearer <sesión>` y los permisos vigentes en `adm_accion_grupo`. Los identificadores de catálogos se consultan en cada instalación.

Para las rutas preexistentes de factura se selecciona el contrato ampliado con `X-Contrato-Emision: 1`. La selección conserva la compatibilidad de consumidores del contrato original. Las operaciones fiscales del contrato original siguen integrándose con sus controles nativos.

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
| `POST /facturas/{id}/recalcular` | Consulta y modificación de partidas | Diferencias en simulación |
| `GET /facturas/{id}/aprobacion` | `lista` y el acceso que corresponda en el proceso nativo | Estado vigente de la revisión |
| `POST /facturas/{id}/prevalidar` | `lista`, `timbra_xml` | Diagnóstico preliminar sin referencia para emitir |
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

## Estado de entrega y preparación de despliegue

La revisión es candidata para laboratorio. El nuevo contrato fiscal mantiene bloqueados el timbrado confirmado y la solicitud de cancelación. Quedan por completar la validación fiscal con referencia de revisión, la aprobación operativa vía API, el recálculo aplicado, la duplicación y el descarte con conservación de folio, y la conciliación contra un PAC de pruebas. La vista previa PDF se informa como indisponible. La auditoría nueva cubre las escrituras confirmadas de borrador por API. El historial de cancelación y la recuperación de intentos usan sus registros nativos.

Para preparar un entorno aislado, aplicar `tools/migrations/sql/fc_emision_operacion_api.sql` y verificar el esquema existente de precios, timbrado y cancelación. Registrar las acciones API nuevas bajo `fc_factura`; administrar sus asignaciones mediante acción por grupo. Cada instalación debe comprobar con datos ficticios el comportamiento del esquema y de sus dependencias instaladas. La regresión incluye `python3 pruebas/regresion/ejecutar_phpunit.py` y la integración HTTP aislada `python3 pruebas/emision_api/ejecutar.py`. Antes de desplegar, verificar la batería completa registrada y los casos de aceptación fiscal del documento de requisitos.

La reversión debe restaurar la revisión previa de la interfaz conservando las filas de `fc_emision_operacion_api` para trazabilidad. Konsulta 3 usa su propia rama, proyección y configuración. El cambio carece de dependencias nuevas de Composer y de archivos visuales.
