# Administración de usuarios y permisos por interfaz

La experiencia se activa únicamente si `config\generales::$seguridad_experiencia` es el booleano `true`. La ausencia del ajuste conserva las pantallas y procedimientos anteriores. No se debe activar en otras interfaces como parte de una actualización general de Composer.

## Operación

1. Entrar a **Seguridad → Usuarios** y elegir **Nuevo usuario**. Capturar nombre, contacto, nombre de acceso y contraseña. Se puede generar una contraseña y copiarla explícitamente.
2. Elegir un perfil. El resumen muestra sus integrantes y permisos activos. Guardar crea el usuario con los permisos existentes de ese perfil; no concede permisos adicionales.
3. Para ajustar accesos compartidos, entrar a **Grupos**, abrir **Asignar permiso** del perfil y buscar por módulo, sección o acción. Se pueden filtrar permisos concedidos, sin conceder y cambios pendientes.
4. Los botones de selección por lote afectan únicamente las acciones editables visibles. Revisar el resumen de concesiones y retiros, comprobar cuántos integrantes se verán afectados y confirmar.
5. La vista de integrantes del grupo permite abrir el mismo formulario de nuevo usuario con ese perfil preseleccionado.

En la modificación de un usuario, dejar la contraseña vacía conserva la contraseña actual. No se muestra el hash almacenado. Los campos no secretos se pueden recuperar tras una validación fallida; la contraseña debe capturarse de nuevo.

## Reglas de seguridad

- Se comprueban los permisos vigentes del usuario, perfil, acción, sección y módulo. No hay un atajo basado en nombres de perfiles ni en `root`.
- Ver permisos exige `adm_grupo.asigna_permiso`; conceder exige `adm_accion_grupo.alta_bd`; retirar exige `adm_accion_grupo.elimina_bd`.
- No se activan acciones ni módulos inactivos. No se reemplaza el conjunto completo de permisos: se aplican solo cambios explícitos y confirmados.
- Si cambian el perfil, integrantes, catálogo o concesiones después de abrir la pantalla, es obligatorio recargar y revisar. Se protege la administración mínima del perfil propio frente al retiro accidental.
- Los formularios nuevos requieren POST y token de sesión. Un solo documento JSON contiene el delta de permisos, evitando depender de miles de campos y de `max_input_vars`.
- El alta/modificación de usuario conserva el modelo de autenticación existente y controla una transacción propia. Si la confirmación es incierta, se pide consultar el listado antes de repetir.

## Auditoría y despliegue

El directorio privado por defecto es `/var/lib/facturacion/<primeros 16 caracteres SHA256 de realpath(path_base)>/seguridad`. Puede configurarse mediante `generales.path_auditoria_seguridad`; debe existir, ser escribible por PHP, estar fuera del directorio público y tener permisos `0700`. Los diarios son `0600` y contienen cambios de permisos, no contraseñas. Si la auditoría no puede prepararse, se revierte la modificación SQL.

`PREPARADO` precede al commit y se conserva si la confirmación es incierta; `APLICADO` confirma el éxito y `REVERTIDO` una reversa conocida. Un fallo al actualizar el diario después del commit no vuelve a aplicar la operación ni informa que no se guardó.

El despliegue no agrega ni retira permisos existentes, ni cambia configuración fiscal, formatos PDF o contraseñas. Para desactivar la experiencia basta volver el ajuste a `false`; los cambios ya confirmados de usuarios y permisos permanecen.

## Verificación

- PHPUnit registrado: límites HTTP, CSRF, secretos, transacciones, autorización, concurrencia y auditoría.
- `pruebas/seguridad_integracion/probar.py`: MariaDB efímera con concesiones SQL y modelo de usuario reales, sin producción ni servicios externos.
- `pruebas/frontend/seguridad_admin/probar_seguridad.py`: interacciones Chromium con datos ficticios, solicitudes interceptadas y diseños de escritorio/móvil.
- El gate completo debe terminar en `PASS_BATERIAS_REGISTRADAS` antes de publicar.
