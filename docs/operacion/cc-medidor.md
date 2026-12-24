# Control Consumo · catálogo de medidores

El catálogo general `cc_medidor` usa `cc_tipo_medidor_id` en el formulario, el ORM y el paquete de instalación. El esquema heredado de Aguabán pruebas usa `tipo_medidor_id`. La discrepancia impide el JOIN del listado y deja sin valor la columna obligatoria durante el alta. El formulario de edición ahora muestra el tipo actual y permite seleccionar otro. El catálogo operativo `aguaban_medidor` tiene su propio esquema.

## Preparación y aplicación

Trabajar en MySQL 8 con las escrituras del catálogo detenidas, copia verificable de ambas tablas y acceso DDL. Registrar los nombres de las restricciones, los índices y la cantidad de filas antes de continuar. El CLI consulta la base configurada y exige confirmar el servidor y la base locales para ejecutar el cambio. Desde la raíz de Aguabán pruebas, consultar primero el plan.

```bash
php tools/migrations/cc_medidor.php --app="$PWD" --database=aguaban
```

En el esquema heredado, el plan devuelve `pendiente: true` y el nombre de la FK y del índice existentes. La migración exige una sola columna candidata, tipo `int` o `bigint` compatible con la clave primaria, índice y FK restrictiva hacia `cc_tipo_medidor.id`. Si ya existe la columna canónica y la relación es correcta, la aplicación es idempotente. Ante una discrepancia, detener el procedimiento y revisar el esquema.

Sustituir `SERVIDOR_DEL_PLAN` por el nombre confirmado. Para desarrollo usar `--entorno=desarrollo`, `--database=facturacion` y `--confirmar-base=facturacion`.

```bash
php tools/migrations/cc_medidor.php --app="$PWD" --database=aguaban --apply \
  --entorno=pruebas --confirmar-base=aguaban --confirmar-servidor=SERVIDOR_DEL_PLAN
```

El único DDL es `ALTER TABLE cc_medidor RENAME COLUMN tipo_medidor_id TO cc_tipo_medidor_id`. MySQL conserva los valores, el tipo, la FK y el índice. El CLI vuelve a comprobar la relación después del cambio. El DDL hace confirmación implícita. Si la ejecución se interrumpe, consultar el plan antes de repetirla.

## Verificación

Volver a consultar el plan y confirmar `pendiente: false`. Revisar el total de filas y la correspondencia de los tipos. En Control Consumo → Medidores, comprobar listado, búsqueda por tipo y selección del tipo actual en edición. La prueba de regresión usa MySQL privado con datos ficticios y verifica también el esquema de instalación, reversión, integridad y CRUD.

```bash
python3 pruebas/cc_medidor/ejecutar.py
```

## Reversión

Solo para una instalación cuyo plan inicial indicó la columna heredada y cuyo cambio se aplicó. Detener escrituras, verificar la copia, usar los mismos datos de destino y sustituir `--apply` por `--revert`. Esto restaura el nombre anterior y mantiene los registros. Confirmar el resultado mediante el plan y verificar la versión compatible del consumidor antes de reabrir su acceso.
