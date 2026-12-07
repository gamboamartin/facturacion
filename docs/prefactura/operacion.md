# Prefacturas

## Objetivo y límites del documento

La sección `fc_prefactura` permite preparar y revisar la captura de una factura de ingreso antes de crearla. Es un procedimiento opcional: el alta directa de `fc_factura` conserva su funcionamiento y no consulta tablas de prefacturas. La baja tiene una protección optativa: cuando existe una relación de prefactura, la rechaza antes de eliminar conceptos o archivos. Las facturas sin vínculo conservan la operación normal.

Una prefactura tiene folio propio `PF-…`, conceptos, descripción editable, precios, descuentos, impuestos, predial, información global cuando corresponde, correos y referencias a comprobantes. Su PDF comercial lleva la leyenda **Prefactura — sin valor fiscal**. No genera XML fiscal, UUID, sello, cancelación SAT ni llamadas al PAC. No reserva un folio de factura.

## Procedimiento del usuario

1. Entrar en **Prefacturas → Nueva prefactura** y seleccionar emisor y cliente.
2. Revisar fecha, domicilio, régimen y datos de pago. Para público en general, capturar el periodo real de información global.
3. Agregar los productos o servicios, revisar la descripción y ajustar cantidad, precio, descuento e impuestos. Los cálculos definitivos se hacen en el servidor al guardar.
4. Agregar destinatarios y las referencias CFDI que correspondan; guardar y revisar el resumen o descargar el PDF comercial.
5. Elegir una de las dos salidas:
   - **Crear factura:** confirmar la fecha de la factura. El sistema crea un borrador por el procedimiento normal de factura y copia la captura revisada. No timbra ni envía correos.
   - **Vincular factura:** seleccionar una factura existente compatible y sin otro vínculo de prefactura. El sistema agrega solamente la relación administrativa; no sobrescribe la factura ni sus saldos.
6. Abrir la factura desde el resultado, con los permisos de factura correspondientes. La revisión, el timbrado y las acciones fiscales continúan en Factura.

Al seleccionar o cambiar el cliente, se proponen sus valores de método de pago, forma de pago, moneda y uso del CFDI. Todos son editables para esa prefactura; guardarla no modifica el catálogo de clientes. Los valores faltantes o inactivos se dejan vacíos y se informa cuáles requieren captura. El tipo de cambio se conserva cuando es compatible o se propone el más reciente disponible que no sea posterior a la fecha del documento. Abrir una prefactura guardada conserva sus datos revisados, sin volver a aplicar los valores del cliente.

En la lista principal de Facturación aparecen **Ver prefacturas** y **Nueva prefactura** según cada permiso. Las facturas vinculadas ofrecen **Prefactura** en sus acciones únicamente a quien puede consultar prefacturas y listar facturas. Las facturas sin vínculo no presentan ese acceso; crear una prefactura sigue siendo una operación comercial independiente.

Cada prefactura se vincula con una sola factura y cada factura con una sola prefactura. Una solicitud repetida de creación devuelve el vínculo existente y no crea otra factura. Después de vincularse, la prefactura queda en consulta y conserva su revisión histórica; no se sincronizan silenciosamente cambios posteriores de factura.

Las configuraciones por **Cuota** pueden capturarse y revisarse comercialmente, pero su conversión se bloquea antes de crear la factura: el cálculo heredado de impuestos usa una base de importe y no permite conservar una cuota por cantidad con seguridad. Se informa la incompatibilidad; no se sustituye por una tasa ni se fuerzan los totales. La ampliación de ese cálculo fiscal requiere una corrección y validación propia del motor de factura.

La factura vinculada no puede borrarse físicamente mientras exista esa traza. Sus modificaciones y acciones fiscales continúan sujetas al procedimiento y permisos normales de Factura.

Un borrador puede anularse mediante una acción confirmada. La anulación de la prefactura es comercial y no cancela una factura. Las revisiones evitan que dos usuarios sobrescriban su captura: si cambió mientras se editaba, hay que recargar y revisar.

## Relación de entidades

- `fc_prefactura`: cabecera de búsqueda, importes calculados y captura estructurada de la revisión comercial.
- `fc_prefactura_factura`: vínculo administrativo con `fc_factura`, origen (`creada`/`vinculada`), revisión, huella, usuario y fecha. Sus restricciones de unicidad y claves foráneas conservan la trazabilidad.
- Las referencias CFDI de la captura son distintas de ese vínculo administrativo. No se introduce una relación SAT por el solo hecho de convertir o ligar una prefactura.

El método `fc_prefactura::por_factura()` permite consultar el vínculo inverso con permisos de ambos módulos.

Los modelos de factura se utilizan únicamente al crear el borrador; la prefactura no hereda el motor fiscal. Un error durante la creación o el vínculo debe revertir la transacción completa. La prefactura y su relación quedan protegidas por control de concurrencia.

## Permisos

Se registran por separado `lista`, `alta`, `alta_bd`, `modifica`, `modifica_bd`, `consulta`, `genera_pdf`, `crear_factura`, `vincular_factura` y `anular`.

