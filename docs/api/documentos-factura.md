# Documentos y correo de facturas

Contrato de Facturación IVITEC y Facturación 3 de Konsulta para `/api/v1/facturas/{id}`. El ID es el entero positivo que devuelve la consulta de facturas. Obtén la sesión con `POST /api/sesion` y envía `Authorization: Bearer <session_id>` en cada petición.

| Método y ruta | Acciones activas de `fc_factura` en el grupo | Respuesta HTTP 200 |
| --- | --- | --- |
| `GET /api/v1/facturas/{id}/pdf` | `lista` y `genera_pdf` | PDF binario, `Content-Type: application/pdf` |
| `GET /api/v1/facturas/{id}/xml` | `lista` y `descarga_xml` | XML timbrado original, `Content-Type: application/xml` |
| `GET /api/v1/facturas/{id}/correos` | `envia_cfdi` | JSON con destinatarios y disponibilidad |
| `POST /api/v1/facturas/{id}/correos` | `envia_cfdi` | JSON con confirmación e ID de la factura |

Todas las operaciones respetan la visibilidad del comprobante y excluyen las plantillas. Las descargas indican el nombre del archivo en `Content-Disposition` y solicitan que el cliente no lo conserve en caché. El PDF usa el renderizador del sitio y se descarta después de responder. El XML se devuelve sin transformación tras verificar el timbre contra el UUID de la factura.

## Descargar

```sh
base=https://facturacion.ivitec.mx
curl --fail-with-body -H "Authorization: Bearer $SESION" \
  -H 'Accept: application/pdf' -o factura-4983.pdf "$base/api/v1/facturas/4983/pdf"
curl --fail-with-body -H "Authorization: Bearer $SESION" \
  -H 'Accept: application/xml' -o factura-4983.xml "$base/api/v1/facturas/4983/xml"
```

## Consultar y enviar

```sh
curl --fail-with-body -H "Authorization: Bearer $SESION" \
  -H 'Accept: application/json' "$base/api/v1/facturas/4983/correos"
curl --fail-with-body -X POST -H "Authorization: Bearer $SESION" \
  -H 'Accept: application/json' "$base/api/v1/facturas/4983/correos"
```

```json
{
  "exito": true,
  "factura_id": 4983,
  "destinatarios": [{"correo": "cliente@ejemplo.com"}],
  "puede_enviar": true
}
```

La consulta de destinatarios usa los vínculos activos de la factura y los correos activos del cliente. `puede_enviar` se calcula para el momento de la consulta. Devuelve `false` si falta el timbre, el XML válido o los destinatarios, si el envío ya se confirmó o si existe un intento que requiere revisión. El POST vuelve a validar los datos y no acepta direcciones de la solicitud.

El POST utiliza la notificación nativa con PDF y XML de la factura y los adjuntos adicionales del sistema. Un reintento después de un envío confirmado devuelve el mismo éxito sin enviar otro correo. Una entrega parcial segura se retoma desde la misma notificación. Si cambia el conjunto de adjuntos o destinatarios de una notificación pendiente, la operación requiere revisión antes de continuar.

```json
{"exito": true, "id": 4983}
```

Los errores se devuelven como JSON. HTTP 401 indica sesión inválida o expirada, 403 falta de permiso, 404 factura fuera del alcance o archivo no disponible, 405 método no permitido y 409 un estado que impide completar la operación. Un fallo de infraestructura devuelve 503.

```json
{"exito": false, "mensaje": "La factura no tiene destinatarios activos"}
```

El envío requiere el esquema existente de correo seguro, `fc_correo_intento` y `fc_correo_evento`. La prueba HTTP aislada se ejecuta con `python3 pruebas/documentos_factura_api/ejecutar.py`. Usa documentos ficticios, MySQL local y un doble de entrega.
