# Revisión de la factura y sus evidencias

## Para quien prepara la factura

1. Abre la factura vinculada con una prefactura. La tarjeta **Revisión y evidencias** muestra su estado.
2. Si la política exige una propuesta de ajuste para la factura aprobada, sigue el flujo de propuesta por partida de la sección siguiente. Para las demás modalidades, guarda primero los cambios en la cabecera y en los conceptos.
3. Abre **Ver evidencias** para distinguir los soportes del origen y los de las revisiones de factura. Los archivos anteriores son antecedentes; no sustituyen el mínimo de la nueva etapa.
4. Si cambió el cobro, pulsa **Solicitar revisión**, explica el motivo y confirma. Se conserva la solicitud anterior en el historial.
5. Espera la aprobación de los responsables. La emisión manual y el timbrado masivo comprueban la versión aprobada antes de contactar al PAC. Si la revisión bloquea la emisión, la pantalla individual muestra el folio de la factura y la causa exacta. En el timbrado masivo, ambos datos aparecen en la fila rechazada del lote.

## Propuesta de ajuste por partida

1. En **Revisión y evidencias**, abre **Capturar una propuesta de ajuste** en el borrador vinculado. Ajusta la cantidad, el precio unitario o el descuento de las partidas existentes y registra el motivo.
2. Envía la propuesta para revisión. La factura conserva los importes aprobados. El expediente muestra el valor anterior, el propuesto y la diferencia por partida, junto con los totales calculados por Facturación.
3. El responsable abre el expediente en **Mis validaciones**, comprueba la comparación, reúne las evidencias exigidas por el proceso y registra su decisión.
4. La aprobación final incorpora los valores propuestos a la factura y habilita la comprobación de esa versión para emitir. Si la propuesta se devuelve o se rechaza, se conservan los importes anteriores.

Con **Permitir reenviar los valores aprobados después de una devolución** habilitado, el borrador devuelto muestra **Reenviar valores aprobados**. Indica el motivo para abrir una nueva revisión de los importes que la factura conserva. Los adjuntos del expediente previo quedan como antecedentes. La nueva revisión exige sus propios adjuntos según el proceso y mantiene el bloqueo de timbrado hasta completar la aprobación.

Si falta un revisor habilitado, la propuesta queda pendiente de asignación y conserva el bloqueo. Una persona con acceso a **Procesos de revisión** puede ubicarla en **Revisores**, abrir el expediente y asignar un suplente con permisos vigentes y un motivo. En una etapa que exige a todos, se reemplazan los cupos faltantes y se conservan las decisiones ya registradas. La reasignación no completa la aprobación.

## Facturas con evidencia de timbrado

En **Evidencias y aprobación**, la factura vinculada con folio fiscal, sello registrado o etapa posterior al timbrado muestra **Corrección fiscal**. Si tienes los permisos vigentes para abrir y confirmar la cancelación y la factura tiene un UUID válido en su folio fiscal, puedes abrir el formulario de cancelación de esa factura. Abrirlo solo permite consultar el comprobante y seleccionar un motivo. Cuando la factura ya está cancelada, consulta el expediente y el comprobante sustituto, si corresponde.

Si hay un sello pero el folio fiscal carece de un UUID válido, la tarjeta remite a una persona autorizada para revisar el comprobante. La corrección posterior usa el procedimiento de cancelación y sustitución de Facturación. Las propuestas, reenvíos y nuevas revisiones de RF-04 se reservan para borradores.

## Avisos de propuestas

En **Procesos de revisión → Diseñar proceso**, configura por separado los avisos **Al asignar**, **Al reasignar** y **Al devolver**. Empiezan desactivados. Guarda y activa la versión para aplicar las reglas a las nuevas propuestas. Cada expediente conserva su versión al enviarse.

Los avisos aparecen en Prefacturas y en el panel de la factura vinculada. La asignación avisa a los revisores habilitados. La reasignación avisa a los suplentes incorporados. La devolución avisa a la persona que envió la propuesta. Los enlaces abren el expediente autorizado o el panel donde Facturación puede corregir la devolución.

Una factura sin prefactura vinculada conserva su procedimiento habitual. Las políticas generales o los procesos restrictivos existentes siguen aplicando.

## Para quien aprueba

En **Mis validaciones**, abre la solicitud asignada. El encabezado distingue una revisión de prefactura de la revisión de una factura vinculada.

