# Autorización de sincronización Aguaban

Casos unitarios del servicio real con PDO y modelos simulados. No cargan configuración privada, no invocan el router ni escriben bases existentes. El usuario del JWT solo captura tomas de su ruta asignada y activa; la excepción administrativa usa el permiso vigente de modificación de rutas, sin crear permisos. Las lecturas bloqueadas mantienen esa autorización durante el lote y rechazan permisos revocados aunque exista una instantánea anterior.

Los UUID de lecturas pertenecen a una toma y un autor; el administrador autorizado puede supervisar un duplicado de la misma toma sin cambiar su autor. Una evidencia duplicada debe pertenecer a la misma lectura y UUID. Los conflictos devuelven 409 sin identificadores ajenos y los accesos a otras rutas se rechazan antes de consultar UUID o dar altas. Las pruebas también cubren rollback del lote y auditoría del JWT frente a una sesión PHP previa.

Los bloqueos se comprueban en las sentencias emitidas por el servicio; esto no sustituye una prueba concurrente con un motor SQL real. Las escrituras siguen usando los modelos ORM originales. No se activa el proyecto móvil ni se modifican asignaciones o permisos durante estas pruebas.
