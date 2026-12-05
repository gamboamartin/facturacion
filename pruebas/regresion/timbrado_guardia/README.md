# Recuperación de intentos PAC

Las pruebas usan `Conexion`, un PDO falso sin red, sin certificados y sin configuración privada. Ningún caso emite documentos.

## Contrato

- `estado(int)` conserva sus cuatro campos anteriores.
- `revisar(int)` devuelve el intento opaco actual, resultado sanitizado, identidad conocida, evidencia de respuesta, motivo del bloqueo y hasta 100 eventos recientes.
- `reinicializar(int,string,int)` exige ID positivo de operador y token exacto del intento mostrado. El controlador debe comprobar permisos vigentes y CSRF; el modelo no recibe esos valores desde campos ocultos como autorización.
- Ambos métodos comparten el nombre de cerrojo MySQL de todos los envíos. El reinicio adquiere además el bloqueo de uso de CSD y vuelve a leer estado, identidad y evidencia.
- Se admite una transición `revision_requerida` a `preparando` únicamente si hay rechazo inequívoco archivado para ese mismo intento, no existe UUID/sello/folio fiscal ni respuesta XML, y no cambió el intento. Reiniciar no envía al PAC y no cambia la factura.
- El siguiente envío crea otro token y conserva el intento anterior. Una segunda solicitud de reinicio no es idempotente como nuevo envío: se rechaza al no estar ya en revisión.

## Evidencia y límites

La clasificación se basa en el contrato estructurado de `xml_cfdi_4::timbra`: `error`, `data[0]=Error`, `data[6]` y ausencia de campos de documento/identidad contradictorios. Un mensaje de texto, un número de error desconocido, un timeout, o la mera falta de UUID local nunca prueban que no hubo emisión.

Los rechazos fiscales ya autorizados `CFDI40130` y `CFDI40145` conservan su comportamiento anterior. No se amplían errores de servicio sin acreditar el contrato del proveedor. Los errores históricos genéricos sin respuesta verificable siguen bloqueados y requieren conciliación externa; este módulo no inventa un resultado de consulta del PAC. El adaptador legado `consultarCFDI` necesita UUID, por lo que no permite demostrar ausencia por folio cuando el UUID se desconoce.

La nueva tabla `fc_timbrado_historial` es append-only en la aplicación. Cada transición registra su decisión antes de mutar el estado; si falla auditoría no se sobreescribe el intento ni se habilita otro envío. Los eventos `*_preparado` indican la decisión que se intentará persistir: no prueban por sí mismos un envío efectivo. El estado actual del intento y la respuesta archivada siguen siendo la autoridad operativa. Se conservan códigos y mensajes generados por la aplicación, un hash SHA-256 de la respuesta, actor y fecha. No se guarda el payload crudo del PAC, XML ni credenciales en esta tabla o en la vista.

La migración es necesaria antes de iniciar nuevos timbrados con este código. Si no está presente se falla de forma cerrada. El respaldo y reversa deben conservar esta tabla y la tabla de intentos; nunca liberar intentos inciertos borrando sus filas.

## Casos nuevos

`RecuperacionTimbradoTest` prueba token obsoleto, reinicio repetido, conservación de historial y datos fiscales, UUID/sello/XML contradictorios, estados inciertos, evidencia ausente, bloqueo concurrente por factura/CSD, auditoría ausente o fallida, usuario inválido y respuesta sanitizada. Los casos existentes de guardia y modelo se mantienen sin cambiar sus expectativas.
