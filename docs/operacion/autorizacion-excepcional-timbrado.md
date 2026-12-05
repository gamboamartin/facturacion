# Autorización administrativa de un reintento excepcional

## Decisión explícita y alcance

Por indicación del administrador (05-12-2026), una solicitud `RESPUESTA_INCIERTA` puede liberarse mediante aceptación administrativa expresa del riesgo. **No es una confirmación de no emisión del PAC**, no consulta SAT ni otro proveedor y no inicia un timbrado. El reinicio basado en rechazo confirmado del PAC sigue siendo un proceso diferente.

La función requiere los permisos activos `fc_factura.lista`, `fc_factura.timbra_xml` y el nuevo permiso específico `fc_factura.autoriza_reintento`. No se asigna automáticamente a usuarios que puedan timbrar. El despliegue autorizado se limita a `facturacion.ivitec.mx`, perfil 2, código `PA`, «Administrador Sistema». Facturación 3 queda excluida.

## Procedimiento del administrador

1. Abrir **Facturación → Factura → Lista → Abrir/Modificar** sobre la factura correcta.
2. Debajo de **Prepara tu factura**, desplegar **Revisar una solicitud de timbrado**.
3. Pulsar **Consultar solicitud** y revisar serie, folio, identificador del intento, estado, código e historial.
4. Si el usuario tiene el permiso y el intento es elegible, aparece **Autorizar un nuevo intento excepcional**, con la advertencia de posible duplicidad.
5. Escribir en **Motivo de la autorización** la revisión externa realizada y su referencia, de 20 a 400 caracteres en una sola línea. No incluir contraseñas, certificados ni datos ajenos al caso.
6. Marcar la aceptación explícita del riesgo y pulsar **Autorizar nuevo intento manual** una sola vez.
7. Esperar **Autorización registrada. No se envió al PAC**. Ante un fallo de comunicación, volver a **Consultar solicitud**; nunca asumir éxito ni repetir el timbrado por un error de pantalla.
8. Revisar la factura y usar posteriormente **Timbrar** de manera manual cuando corresponda. La autorización no ejecuta ese paso.

Un usuario sin el nuevo permiso no ve el formulario excepcional y el servidor rechaza su solicitud incluso si intenta construirla manualmente. La consulta de ACL usa la base actual, sin conceder derechos a otros perfiles.

## Condiciones y auditoría

Sólo es elegible `revision_requerida` con código `RESPUESTA_INCIERTA`, UUID vacío y respuesta XML nula. Se bloquea ante UUID/folio fiscal, cualquier sello registrado, evidencia positiva en cualquier intento histórico, token obsoleto, usuario/permisos inactivos o bloqueo de factura/CSD ocupado. El importe no identifica documentos y no interviene en esta autorización.

El modelo revalida permisos e identidad bajo los mismos cerrojos de factura y CSD del timbrado, con transacción propia, bloqueo de filas y compare-and-swap. Exige tablas InnoDB. Conserva un snapshot previo y un evento `excepcion_administrativa` con usuario, fecha y motivo; `confirmado_no_emitido` permanece falso. Auditoría y transición a `preparando / EXCEPCION_ADMIN` son atómicas: cualquier fallo revierte ambos cambios. No modifica campos fiscales, XML, sellos ni UUID; la aplicación no ofrece edición o borrado de la auditoría.

## Instalación y reversa

No hay DDL nuevo: se utiliza `fc_timbrado_historial` existente. Antes de activar, verificar su esquema, respaldo privado recuperable, hashes de los archivos efectivos y compatibilidad con los cambios particulares de IVITEC.

El permiso se prepara explícitamente con `tools/migrations/autorizacion_reintento_permisos.php --database=BASE_EXACTA --group-id=2 --group-code=PA`. Sin `--apply` es sólo plan. Aplicar exige además `--journal=/RUTA_PRIVADA_NUEVA/diario.json`; el directorio debe ser 0700 y estar fuera de la web. El diario se sincroniza antes del commit. No se reactivan permisos revocados, no se sobrescriben acciones incompatibles ni se conceden permisos cuando existan asignaciones ajenas al perfil especificado.

La reversa se realiza en ventana controlada sin consumidores antiguos en ejecución: restaurar únicamente los archivos respaldados y verificados; retirar sólo filas nuevas de acción/asignación mediante `AutorizacionReintentoPermisos::revertir()` con diario exacto. Si las filas cambiaron, requiere revisión manual. **Nunca restaurar snapshots sobre tablas fiscales ni borrar historial o autorizaciones realizadas.** Una autorización ya aplicada sigue auditada después de retirar el permiso; no significa que la factura se haya enviado.

## Verificación

Exigir la batería completa registrada, además de la suite PDO/MariaDB sintética `pruebas/autorizacion_excepcional/ejecutar.py` y las pruebas de interfaz. Probar simultaneidad, CAS, fallos de auditoría, aislamiento de permisos y reversa. En producción comprobar lectura de plantilla y recursos desde el proceso PHP propio de IVITEC, sin ejecutar la autorización ni el timbrado real. No sustituir una prueba SQL por una simulación ni presentar pruebas sintéticas como consulta al PAC.