- Comprueba cliente, conceptos, impuestos, forma de pago e importes de la copia registrada.
- Busca y filtra los adjuntos por origen. Fotos y PDF se abren en un visor privado con navegación y descarga. Word, Excel y correos se descargan para abrirlos en su aplicación; no se envían a visores externos.
- Reúne la evidencia mínima de tu etapa. Al registrar una decisión, el expediente de esa etapa queda protegido.
- Aprueba si corresponde o devuelve con el motivo de corrección. La aprobación de otra versión no se reutiliza para los nuevos importes.

Abrir un enlace o registrar una rectificación no equivale a aprobar. Cada decisión conserva usuario, fecha, versión y evidencia.

## Configuración administrativa

En **Prefacturas → Procesos de revisión → Política de emisión**, el bloque de cambios de factura ofrece:

| Opción | Operación |
| --- | --- |
| Revisar cambios en la factura | Conserva la prefactura original y revisa la factura modificada. |
| Exigir coincidencia con la prefactura | Requiere corregir el cobro de la factura para que coincida con el origen antes de enviarla a revisión. No permite una adenda para omitir esta regla. |
| Exigir rectificación documentada | Un administrador registra el motivo y una copia de la rectificación. Después se solicita y aprueba otra revisión. El origen histórico no se sobrescribe. |
| Exigir una propuesta de ajuste por partida | Aplica el flujo de propuesta separada a los borradores vinculados con una aprobación previa. Usa los responsables, las reglas y las evidencias del proceso de revisión. |

**Permitir reenviar los valores aprobados después de una devolución** se configura dentro de la política de propuesta. Empieza desactivada. Al desactivarla, las solicitudes que ya se enviaron siguen su recorrido de revisión.

**Exigir nueva revisión tras cambios de cobro** activa la protección posterior a una aprobación también para procesos informativos. Desactivarla no elimina las restricciones de los procesos o de la política general. Guardar configuración requiere su revisión vigente: si otra persona la modifica, debe recargarse antes de guardar.

La instalación usa **Revisar cambios en la factura** y la protección posterior activada. No modifica los responsables, permisos, mínimos de evidencia, procesos ni decisiones existentes.

## Casos de uso

- **Cambia una cantidad después de aprobar:** la revisión anterior permanece como antecedente; se necesita otra revisión antes del timbrado.
- **Cambian precio, descuento, impuesto, moneda, tipo de cambio, cliente o datos de pago:** se comprueba la nueva versión del cobro.
- **Se corrige un correo o una nota interna:** no invalida la huella de cobro de las nuevas revisiones. Las revisiones históricas con un formato anterior pueden requerir una comprobación conservadora adicional.
- **Otro usuario cambia la factura mientras se revisa:** la decisión no autoriza datos distintos de la copia presentada. La guardia de emisión vuelve a comprobar el documento antes del PAC.
- **Hay una rectificación documentada:** queda historial del motivo y de la copia, pero todavía se requiere aprobación.
- **No se tiene acceso al adjunto:** únicamente administradores autorizados y responsables de la revisión correspondiente pueden consultar el expediente. Un enlace no concede permisos.

## Límites técnicos

Los archivos permanecen fuera de la raíz web y se sirven mediante control de permisos e integridad. La vista previa admite PDF, JPEG, PNG y WebP con MIME validado; otros formatos se descargan. No se cambian plantillas PDF fiscales ni documentos emitidos. La migración agrega únicamente configuración y rectificaciones; conserva las tablas y filas anteriores.

## Estado y siguiente paso según configuración

El panel muestra orientación basada en la política general, la modalidad de revisión, la protección de cambios y el tratamiento del origen. Una revisión informativa no implica por sí sola una prohibición de emitir. Las políticas adicionales pueden imponer requisitos y se mantienen todas las comprobaciones del servidor antes del envío fiscal. Consultar el panel no ejecuta esas guardas ni modifica decisiones.

La acción destacada depende del estado y los permisos: solicitar revisión, abrir la revisión existente o consultar evidencias. Los accesos desde factura y prefactura vinculada reutilizan el mismo panel y expediente autorizado. Los textos de cambios describen la copia revisada sin convertir cualquier diferencia en una prohibición general.

La revisión visual armoniza tipografía, controles, estados y cantidades con Prefacturas. No cambia plantillas PDF, logos ni configuración de las instalaciones. Facturación3 conserva su diseño: este cambio no autoriza desplegar allí los recursos visuales.
