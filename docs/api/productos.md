# Productos y precios por API

Facturación IVITEC y Facturación 3 de Konsulta usan el mismo contrato de productos. Cada instalación resuelve sus propios identificadores de producto, cliente y catálogos. Obtén la sesión con `POST /api/sesion` y envía `Authorization: Bearer <session_id>` por HTTPS.

## Recursos y permisos

La autorización usa las acciones de `com_producto` y sus relaciones en `adm_accion_grupo`. Si se indica un cliente, también se comprueba `com_cliente/lista` y su alcance. Enviar una clave de idempotencia o una versión nunca concede permisos.

| Método y recurso relativo a `/api/v1/productos` | Acciones requeridas |
| --- | --- |
| GET colección, detalle y catálogo | `lista`. Los catálogos de captura también admiten `alta_bd` o `modifica_bd`. |
| GET `/capacidades` | Sesión vigente. La respuesta calcula las acciones efectivas y la disponibilidad del esquema. |
| POST `/validar` | `alta_bd` o `modifica_bd`, según la operación. |
| POST colección, PATCH o PUT `/{id}` | `alta_bd` o `modifica_bd`, respectivamente. |
| PATCH `/{id}/estado` | `estado_producto_api` o `status`. |
| GET `/{id}?incluir=impacto_eliminacion` | `lista` y permiso de estado o eliminación. |
| DELETE `/{id}` | `elimina_bd` y versión vigente. Si existen dependencias incompatibles, devuelve 409. |
| GET `/{id}/precios`, GET `/{id}/precios/{precio_id}`, GET `/{id}/precio-aplicable`, POST `/{id}/precios/validar` | `lista` y `aplicar_precio`. |
| POST `/{id}/precios`, PATCH `/{id}/precios/{precio_id}`, PATCH del estado a activo | `lista`, `aplicar_precio` y `aplicar_precio_bd`. |
| PATCH `/{id}/precios/{precio_id}/estado` para desactivar | `lista`, `aplicar_precio` y `desactivar_precio_bd`. |
| GET `/{id}/impuestos` | `lista`. |
| POST `/{id}/impuestos/validar`, PATCH `/{id}/impuestos` | `modifica_bd`. |
| GET `/{id}/historial` | `lista` e `historial_producto_api`. |

La alta responde 201 y una modificación confirmada responde 200. Las validaciones regresan campos faltantes, errores y advertencias sin guardar. Un 403 significa que la acción o el alcance requerido no están habilitados para la sesión.

## Búsqueda y catálogos

La colección acepta `id`, `q`, `codigo`, `codigo_parcial`, `descripcion`, `codigo_sat`, `codigo_sat_parcial`, `com_tipo_producto_id`, `cat_sat_cve_prod_id`, `cat_sat_unidad_id`, `cat_sat_obj_imp_id`, `cat_sat_conf_imps_id`, `precio`, `precio_min`, `precio_max`, `precio_cero`, `status`, `com_cliente_id`, `com_tipo_cliente_id`, `con_precio_especial`, `con_precio_vigente`, `vigencia_desde`, `vigencia_hasta`, `fecha_alta_desde`, `fecha_alta_hasta`, `fecha_modificacion_desde`, `fecha_modificacion_hasta`, `sin_configuracion_fiscal`, `orden`, `limite` y `offset`.

`q` agrupa código, descripción y clave SAT. Los filtros específicos se combinan con AND. Los importes de colección filtran el precio base. Los filtros por cliente, tipo o vigencia consultan relaciones de precios y requieren permiso de consulta de precios. Los nombres de filtro, booleanos y ordenamientos inválidos devuelven 400. Las fechas se envían como AAAA-MM-DD.

Ordenamientos válidos: `id_asc`, `id_desc`, `codigo_asc`, `codigo_desc`, `descripcion_asc`, `descripcion_desc`, `precio_asc`, `precio_desc`, `fecha_asc` y `fecha_desc`. ID desempata el orden. Para preservar el contrato previo se conserva el límite general predeterminado de 25. Los consumidores nuevos envían `limite=5`. El máximo es 100 y `siguiente` indica el próximo desplazamiento cuando se encuentra un registro adicional.

En `/catalogos/{nombre}` están `tipos-producto`, `claves-sat`, `unidades`, `objetos-impuesto`, `configuraciones-impuestos`, `tipos-impuesto`, `tipos-factor`, `factores` y `tipos-cliente`. Admiten búsquedas por `id`, `codigo`, `descripcion`, `q` y paginación. Consulta los catálogos de la instalación antes de guardar.

## Validación, protección de escrituras e historial

Para capturar un producto envía a `POST /validar` `{"operacion":"alta","datos":{}}`. Para simular una modificación incluye `id` y, si ya consultaste el detalle, su `version`. La respuesta describe los requisitos y si los datos están listos. PATCH conserva los campos omitidos y PUT conserva la semántica de los consumidores existentes. El código SAT textual se deriva de la clave activa.

