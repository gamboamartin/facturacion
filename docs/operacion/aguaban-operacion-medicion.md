# Operación de medición de Aguabán

## Operar desde Facturación

1. Abre **Aguabán → Operación de medición** y busca el punto por código, descripción o serie.
2. Registra el acumulado de cada medidor en su turno. Selecciona la fecha de operación y la hora efectiva. El control de Aguabán y el equipo de contraste del cliente tienen registros independientes. Las cisternas registran altura.
3. Abre el expediente de la lectura y adjunta las fotos o los videos. Los archivos se guardan en un directorio privado. Puedes consultar o descargar los archivos con el permiso correspondiente.
4. Revisa el concentrado. **Diurno** usa mañana y tarde de la misma fecha. **Entre cierres** usa la tarde del día anterior y la de la fecha indicada. **Mensual** concilia los intervalos del periodo con el corte inicial. El caudal de un intervalo usa sus horas efectivas. Un cero es un resultado medido. Un corte ausente queda pendiente.
5. Aclara las diferencias de contraste, revisa las lecturas observadas y registra las sustituciones con las lecturas de retiro e instalación. La tolerancia se configura por punto. Sin una tolerancia configurada, toda diferencia distinta de cero requiere revisión. Una aclaración de contraste conserva el motivo y las lecturas que la originaron.
6. Cierra el periodo cuando esté conciliado. El expediente conserva los cortes, las series, el volumen, la evidencia seleccionable y el usuario responsable. El corte base también se protege ante cambios posteriores.
7. Crea el borrador comercial en **Prefacturas** con el receptor y los conceptos correctos. Vuelve a Medición, selecciona el cierre y asócialo al concepto cuya cantidad coincide con el volumen. Varios cierres pueden asociarse a conceptos distintos del mismo borrador cuando comparten el receptor.
8. Abre **Preparar envío a revisión**. Para cada respaldo seleccionado, indica la etapa y el tipo de documento cuando el proceso lo solicite. Envía el expediente. Operaciones y Contabilidad lo consultan en RF‑04 con sus permisos. Si se devuelve o cambia la versión del borrador, revisa los datos y vuelve a enviar desde Medición.

La agrupación comercial, la tarifa y el reparto de COMA se determinan con las reglas autorizadas del servicio. Las alturas de cisternas se conservan como tales hasta que exista una calibración validada. Cuando la hoja de campo y la guía indiquen horarios distintos, Operaciones debe confirmar las ventanas antes de usarlas para programar recorridos.

## Contrato HTTP

Prefijo `/api/v1/aguaban`. Usa la sesión HTTP de Facturación obtenida por `POST /api/sesion`, con `Authorization: Bearer <session_id>` por HTTPS. La interfaz web y los endpoints llaman los mismos servicios. El grupo determina la acción y el alcance de ruta mediante `adm_accion_grupo`. La acción `todas_rutas` permite el alcance general. Sin ella, el acceso se restringe a las rutas activas asignadas al usuario.

| Método y ruta bajo el prefijo | Acción de grupo | Parámetros |
| --- | --- | --- |
| GET `/puntos` | `lista` | `q`, `limite`, `offset` |
| GET `/concentrados` | `lista` y `reporte` | `desde`, `hasta`, `modo`, `q`, `limite` (hasta 25), `offset`. Volúmenes e intervalos por punto y subtotal de la página |
| GET `/puntos/{id}` | `lista` | Devuelve el punto y los medidores activos |
| GET `/puntos/{id}/lecturas` | `lista` | `desde`, `hasta`, `limite`, `offset` |
| POST `/puntos/{id}/lecturas` | `registrar_lectura` | `uuid`, `medidor_id`, `fecha_programada`, `fecha_lectura_campo`, `turno`, `lectura_actual`, `observaciones` opcional |
| GET `/lecturas/{id}/evidencias` | `lista` | Consulta metadatos y disponibilidad |
| POST `/lecturas/{id}/evidencias` | `adjuntar_evidencia` | `multipart/form-data`, campo único `archivo` |
| GET `/lecturas/{id}/evidencias/{evidencia}` | `descargar_evidencia` | Binario. `ver=1` permite visualización con rangos |
| POST `/lecturas/{id}/revision` | `revisar_lectura` | `accion` = `validar`, `corregir` o `rechazar`; `motivo`; `lectura_actual` cuando se corrige |
| GET `/puntos/{id}/concentrado` | `lista` | `desde`, `hasta`, `modo` = `diurno`, `diario` o `mensual` |
| PATCH `/puntos/{id}/tolerancia` | `configurar_medicion` | `tolerancia_m3` decimal |
| POST `/puntos/{id}/aclaraciones` | `resolver_intervalo` | `fecha`, `modo`, `huella` del concentrado y `motivo` |
| POST `/puntos/{id}/sustituciones` | `registrar_sustitucion` | `lectura_retiro_id`, `lectura_instalacion_id`, `motivo` |
| GET `/puntos/{id}/cierres` | `lista` | `limite`, `offset` |
| POST `/puntos/{id}/cierres` | `cerrar_periodo` | `desde`, `hasta`, `observaciones` opcional |
| GET `/cierres/{id}` | `lista` | Consulta el expediente congelado |
| GET `/puntos/{id}/prefacturas` | `preparar_prefactura` y lista nativa | Hasta 30 borradores del receptor del punto |
| GET `/cierres/{id}/prefactura` | `enviar_prefactura` | Asociación, etapas configuradas y respaldos elegibles |
| POST `/cierres/{id}/prefactura` | `preparar_prefactura` y permiso nativo de alta o modificación | `prefactura_id`, `partida` comenzando en 1. También admite `captura` con la cabecera comercial y un solo concepto para crear el borrador y asociarlo en la misma transacción |
| POST `/cierres/{id}/solicitud` | `enviar_prefactura` y envío nativo | `asignaciones`, objeto con ID de evidencia como clave y `etapa` y `documento_codigo` en el valor |

