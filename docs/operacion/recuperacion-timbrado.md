# Revisión y recuperación controlada de solicitudes

## Alcance

Facturas, tanto desde el editor como desde lote o API, comparten la guardia por base/factura y el bloqueo de uso del CSD. La opción **Revisar una solicitud de timbrado** del editor consulta el registro durable. No envía al PAC, no cambia emisor, serie/folio, fecha, partidas ni identificadores fiscales.

El endpoint existente `fc_factura/timbra_xml` reconoce el marcador `recuperacion_operacion` antes de crear modelos de timbrado. Cualquier marcador presente (incluso inválido o en GET) impide caer al envío normal. Solo POST, CSRF válido y permisos actuales `lista`+`timbra_xml`, con usuario/grupo/acciones activos y acción protegida, permiten consultar/reiniciar. No se agregan ni amplían permisos.

## Decisión de recuperación

1. Consultar el intento y su historial. Un resultado `revision_requerida` no acredita rechazo.
2. La opción de reinicio solo aparece con evidencia estructurada y acreditada de rechazo sin emisión, sin UUID, sellos o XML, y sin operación en curso.
3. El servidor repite las comprobaciones bajo el mismo bloqueo del timbrado; exige el token del intento consultado y registra al operador antes de habilitar un intento manual. Un token obsoleto o solicitud concurrente se rechaza.
4. Reiniciar no timbra. El operador debe revisar la factura y solicitar posteriormente el envío normal.

La auditoría añade snapshots y huellas SHA-256; no guarda respuestas crudas, XML, certificados ni contraseñas. Los eventos de preparación registran una decisión anterior a la mutación; no deben presentarse como prueba de que la mutación o un envío llegaron a completarse.

## Límites deliberados

La autorización administrativa excepcional aprobada el 05-12-2026 es un flujo separado: acepta expresamente el riesgo y **no acredita rechazo del PAC**. Requiere el permiso específico `autoriza_reintento`, motivo, confirmación y comprobaciones de identidad/concurrencia. Véase [procedimiento y controles](autorizacion-excepcional-timbrado.md). Las restricciones siguientes corresponden a la recuperación basada en evidencia del proveedor; no deben confundirse con esa autorización administrativa.

- Se conservan los rechazos fiscales tipificados previamente (`CFDI40130`, `CFDI40145`) y su tratamiento existente.
- No se infiere un rechazo de un texto que diga «sin timbres», de una respuesta HTTP, ni de la ausencia local de UUID.
- El código específico del rechazo por falta de timbres comunicado no se conservó en los intentos históricos de IVITEC. Hasta acreditar el contrato del proveedor, esos intentos siguen bloqueados.
- El servicio publicado de FactúraloPlus `consultarCFDI` requiere UUID; no constituye una consulta negativa por folio/intento. Referencia inspeccionada: https://app.facturaloplus.com/ws/servicio.do (04-12-2026).
- Una respuesta incierta, timeout o evidencia fiscal exige conciliación con el proveedor antes de otro envío. La pantalla no finge hacer esa consulta remota.

## Instalación y recuperación

Antes de desplegar: respaldo recuperable del código/configuración/esquema, inventario de los cambios particulares, compatibilidad de hashes/DDL y ausencia de timbrados en curso. Facturación 3 está expresamente excluida: no pull, Composer, migraciones, cambios de datos ni diseño.

Aplicar primero la migración aditiva en el destino exacto:

```sh
php tools/migrations/historial_timbrado.php --database=BASE_EXACTA
php tools/migrations/historial_timbrado.php --database=BASE_EXACTA --apply
```

No existe migración al cargar una vista ni durante timbrado. Si falta el historial, la nueva guardia detiene el envío; nunca continúa sin auditoría. La migración no otorga permisos ni modifica comprobantes.

La reversa restaura únicamente archivos de aplicación verificados contra el respaldo de esa instalación. Conservar la tabla de auditoría y su contenido; no borrar/restaurar intentos, UUID, sellos ni documentos fiscales. Si el esquema nuevo no pudo prepararse, no activar el código nuevo. No restablecer árboles productivos con cambios particulares sin comparar el inventario.

## Validación

Puertas obligatorias: `python3 pruebas/regresion/ejecutar_phpunit.py` y `python3 pruebas/ejecutar_completa.py` desde copia aislada con recursos QA acreditados. La batería de timbrado usa MariaDB efímera y callbacks sintéticos, nunca PAC productivo. Las pruebas de interfaz usan DOM/servicios simulados, sin emitir documentos. Un fallo o recurso faltante bloquea commit/publicación conforme a AGENTS.md.