La asignación es por los perfiles explícitos elegidos al activar cada interfaz; no hay una excepción automática por nombre de administrador. Crear o consultar facturas requiere además los permisos nativos correspondientes. Desactivar un permiso impide usar la operación aunque se conserve una dirección antigua.

## Instalación por interfaz

**No se ejecuta automáticamente al actualizar el repositorio o Composer.** La publicación del código no activa menús, permisos ni tablas en otras interfaces. El usuario decidirá cada destino de despliegue.

Antes de aplicar:

1. Confirmar destino, base, perfiles y respaldo recuperable de esa interfaz.
2. Probar primero en una copia aislada con datos ficticios y sin PAC.
3. Ejecutar el plan de solo lectura desde la raíz de la aplicación:

   ```sh
   php tools/migrations/prefactura.php --database=NOMBRE_EXACTO_DE_BASE
   ```

4. Tras revisar el plan, preparar un directorio privado fuera de la aplicación (0700). Aplicar con un diario nuevo y, si se concederá acceso, los IDs numéricos reales de los perfiles elegidos:

   ```sh
   php tools/migrations/prefactura.php --database=NOMBRE_EXACTO_DE_BASE --groups=ID1,ID2 --apply --journal=/directorio_privado/prefactura.json
   ```

   Sustituir los nombres e IDs de ejemplo. Sin `--groups`, no se concede acceso a ningún perfil. Los permisos revocados y las configuraciones incompatibles no se reactivan ni reemplazan automáticamente.

5. Verificar CRUD, permisos permitidos/denegados, revisión y PDF comercial, así como creación y vínculo con datos de prueba. Confirmar que el flujo directo de factura, formatos y permisos particulares siguen iguales. No timbrar como comprobación de instalación.

El DDL de MySQL no es transaccional. Por eso se valida la compatibilidad antes de crear tablas y se trata por separado del catálogo de seguridad, que sí se registra en una transacción. Una instalación parcial o incompatible requiere revisión; no se borran tablas homónimas para volver a intentar.

## Reversa

La reversa del diario elimina únicamente las filas nuevas del catálogo que sigan intactas. Conserva las prefacturas, relaciones, facturas y documentos; no borra datos operativos. Si hay modificaciones o asignaciones posteriores, se detiene para evitar eliminarlas.

```sh
php tools/migrations/prefactura.php --database=NOMBRE_EXACTO_DE_BASE --rollback-journal=/directorio_privado/prefactura.json
```

No retirar el código mientras siga habilitada la sección. Si ya existen vínculos, conservar también la guardia de baja de factura (`_prefactura_baja_factura` y su llamada desde `fc_factura`) aunque se deshabilite el catálogo: una versión anterior sin esa guardia podría intentar eliminar dependencias antes de encontrar la restricción referencial. La reversa de catálogo y la restauración de una versión de código son operaciones distintas. No restaurar una base antigua sobre facturas o capturas posteriores.

## Validación

Las pruebas del módulo se registran en la batería del repositorio. Distinguir normalización y controlador con dobles, SQL real en laboratorio, adaptación a los modelos reales y navegador/PDF. Ninguna prueba del módulo acredita una emisión fiscal real ni autoriza el despliegue en una interfaz.

### Folios configurables por interfaz (activación optativa)

La numeración se configura por interfaz y no cambia los folios históricos. La tabla
`fc_prefactura_folio_config` conserva un único registro: prefijo, siguiente número,
revisión y auditoría. Al instalar se propone `PF-` y el siguiente valor después del
máximo código `PF-` con entre uno y nueve dígitos; los códigos históricos hexadecimales
se ignoran. El valor 1,000,000,000 indica el límite del contador.

Antes de activar, ejecutar `php tools/migrations/prefactura_folios.php --database=BASE --groups=2`
y revisar el plan. La aplicación exige nombre de base exacto, perfiles activos explícitos,
diario nuevo fuera de la aplicación en directorio privado 0700 y archivo 0600. Aplicar con
`--apply --journal=/directorio-privado/folios.json`; si el plan indica que falta la acción,
añadir `--create-action` únicamente después de comprobar que su ausencia no es una
revocación deliberada. Nunca se reactivan acciones o permisos inactivos. El instalador no
concede permisos por nombre de perfil ni modifica permisos de facturas.

En instalaciones cuyo usuario de aplicación carece de CREATE, el operador crea previamente
la tabla con `tools/migrations/sql/fc_prefactura_folio_config.sql`; el instalador valida el
esquema antes de inicializar el registro y conceder los permisos solicitados. El DDL de MySQL
no es transaccional: ante un fallo puede permanecer la tabla vacía, sin acciones concedidas.
El diario durable se guarda antes de confirmar la transacción de configuración y permisos.

La reversa `--rollback-journal=/directorio-privado/folios.json` elimina exclusivamente las
acciones/permisos nuevos que aún coincidan con el diario; rechaza modificaciones o permisos
posteriores. Conserva siempre configuración, contador, prefacturas y facturas. La acción
`configurar_folios` usa el mismo permiso tanto para ver como para guardar la configuración.