Los cuerpos de escritura son JSON salvo el adjunto. Los periodos usan `AAAA-MM-DD`, los horarios se interpretan en `America/Mexico_City` y las cantidades decimales se envían como cadenas para conservar precisión. Los listados admiten de 1 a 100 filas y devuelven `registros` y `siguiente`. Las creaciones devuelven HTTP 201 y los reintentos reconocidos HTTP 200. La API devuelve `exito` y un `mensaje` en errores de autenticación, permisos, alcance, validación o conflicto. La descarga autorizada es binaria.

Al crear la prefactura desde el cierre, el servidor toma la cantidad del volumen autorizado y valida el receptor contra el punto antes de confirmar la transacción. Si el cierre ya tiene una asociación, el cliente puede recuperarla con GET.

```sh
curl -H "Authorization: Bearer $SESION" \
  "$BASE/api/v1/aguaban/puntos/48/concentrado?desde=2026-12-01&hasta=2026-12-07&modo=diario"

curl -H "Authorization: Bearer $SESION" -H 'Content-Type: application/json' \
  --data '{"uuid":"10000000-0000-4000-8000-000000000001","medidor_id":7,"fecha_programada":"2026-12-01","fecha_lectura_campo":"2026-12-01T08:10","turno":"manana","lectura_actual":"101.250"}' \
  "$BASE/api/v1/aguaban/puntos/48/lecturas"

curl -H "Authorization: Bearer $SESION" -F 'archivo=@foto-de-prueba.jpg' \
  "$BASE/api/v1/aguaban/lecturas/12/evidencias"
```

## Instalación en un ambiente autorizado

1. Verifica la migración de puntos y roles, y las tablas de Prefacturas y RF‑04. Respalda datos, configuración y revisión de Git.
2. Crea un directorio privado, absoluto y canónico, escribible por PHP. Establece `AGUABAN_MEDICION_STORAGE` o `path_evidencias_medicion` en la configuración privada. Se admiten JPG, PNG, WebP y MP4. Ajusta por separado los límites de PHP y del servidor web según `AGUABAN_MEDICION_MAX_BYTES`. Para el expediente RF‑04 aplica además su límite por archivo y por envío.
3. Ejecuta el plan de `tools/migrations/aguaban_operacion_medicion.php` indicando la raíz y base exactas. Aplica con confirmación explícita del entorno y servidor o con el operador DBA local sobre la misma clase. En una instalación inicial se crea la sección bajo el menú Aguabán y se asigna al grupo Administrador Sistema existente. En reintentos se conservan las asignaciones administradas.
4. Verifica las acciones del catálogo, una captura y sus evidencias ficticias, el cierre con y sin incidencias y el expediente de prefactura. Prueba el contrato HTTP directamente, con usuarios permitidos y denegados.

Para revertir, vuelve primero a la revisión anterior y deshabilita la sección si ya recibió uso. Conserva las evidencias privadas y las tablas nuevas para conciliación. Solo retira el esquema o las filas nuevas tras verificar que el ambiente no ha registrado operaciones que deban conservarse.
