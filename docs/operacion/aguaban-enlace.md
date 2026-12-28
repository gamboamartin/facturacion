# Aguabán · Enlace de medición y prefacturas

El piloto permite configurar un servicio por punto de control, en m³, y generar un borrador al confirmar su vista previa. El enlace consulta el cierre de Medición y usa el alta nativa de Prefacturas. La emisión de la factura, el timbrado y el envío a revisión siguen los procedimientos existentes.

## Configuración

1. Verifica que el punto esté activo, sea una toma o pozo, tenga cliente y cuente con un medidor de control. El cliente debe tener una sucursal disponible en Prefacturas. Usa un producto activo con unidad de servicio E48 y la configuración fiscal correspondiente.
2. Abre **Aguabán → Enlace de medición y prefacturas → Configurar servicios**. Selecciona el punto, la sucursal del receptor, el producto y la cabecera comercial. Define el nombre del servicio, el precio por m³ en la moneda elegida y la vigencia. El precio debe ser positivo y admite seis decimales. La fecha de referencia puede ser el fin del periodo medido (predeterminada) o la emisión. La tarifa se aplica al volumen completo del cierre.
3. Guarda la regla. Las fechas son inclusivas. Las reglas activas del mismo punto deben usar el mismo criterio de fecha y sus periodos deben ser distintos. Para programar una tarifa nueva después de una abierta, elige **Sustituir una tarifa abierta**. El sistema cierra la anterior el día previo al inicio de la nueva y rechaza el cambio si invade fechas ya utilizadas. Una tarifa con fecha final puede ir seguida de otra a partir del día siguiente.
4. En **Seguimiento**, busca por servicio, punto o receptor y filtra por fechas y estado. Las fechas de medición son inclusivas. La fecha de emisión se elige por separado.
5. Selecciona un cierre por vincular, indica la fecha de emisión y abre la vista previa. Revisa el periodo, los m³, el precio, las evidencias y los impuestos. Confirma el alta. La vista previa no escribe datos ni reserva folio.
6. Abre el expediente del cierre en Medición para seleccionar los respaldos y enviarlos a RF-04. El seguimiento del enlace muestra el vínculo comercial, la revisión y el estado de la factura. El folio e ID requieren la acción de consulta o de modificación de factura. El acceso directo usa la acción nativa de modificación.

## Ejemplo con datos ficticios

Para la tarifa de Aguabán captura **57.47 MXN por m³** y selecciona **IVA incluido**. El sistema usa el IVA de la configuración fiscal efectiva del servicio y desglosa el importe de la partida. La tarifa con IVA incluido requiere un único traslado de IVA por tasa positiva y sin retenciones.

| Consumo | Base del servicio E48 | IVA al 16 % | Total |
| --- | ---: | ---: | ---: |
| 1 m³ | 49.54 | 7.93 | 57.47 |
| 40 m³ | 1,981.72 | 317.08 | 2,298.80 |

El sistema multiplica el volumen completo por el precio final, redondea el total a centavos y después obtiene la base. Si el redondeo del impuesto impide reproducir el total pactado, la vista previa informa la diferencia y detiene el alta. Las reglas anteriores conservan su precio antes de impuestos. Para cambiar la modalidad crea una nueva vigencia.

El cierre del 1 al 2 de diciembre contiene 40.000 m³. Con una tarifa del enlace de 25.000000 MXN por m³, la partida lleva cantidad 1, unidad E48 e importe de 1,000.0000 MXN antes de impuestos. El enlace multiplica en enteros y redondea a cuatro decimales. Prefacturas valida la partida y calcula los impuestos. La lista comercial de precios queda fuera del cálculo de la tarifa.

Si el 1 de enero entra en vigor una tarifa de 30 MXN por m³, con el criterio de fin del periodo el cierre de diciembre conserva la tarifa de 25 aunque la emisión sea en enero. Una captura de enero de 40 m³ genera un servicio de 1,200 MXN. Con el criterio de emisión se toma la tarifa vigente en la fecha de emisión. El historial conserva el precio, el volumen, el importe y la fecha aplicados cuando se creó cada borrador.

## Permisos y trazabilidad

La sección `aguaban_enlace` se administra por `adm_accion_grupo`. El instalador concede inicialmente las acciones al grupo activo Administrador Sistema. Se comprueban las acciones y el alcance de la sesión en cada operación. La pertenencia al grupo se valida con los mecanismos nativos.

- `lista` requiere consultar Medición y Prefacturas. Se aplica el alcance por ruta.
- `configurar` y `guardar_regla` permiten ver los catálogos, crear reglas y cambiar su estado.
- `previsualizar` y `generar` requieren preparar la prefactura en Medición y el permiso de alta en Prefacturas.
- `aguaban_enlace_regla` guarda la configuración. `aguaban_enlace_origen` conserva la regla, la huella, el precio por m³, el volumen, el importe del servicio y la fecha efectiva de la tarifa para el vínculo de `aguaban_medicion_prefactura`. El alta y el registro del origen comparten transacción. Un reintento idéntico recupera el borrador originado.
- La vista consulta la relación con `fc_prefactura_factura` y el estado de la revisión. Una factura vinculada puede estar pendiente de timbrado.

## Instalación y comprobación

El plan indica `agregar_iva_incluido` para una instalación previa del enlace. La migración añade la columna a `aguaban_enlace_regla` con valor inicial 0 para las reglas existentes. El valor 1 indica IVA incluido. Repite el plan para confirmar que la actualización quedó aplicada.

Verifica la revisión y el ambiente, respalda el esquema, los datos y los permisos. Comprueba que Medición y Prefactura estén instaladas. El plan de solo lectura se ejecuta desde la raíz de la aplicación.

```sh
php tools/migrations/aguaban_enlace.php --app="$PWD" --database=aguaban
```

Para aplicar, usa el servidor confirmado por el plan y una cuenta de mantenimiento con permisos de DDL. Si la cuenta de aplicación carece de esos permisos, el responsable de la base ejecuta `AguabanEnlaceMigracion::ejecutar($base, true)` sobre una conexión administrativa local. El DDL se confirma por separado de los permisos. Repite el plan y comprueba que no queden tablas pendientes y que la sección esté registrada. Repetir la instalación no vuelve a conceder permisos revocados.

La prueba `python3 pruebas/aguaban_enlace/ejecutar.py` utiliza el laboratorio aislado. Comprueba el cierre de 40 m³, la ACL por grupo, la vista previa, la tarifa según fecha, el alta, la reversión ante un fallo, los reintentos concurrentes y el envío a RF-04. El vínculo con factura se simula en la base ficticia. Las pruebas de navegador se ejecutan con `python3 pruebas/frontend/aguaban_enlace/probar_enlace.py`.

## Reversión

Si existen tarifas con IVA incluido, suspende su uso antes de volver a una versión que solo interpreta tarifas antes de impuestos. Conserva la columna y el historial hasta completar la conciliación.

Si se requiere volver a la revisión anterior, suspende las nuevas operaciones del enlace, deshabilita su sección y conserva los datos y asociaciones para conciliación. Recupera el código probado y comprueba el acceso a Medición y Prefacturas. Si hay borradores o vínculos, conserva las tablas y los archivos. La eliminación de los objetos nuevos solo procede cuando están vacíos y se comprobó el respaldo.

La consolidación de varios puntos, la separación y el reparto se revisan después de validar el piloto general de un servicio por cierre.
