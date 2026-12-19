# Administración de clientes por API

El contrato de `/api/v1/clientes` es común a Facturación IVITEC y Facturación 3 de Konsulta. Los registros, catálogos y permisos se obtienen de la instalación que atiende la solicitud.

Obtén un token con `POST /api/sesion` y un objeto JSON con `user` y `password`. Envía `Authorization: Bearer <session_id>` por HTTPS. La API usa la sesión vigente, el usuario y el grupo activos de la instalación. Las decisiones se comprueban de nuevo al escribir o devolver el resultado de un reintento. Para grupos con `solo_mi_info` se aplica la asociación de contactos del sistema.

| Método y recurso | Permiso | Éxito |
| --- | --- | --- |
| GET colección o detalle | `com_cliente/lista` | 200 `registros` o `registro` |
| POST `/validar` | `alta_bd` o `modifica_bd` según operación en `com_cliente` | 200 con avance de captura |
| GET `/catalogos/{catalogo}` | Alguno de `lista`, `alta_bd`, `modifica_bd` en `com_cliente` | 200 catálogo paginado o domicilio por CP |
| POST `/leer-cif` | `com_cliente/alta_bd` | 200 con avance de captura y datos fiscales obtenidos |
| POST colección | `com_cliente/alta_bd` | 201 cliente registrado |
| PATCH o PUT `/{id}` | `com_cliente/modifica_bd` | 200 modificación parcial |
| PATCH `/{id}/estado` | `com_cliente/status` o la acción activa `activa_bd` o `desactiva_bd` que aplique | 200 estado anterior y actual |
| GET `/{id}?incluir=impacto_eliminacion` | `com_cliente/lista` y permiso de eliminación o desactivación | 200 impacto |
| DELETE `/{id}` | `com_cliente/elimina_bd` | 200 eliminación definitiva |
| GET `/{id}/correos` | `com_cliente/correo` o `com_email_cte/lista` | 200 correos del cliente |
| POST `/{id}/correos`, PATCH `/{id}/correos/{correo_id}` | Permiso de lectura de correos y `com_cliente/correo` con `guarda_correo_bd`, o la acción `alta_bd` o `modifica_bd` de `com_email_cte` según método | 201 o 200 |
| DELETE `/{id}/correos/{correo_id}` | Permiso de lectura de correos y `com_cliente/elimina_correo_api` o `com_email_cte/elimina_bd` según la instalación | 200 eliminación del correo |

La asignación de estas acciones se administra con `adm_accion_grupo`. En los dos sitios se verificó la existencia de `com_cliente/status`. IVITEC usa `guarda_correo_bd` para la gestión de correos. En Konsulta 3 están configuradas acciones en `com_email_cte`. Si una instalación carece de una acción de escritura, se debe registrar y asignar por el procedimiento de Seguridad autorizado. La API responde 403 mientras falte el permiso.

`com_cliente/elimina_correo_api` concede la eliminación únicamente desde el recurso REST. Regístrala activa, con seguridad y sin acceso de menú ni vista. En IVITEC se asigna al grupo Administrador Sistema. La API verifica que el correo pertenezca al cliente y devuelve 409 si tiene vínculos que se deben conservar.

## Búsqueda

Los filtros se combinan con AND. `q` busca en RFC, razón social, código, teléfono, nombre comercial si existe y correos si hay permiso de lectura de correos. El filtro explícito `correo` exige ese mismo permiso. La consulta usa EXISTS para evitar duplicados cuando hay varios correos.

- Identificadores exactos positivos en `id`, `dp_municipio_id`, `estado_id`, `pais_id`, `com_tipo_cliente_id`, `cat_sat_regimen_fiscal_id`, `cat_sat_tipo_persona_id` y `cat_sat_uso_cfdi_id`.
- Texto parcial en `codigo`, `razon_social`, `nombre_comercial`, `telefono`, `correo`, `calle` y `colonia`. En los dos sitios inspeccionados el nombre comercial no es una columna de cliente. En instalaciones sin esa columna, su filtro explícito devuelve cero coincidencias.
- `rfc` exacto y `rfc_prefijo` con coincidencia desde el inicio. `cp` conserva sus ceros. `status` acepta `activo` o `inactivo`.
- `fecha_alta_desde`, `fecha_alta_hasta`, `fecha_modificacion_desde`, `fecha_modificacion_hasta` en formato YYYY-MM-DD. Las fechas límite incluyen el día completo.
- `limite` de 1 a 100, por defecto 25. `offset` de 0 a 100000. `orden` admite `id_asc` por defecto, `id_desc`, `nombre_asc`, `nombre_desc`, `fecha_asc` y `fecha_desc`. El ID desempata.

