# Usuarios de Facturación vinculados a Telegram

El mismo contrato se implementa en IVITEC y Konsulta 3. Cada instalación tiene su propia base y configuración. Los IDs internos pueden coincidir entre instalaciones. Conserva las referencias por instalación, ID de Telegram y alta. Consulta el [contrato OpenAPI](usuarios-telegram.openapi.json) para ver ejemplos completos.

## Operación desde el bot

1. En el chat privado y autenticado del titular, selecciona un alta activa y la instalación. Usa una sesión de integración obtenida por HTTPS mediante `POST /api/sesion`. La credencial se administra fuera de Telegram.
2. Busca usuarios, consulta sus permisos y muestra el resumen para confirmación. La búsqueda devuelve hasta cinco usuarios, y `pagina_siguiente` indica cómo continuar. Al cancelar el diálogo, conserva el estado previo.
3. Al confirmar, envía la referencia del alta, el ID de la cuenta elegida y la revisión de permisos consultada. Revisa que la respuesta coincida con la cuenta y la instalación elegidas. Guarda `vinculo_id`, `revision`, `etag` y `auditoria_id` junto con la referencia del alta.
4. Al ejecutar una operación de Facturación para el alta activa, solicita una sesión delegada. Usa el token devuelto en `Authorization: Bearer <session_id>` para las rutas REST de facturas, clientes y productos. Mantenlo en memoria hasta su vencimiento, cinco minutos desde la emisión. Cada petición valida el vínculo, el ámbito y las autorizaciones vigentes. Conserva el encabezado `X-Audit-Id` como referencia de la operación.
5. Al quitar el vínculo o dar de baja el alta, bloquea las operaciones localmente e invalida confirmaciones pendientes. Envía la revocación con su ETag. Si falla la red, consulta el vínculo para conciliar antes de reintentar con la misma clave. Mantén el bloqueo mientras el estado siga incierto. Una nueva alta usa un `alta_id` distinto.

La verificación del titular, la vigencia del alta y la confirmación en chat privado pertenecen al bot. Usa la misma decisión de autorización en chat, Mini App, voz, favoritos y confirmaciones. Los códigos de permisos son informativos y la API verifica cada acción con la ACL nativa. Trata códigos desconocidos como opciones deshabilitadas. La gestión de infraestructura y nómina permanecen bajo sus permisos propios. Evita cambiar automáticamente a la cuenta del titular si una acción falla.

## Rutas y precondiciones

| Método y ruta bajo `/api/v1` | Datos y resultado |
|---|---|
| `GET /telegram/usuarios` | `q` opcional, `pagina` predeterminada 1, `limite` predeterminado y máximo 5. Respuesta 200 con `registros` y `pagina_siguiente`. |
| `GET /telegram/usuarios/{id}/permisos` | 200 con identidad, grupo, `revision_permisos` y códigos vigentes. |
| `PUT /telegram/vinculos/{telegram_id}` | Objeto con `alta_id`, `usuario_id` y `revision_permisos`. Usa `If-None-Match: *` al crear y `If-Match` al reemplazar. Agrega `Idempotency-Key` en ambos casos. |
| `GET /telegram/vinculos/{telegram_id}` | 200 con revisión y estado `activo`, `revocado` o `no_disponible`, más ETag y permisos vigentes según disponibilidad. |
| `POST /telegram/vinculos/{vinculo_id}/sesiones` | Objeto con `telegram_id`, `alta_id` y `revision` entera. 201 con token Bearer y fecha UTC de expiración. |
| `DELETE /telegram/vinculos/{telegram_id}` | Requiere `If-Match` e `Idempotency-Key`. El estado devuelto es `revocado`. Conserva el historial de la cuenta. |

Los IDs de Telegram y alta son cadenas decimales positivas de hasta 64 bits sin signo. La versión del vínculo cambia con un reemplazo o una revocación. El ETag es opaco y se reenvía incluyendo sus comillas. Conserva la misma clave y datos al reintentar una mutación. Un uso distinto de la clave produce 409. Los tokens se usan en cabeceras y se excluyen de las URLs, los registros y el historial del bot.

Los errores de administración tienen `exito: false`, un `codigo` estable cuando aplica y un `mensaje`. Los conflictos por una revisión anterior devuelven 412. La sesión inválida devuelve 401, la ACL insuficiente devuelve 403 y un recurso inexistente o fuera del alcance devuelve 404. Consulta los códigos y ejemplos del contrato OpenAPI.

## Instalación y verificación

- Instala `tools/migrations/sql/fc_telegram_delegacion_api.sql` en una base de pruebas por interfaz. Configura una fila con `id=1` y `interfaz=ivitec` o `k3` en su propia base. Mantén fija esa identidad.
- Registra la acción `adm_usuario → telegram_delega` y concédela mediante `adm_accion_grupo` al grupo del integrador dedicado después de aprobar su ámbito. Habilita cada cuenta delegable explícitamente en `fc_telegram_alcance` con el identificador del integrador y del usuario de esa instalación. Deja el grupo del integrador sin permisos de negocio.
- La selección admite cuentas activas con grupos activos y ámbito verificable. Excluye grupos raíz, grupos de integración y cuentas con `solo_mi_info`. Ese último ámbito requiere verificar su aplicación de extremo a extremo en la API de facturas antes de permitirlo.
- Para pausar la delegación, desactiva el alcance o retira la acción del integrador. Conserva las tablas de auditoría al revertir el código. Verifica el inventario de accesos existentes de Konsulta 3 y el cierre de cuentas compartidas antes de activar el bot.
- Las confirmaciones fiscales usan el contrato de emisión ya existente. La auditoría de Facturación distingue la cuenta ejecutora del integrador. Para verificar un cambio de vínculo conserva el folio del resultado y el actor autenticado del bot.
- Ejecuta `python3 pruebas/telegram_vinculos/ejecutar.py` y `python3 pruebas/telegram_api/ejecutar.py` desde la raíz en un laboratorio con PHP y MySQL/MariaDB. Las cuentas de prueba se crean en bases efímeras por las suites. La matriz local comprueba acceso, concurrencia de alta, reintento, cambios de grupo, revocación, nueva alta, expiración, separación entre instalaciones y atribución. El recorrido del chat privado requiere conectar el repositorio del bot y probarlo con las cuentas controladas de cada ambiente.

El catálogo de códigos y sus comprobaciones nativas se incluye en `x-catalogo-permisos` dentro de OpenAPI. Cada requisito de acción debe cumplirse. Una lista anidada indica alternativas. Las tablas indicadas identifican funcionalidad que debe estar instalada.