El detalle y las escrituras devuelven una versión opaca. Envía el valor entre comillas en `If-Match`. Es obligatorio al cambiar el estado, modificar impuestos o eliminar el producto. En PATCH o PUT de producto se admite omisión para conservar consumidores existentes. Una versión desactualizada devuelve 412.

Envía una clave única en `Idempotency-Key` para reconciliar reintentos de escritura. La misma clave y la misma solicitud devuelven la operación confirmada tras verificar de nuevo la ACL. La misma clave con datos distintos devuelve 409. La auditoría conserva el producto, el actor y su grupo, el resultado y el estado anterior y posterior, incluso después de eliminar el producto. El historial de esta API empieza con las operaciones registradas por el servicio. Puede filtrar por fecha, `usuario_id` y `operacion`. En producción no se escriben registros de prueba.

La baja lógica conserva las relaciones del producto. El borrado definitivo vuelve a verificar dependencias en una transacción serializable. Si no puede verificar el esquema, devuelve 503. Las configuraciones fiscales regenerables se eliminan únicamente por el procedimiento nativo cuando el producto no tiene vínculos protegidos.

## Precios e impuestos

El precio aplicable respeta la precedencia de facturación en ambos sitios.

1. Precio especial por cliente y vigencia.
2. Precio especial anterior por cliente.
3. Precio por tipo de cliente.
4. Precio general por vigencia.
5. Precio base.

El cálculo usa el calendario de Ciudad de México. La fecha inicial de las vigencias es obligatoria, la final es opcional y ambas son inclusivas. El cero es válido. El importe se expresa como cadena decimal y se rechazan valores negativos. Si faltan datos para reconstruir un precio anterior, la simulación indica que utilizó la configuración disponible.

Los identificadores REST de precio son `base`, `tipo_cliente:<id>`, `cliente:<id>`, `general_vigencia:<id>` y `cliente_vigencia:<id>`. Una creación de precio base modifica un registro existente y exige la versión de `base`. PATCH y cambios de estado para otros precios usan el ETag del precio individual. Las vigencias que ya pudieron intervenir en un cálculo se conservan como historial. Programa otra vigencia para introducir un cambio posterior.

La consulta de precios permite filtrar por `tipo`, `com_cliente_id`, `com_tipo_cliente_id`, `status`, `estado_vigencia`, `fecha_desde`, `fecha_hasta`, `limite` y `offset`. Para simular un cambio, envía el tipo y precio propuesto a `/{id}/precios/validar`. Guarda posteriormente en `/{id}/precios` o en el recurso individual. El guardado repite las validaciones y bloquea el producto mientras comprueba solapamientos.

La configuración fiscal de un producto se selecciona mediante objeto de impuesto y configuración activa del catálogo. La simulación muestra trasladados, retenidos, elementos agregados o retirados y dependencias. La escritura usa el método existente de regeneración. El precio aplicable usa los impuestos que corresponden al precio y a su configuración fiscal, sin crear una partida ni un comprobante.

## Ejemplos de consumo

```sh
BASE=https://facturacion.ivitec.mx
curl -fsS -H "Authorization: Bearer $TOKEN" \
  "$BASE/api/v1/productos?descripcion=servicio&status=activo&precio_min=100&limite=5"

curl -fsS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"operacion":"alta","datos":{"codigo":"SERV001","descripcion":"SOPORTE QA"}}' \
  "$BASE/api/v1/productos/validar"

curl -fsS -H "Authorization: Bearer $TOKEN" \
  "$BASE/api/v1/productos/100/precio-aplicable?com_cliente_id=150&fecha=2027-01-01&cantidad=2"

curl -fsS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"operacion":"alta","tipo":"cliente_vigencia","com_cliente_id":150,"precio":"1200.00","fecha_inicio":"2027-01-01"}' \
  "$BASE/api/v1/productos/100/precios/validar"
```

```json
{"exito":false,"codigo":"PRODUCTO_CON_DEPENDENCIAS","mensaje":"El producto tiene registros relacionados que deben conservarse."}
```

## Activación y reversión

Verifica `precios_producto_vigencia.sql`, `com_producto_precio_estado.sql` y `com_producto_operacion_api.sql` y conserva las tablas anteriores de precio. En Konsulta 3 instala las acciones de vigencia y proyecta solamente los archivos del módulo, los dos puntos de consumo nativo y la entrada REST. En cada sitio, activa las acciones nuevas `estado_producto_api` e `historial_producto_api` como acciones de API con seguridad activa. Asigna por acción y grupo, y deja evidencia de qué grupos recibieron permisos.

Para revertir, recupera el respaldo de código y revierte únicamente las asignaciones creadas por el despliegue. Conserva las tablas aditivas y sus filas para preservar precios programados, auditoría y reintentos ya confirmados. Comprueba la instalación exacta con la batería registrada y pruebas de integración ficticias antes de activar.