```sh
BASE=https://facturacion.ivitec.mx
curl -fsS -H "Authorization: Bearer $TOKEN" \
  "$BASE/api/v1/clientes?razon_social=industria&limite=5&orden=nombre_asc"
```

```json
{"exito":true,"registros":[{"id":125,"codigo":"CLI-125","razon_social":"INDUSTRIA DE EJEMPLO","cp":"01000","status":"activo"}],"limite":5,"offset":0,"siguiente":null}
```

El detalle conserva los identificadores previos y añade los objetos de catálogo con `id`, `codigo` y `descripcion`, los correos permitidos, la versión y las acciones disponibles. Los correos de cliente vinculados a comprobantes se protegen frente a renombre y eliminación. La eliminación de cliente se bloquea ante relaciones existentes o cuyo esquema no pueda verificarse.

## Captura y constancia

```sh
curl -fsS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"operacion":"alta","datos":{"cp":"01000","razon_social":"INDUSTRIA DE EJEMPLO"}}' \
  "$BASE/api/v1/clientes/validar"
curl -fsS -H "Authorization: Bearer $TOKEN" \
  "$BASE/api/v1/clientes/catalogos/codigos-postales?cp=01000"
curl -fsS -H "Authorization: Bearer $TOKEN" -F documento=@constancia-ficticia.pdf \
  "$BASE/api/v1/clientes/leer-cif"
```

La validación retorna `datos`, `requeridos`, `opcionales`, `faltantes`, `errores`, `invalidos`, `valores_predeterminados`, `valores_sugeridos`, `catalogos`, `dependencias`, `duplicados`, `advertencias` y `listo_para_guardar`. Una captura parcial válida obtiene 200 y lista los siguientes campos que debe aportar el consumidor. En modificación se envía `operacion: "modificacion"`, `id` y opcionalmente `version`. El servicio combina valores en memoria. Los valores por defecto se consultan del sistema y las coincidencias se muestran según alcance.

```json
{"operacion":"modificacion","id":125,"datos":{"numero_interior":null,"telefono":"5512345678"}}
```

Los catálogos admitidos son `tipos-cliente`, `tipos-persona`, `regimenes-fiscales`, `usos-cfdi`, `monedas`, `formas-pago`, `metodos-pago`, `tipos-comprobante`, `paises`, `estados`, `municipios`, `colonias` y `codigos-postales`. Los filtros habilitados incluyen `q`, paginación y los filtros específicos `tipo_persona_id`, `regimen_fiscal_id`, `pais_id`, `estado_id`, `municipio_id` y `cp`, según catálogo. La resolución exacta por CP devuelve todas las ubicaciones y colonias con sus identificadores; `pais` y `estado` se completan cuando hay una sola opción para ese nivel. El catálogo nativo representa la relación de régimen con tipo de persona. En ausencia de una relación nativa de uso CFDI con régimen, la consulta valida el identificador del régimen y devuelve una advertencia.

La lectura de constancia acepta PDF hasta 8 MiB en `multipart/form-data`, extrae el QR y consulta el endpoint autorizado del SAT. Incluye identificación y domicilio cuando existen y devuelve las opciones de régimen fiscal. El archivo se elimina al finalizar y el servicio de lectura carece de efectos de escritura. La API JSON no conserva el documento. No se exporta CURP en esta operación.

## Escritura, versión y reintentos

Envía al POST los campos normalizados de `datos` que correspondan a la captura vigente. `listo_para_guardar` solo refleja la validación de ese momento. El alta vuelve a evaluar requisitos, duplicados y catálogos. La modificación cambia los campos presentes y admite `null` para limpiar campos opcionales según la respuesta de validación. Una baja lógica usa `{"status":"inactivo"}`; la reactivación usa `{"status":"activo"}`. En correo, el campo `correo` es la dirección y el campo `status` permite el cambio explícito cuando procede.

```sh
curl -fsS -X PATCH \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -H "If-Match: $ETAG" -H 'Idempotency-Key: cambio-telefono-001' \
  -H 'X-Correlation-ID: seguimiento-001' -d '{"telefono":"5512345678"}' \
  "$BASE/api/v1/clientes/125"
```

```json
{"exito":true,"mensaje":"Cliente actualizado correctamente.","id":125,"campos_modificados":["telefono"],"version":"<versión opaca de 64 caracteres>"}
```

`ETag` se devuelve en el detalle y en escrituras que conservan el cliente. Reenvía el valor entre comillas en `If-Match`. Es obligatorio en la eliminación definitiva y opcional para los clientes existentes de PATCH y PUT. Una versión desactualizada devuelve 412. La versión refleja también el padrón de correos del cliente. DELETE se envía sin cuerpo y la eliminación con Bearer se realiza por v1.

