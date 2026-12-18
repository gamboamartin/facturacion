# Búsqueda avanzada de facturas

## Contrato

`GET /api/v1/facturas` consulta el listado. `GET /api/v1/facturas/{id}` consulta una factura y devuelve `registro`. Se conserva `GET /api/facturas?id=...` y `GET /api/facturas?folio=...` con el contrato anterior. Las URLs base para el despliegue son [Facturación IVITEC](https://facturacion.ivitec.mx) y [Facturación 3 de Konsulta](https://facturacion3.konsulta.ivitec.mx).

Obtener la sesión con `POST /api/sesion`. Enviar `Authorization: Bearer <session_id>` y `Accept: application/json`. El recurso requiere la acción activa `fc_factura → lista` en `adm_accion_grupo`, como el listado existente. Las consultas conservan la exclusión de plantillas. La revisión del listado y de su modelo encontró autorización de sección por grupo y ningún filtro por empresa, sucursal o propietario configurado para facturas en los dos entornos revisados. El agrupamiento `solo_mi_info` estaba inactivo para los grupos que tenían permiso de listado en ambas bases. El mismo permiso da acceso al listado del sitio correspondiente. Los filtros son criterios de búsqueda y la API deriva la identidad exclusivamente de la sesión.

## Parámetros

| Parámetro | Tipo | Validación y comportamiento |
|---|---|---|
| `folio` | Texto, hasta 255 caracteres | Folio exacto. Conserva los ceros iniciales. Incompatible con `folio_parcial`. |
| `folio_parcial` | Texto, hasta 255 caracteres | Coincidencia literal en cualquier posición. Conserva los ceros iniciales. |
| `serie` | Texto, hasta 255 caracteres | Serie exacta. |
| `uuid` | UUID, 36 caracteres | Formato hexadecimal de cinco segmentos. Coincidencia exacta. |
| `cliente` | Texto, hasta 255 caracteres | Fragmento literal de la razón social del receptor. La intercalación del catálogo en ambos sitios ignora mayúsculas y minúsculas. |
| `cliente_id` | Entero positivo | ID de `com_cliente`. |
| `rfc` | Texto, de 1 a 13 caracteres | RFC o prefijo del RFC del receptor. Acepta letras, dígitos, `Ñ` y `&`. Se normaliza a mayúsculas. |
| `fecha_desde` | Fecha `YYYY-MM-DD` | Desde el inicio del día indicado. |
| `fecha_hasta` | Fecha `YYYY-MM-DD` | Incluye el día completo mediante un límite exclusivo al inicio del siguiente. |
| `etapa` | Texto, hasta 255 caracteres | Etapa exacta. Debe figurar en una transición activa de Facturas. |
| `total_min` | Decimal no negativo | Límite inferior inclusive. Hasta 61 dígitos enteros y cuatro decimales. |
| `total_max` | Decimal no negativo | Límite superior inclusive. Hasta 61 dígitos enteros y cuatro decimales. |
| `orden` | Texto | `id_asc` (predeterminado), `id_desc`, `fecha_asc` o `fecha_desc`. En empates de fecha, ID en el mismo sentido. |
| `limite` | Entero | Predeterminado 25. Intervalo de 1 a 100. |
| `offset` | Entero | Predeterminado 0. Intervalo de 0 a 100000. |
| `{id}` | Entero positivo en la ruta | La consulta individual devuelve un registro o HTTP 404. Como en la versión anterior, ignora el desplazamiento. |

Todos los filtros se aplican mediante AND. Los rangos de fecha e importe aceptan solo uno de sus extremos y rechazan intervalos invertidos. Las fechas se comparan en la hora civil guardada por la aplicación. Los totales se comparan en la moneda original con escala de cuatro decimales. La API rechaza parámetros desconocidos, repetidos, vacíos, no escalares o con caracteres de control. Elimina espacios exteriores. Codificar `%`, `_`, `!` y `&` al construir la URL. En las búsquedas parciales, `%` y `_` se tratan como texto literal.

La consulta pide `limite + 1` filas y utiliza la adicional para decidir si devuelve `siguiente`. El valor es `null` si no hay otra página dentro del máximo admitido. Los desplazamientos son estables si el conjunto permanece estable. Las altas y cambios entre peticiones pueden mover los resultados de una página a otra.

### Etapas

Valores observados en la configuración vigente. El servicio consulta el catálogo local en cada petición que incluye el filtro `etapa`.

| Sitio | Valores |
|---|---|
| Facturación IVITEC | `ALTA`, `TIMBRADO`, `PETICION CANCELADO`, `CANCELADO` |
| Facturación 3 de Konsulta | `ALTA`, `TIMBRADO`, `CANCELADO` |

## Ejemplos cURL

Definir `BASE` con la URL del sitio y `TOKEN` con la sesión de la aplicación. Los valores de ejemplo son ficticios.

```bash
curl -G "$BASE/api/v1/facturas" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  --data-urlencode 'orden=fecha_desc' --data-urlencode 'limite=5' --data-urlencode 'offset=0'

curl -G "$BASE/api/v1/facturas" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  --data-urlencode 'cliente=García' --data-urlencode 'folio_parcial=169' \
  --data-urlencode 'fecha_desde=2026-12-01' --data-urlencode 'fecha_hasta=2026-12-31' \
  --data-urlencode 'etapa=TIMBRADO' --data-urlencode 'total_min=5000.00' --data-urlencode 'limite=5'

curl -G "$BASE/api/v1/facturas" -H "Authorization: Bearer $TOKEN" \
  --data-urlencode 'rfc=ABC' --data-urlencode 'serie=A' --data-urlencode 'limite=5'

curl -G "$BASE/api/v1/facturas" -H "Authorization: Bearer $TOKEN" \
  --data-urlencode 'cliente_id=123' --data-urlencode 'total_max=15000.00' --data-urlencode 'offset=5'

curl "$BASE/api/v1/facturas/4983" -H "Authorization: Bearer $TOKEN"
```

## Respuestas

```json
{
  "exito": true,
  "registros": [
    {
      "id": 4983, "serie": "A", "folio": "A-000169",
      "uuid": "00000000-0000-4000-8000-000000000001",
      "fecha_emision": "2026-12-15 10:30:00",
      "emisor": {"razon_social": "EMPRESA EMISORA", "rfc": "AAA010101AAA"},
      "receptor": {"razon_social": "CLIENTE DE EJEMPLO", "rfc": "XAXX010101000"},
      "subtotal": "5000.00", "impuestos": {"traslados": "800.00", "retenciones": "0.00"},
      "total": "5800.00", "moneda": "MXN", "etapa": "TIMBRADO", "status": "activo"
    }
  ],
  "offset": 0,
  "siguiente": null
}
```

Los importes siguen siendo cadenas decimales. Cuando falta timbre, `uuid` vale `null`. Dos ejemplos adicionales son una consulta sin coincidencias y un rango incorrecto.

```json
{"exito":true,"registros":[],"offset":0,"siguiente":null}
```

```json
{"exito":false,"mensaje":"El rango de fechas es inválido."}
```

| HTTP | Resultado |
|---|---|
| 200 | Consulta satisfactoria, incluso con lista vacía. |
| 400 | Filtro, identificador, límite o desplazamiento inválido. |
| 401 | Bearer ausente, inválido o vencido. |
| 403 | El grupo carece del permiso activo de lista. |
| 404 | La consulta individual no encontró una factura visible. |
| 429 | Límite de solicitudes del servidor. |
| 500 | Fallo interno controlado, con un mensaje genérico. |

## Validación y rendimiento

Comandos en un checkout aislado:

```sh
python3 pruebas/regresion/ejecutar_phpunit.py
python3 pruebas/busqueda_facturas_api/ejecutar.py
```

La prueba HTTP abre MySQL y el servidor PHP en loopback, con esquema desechable y sesiones sintéticas. Cubre permisos de grupo, sesión vencida, credencial inactiva, consultas anteriores, regresión de notas y complementos, error interno, filtros simples y combinados y paginación de 12 resultados compartiendo fechas (5/5/2).

Los planes se comprobaron con `EXPLAIN` en ambas bases de solo lectura. La búsqueda por ID existente utiliza la clave primaria. El filtro por cliente puede aprovechar `com_sucursal.com_cliente_id` y `fc_factura.com_sucursal_id`. El fragmento de folio hizo un recorrido completo de factura con ordenamiento en ambos planes. Un prefijo RFC carece actualmente de un índice sobre `com_cliente.rfc`. Ninguna base tiene un índice sobre `fc_factura.fecha`, `total` o `folio`. En pruebas con 19 998 facturas sintéticas, las medianas HTTP de cinco llamadas fueron 62–64 ms para la página por ID, 31–33 ms para fecha con cliente y 31–32 ms para folio parcial ordenado por fecha. Son medidas locales y no representan una garantía de latencia de producción. No se ejecutaron consultas de carga en las instalaciones.

La proyección y los JOIN se realizan en una sola consulta paginada. Si se filtra por etapa, se hace además una sola consulta al catálogo. Los índices B-tree convencionales no aceleran una coincidencia que empieza por `%`. El desplazamiento alto y las búsquedas amplias pueden elevar el costo del recorrido y el ordenamiento. Si el volumen aumenta, evaluar primero `(fecha,id)` para últimas facturas y rangos, y `(com_sucursal_id,fecha,id)` si predominan filtros por cliente. Medir con `EXPLAIN ANALYZE` en una réplica o laboratorio y comparar latencia, tamaño y costo de escritura antes de proponer DDL. Un índice de texto completo tendría otra semántica y no sustituye el fragmento literal. [Optimización de rangos en MySQL](https://dev.mysql.com/doc/refman/8.0/en/range-optimization.html)

Resultados del candidato. La puerta PHPUnit reportó `EXITO_UNITARIO` con 945 pruebas y 4432 aserciones sobre main y 935 pruebas y 4364 aserciones sobre Facturación 3. La prueba HTTP y MySQL pasó en las dos ramas. La batería integral del repositorio se detuvo en `pruebas/csd_archivos/ejecutar.py` por falta de fuentes explícitas del laboratorio CSD. Las verificaciones de esta consulta son de lectura o utilizan exclusivamente datos ficticios.

## Publicación y reversión

El candidato usa el endpoint ya enrutado y no requiere migraciones, permisos nuevos ni cambios de Nginx. Publicar en cada entorno la variante de su rama tras la autorización y verificar el acceso autenticado de lectura. Para revertir, restaurar la versión anterior del sitio mediante Git o el procedimiento puntual de Facturación 3 y recargar su PHP-FPM. El cambio no introduce datos ni conversiones en la base.