Si se envía `Idempotency-Key`, los reintentos de un resultado confirmado deben reutilizar la misma clave, la misma versión y los mismos datos. El éxito se guarda en la misma transacción y la repetición pasa por la ACL vigente. Una clave con una solicitud diferente devuelve 409. Las claves se separan por instalación y usuario. `X-Correlation-ID` permite enlazar el resultado con un folio externo. Ambos encabezados admiten de 1 a 120 caracteres alfanuméricos, guiones, puntos, dos puntos y guion bajo.

La auditoría durable registra quién ejecutó la escritura, grupo, instalación, operación, cliente, nombres de campos, resultado y correlación. Para repetir un éxito con clave, se guarda su respuesta protegida en la BD de la instalación. Un error revierte la escritura y su reserva. La protección de RFC serializa las escrituras de la API por base. Se excluyen contraseñas, tokens, cuerpos de solicitudes y constancias fiscales del registro técnico.

## Errores

```json
{"exito":false,"codigo":"DATOS_INVALIDOS","mensaje":"Existen campos que requieren corrección.","errores":[{"campo":"telefono","codigo":"TELEFONO_INVALIDO","mensaje":"Indique un teléfono mexicano de diez dígitos."}]}
```

| HTTP | Códigos de contrato y motivo |
| --- | --- |
| 400 | `SOLICITUD_INVALIDA`, `FILTRO_INVALIDO`, `ETAG_INVALIDO`, `IDEMPOTENCIA_INVALIDA`, `CORRELACION_INVALIDA`; solicitud incorrecta. |
| 401, 403 | `SESION_INVALIDA`, `SIN_PERMISO`, `PERMISO_DENEGADO`, `GRUPO_MODIFICADO`, `HTTPS_REQUERIDO`. |
| 404, 405 | `CLIENTE_NO_ENCONTRADO`, `REGISTRO_NO_ENCONTRADO`, `RECURSO_NO_ENCONTRADO`, `METODO_NO_PERMITIDO`. |
| 409 | `CLIENTE_DUPLICADO`, `CLIENTE_CON_DEPENDENCIAS`, `IDEMPOTENCIA_CONFLICTO`, `CLIENTE_EN_PROCESO`; conflicto de operación. |
| 412 | `VERSION_REQUERIDA`, `VERSION_DESACTUALIZADA`. |
| 413, 415 | `ARCHIVO_DEMASIADO_GRANDE`, `TIPO_NO_SOPORTADO`, `TIPO_ARCHIVO_INVALIDO`. |
| 422 | `DATOS_INVALIDOS` y códigos por campo. El resultado de captura parcial devuelve sus errores en formato de lista. |
| 429 | Límite definido por la política operativa del sitio cuando aplique. |
| 500, 503 | `ERROR_INTERNO`, `RELACIONES_NO_VERIFICADAS`, `ESCRITURA_NO_DISPONIBLE`; servicio o dependencia no disponibles. |

## Operación y reversión

Antes de desplegar, compara las acciones activas, el esquema, los catálogos y los límites de subida de cada sitio, incluidos PHP y el servidor HTTP. En un laboratorio de datos ficticios, aplica `com_cliente_operacion_api.sql` del manifiesto, ejecuta las pruebas de la rama y comprueba las respuestas de autorización. Para constancias se requieren `pdfimages`, `timeout`, `prlimit`, Fileinfo, DOM, cURL y el lector QR de la instalación. Comprueba la salida HTTPS autorizada al SAT con verificación de certificado y nombre y con las suites ECDHE y AES-GCM. El pool dedicado de CIF de Konsulta 3 admite el modo de ejecución delimitado con `exec`. Conserva las restricciones del pool general y configura el límite de carga de 9 MiB únicamente para `/api/v1/clientes/leer-cif`.

El esquema aditivo crea una tabla InnoDB para escrituras y reintentos. La validación del manifiesto usa `python3 tools/migrations/inventory.py validate`. La aplicación del DDL es una operación explícita según el [procedimiento de migraciones](../../tools/migrations/README.md). Mantén los respaldos de aplicación y base de datos y verifica la revisión y el artefacto exactos según el [protocolo de regresión](../regresion/PROTOCOLO.md).

En Konsulta 3 verifica y aplica únicamente la proyección de controladores y ORM que corresponde a su rama. Conserva su configuración y recursos visuales. Si se revierte la aplicación, conserva la tabla de auditoría e idempotencia. Antes de habilitar de nuevo escrituras, considera las operaciones ya confirmadas y conserva sus claves durante la ventana de reintentos.
