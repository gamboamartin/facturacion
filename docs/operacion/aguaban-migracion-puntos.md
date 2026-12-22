# Migración de tomas a puntos de medición en Aguabán

La migración prepara una instalación con el esquema histórico de Aguabán para los modelos de punto, medidor y lectura usados por la sincronización de Facturación. La correspondencia con la toma se conserva en `aguaban_punto_medicion.aguaban_toma_origen_id`. Los puntos nuevos admiten un origen vacío.

- Se conserva el registro de la toma y su código. La migración mantiene clientes, rutas, tipo de punto y coordenadas disponibles.
- Los medidores se relacionan con el punto de su toma actual cuando la relación es inequívoca. Los equipos de inventario pueden quedar sin punto asignado.
- Las lecturas históricas reciben la referencia al punto y conservan su ID, UUID, evidencia, datos históricos y referencia a la toma. La relación actual del equipo no basta para identificar qué medidor produjo una lectura histórica.
- Las lecturas nuevas pueden registrarse por punto, con medidor opcional, con las reglas de la sincronización. Se conserva la unicidad global del UUID.
- Un conflicto de correspondencia requiere revisión antes de ejecutar la migración. Conserva las coordenadas desconocidas como nulas.

## Desarrollo y pruebas

Consulta primero el plan desde una copia aislada de la base de Aguabán con datos de prueba. El argumento `--database` debe coincidir exactamente con la base declarada por la instalación.

```sh
php tools/migrations/aguaban_punto_medicion.php --app=/ruta/facturacion --database=aguaban
```

Antes de aplicar, conserva una copia restaurable del esquema y los datos y pausa las escrituras de la API móvil durante el cambio. Los cambios DDL de MySQL pueden aplicar aunque falle una operación posterior. El instalador debe ser repetible y los conflictos se resuelven sin editar filas a ciegas. Aplica en el ambiente autorizado con el nombre exacto de la base y el servidor devuelto por el plan.

```sh
php tools/migrations/aguaban_punto_medicion.php --app=/ruta/facturacion --database=aguaban \
  --apply --entorno=pruebas --confirmar-base=aguaban --confirmar-servidor='servidor_del_plan'
```

Comprueba el plan otra vez, que las tomas, lecturas y evidencias originales sigan identificables y que un punto permita relacionar más de un medidor. Revisa la sincronización con una cuenta y datos ficticios. Si hay que revertir después de reanudar las capturas, conserva primero las escrituras posteriores para su conciliación. Restaura esquema y código de la misma revisión de respaldo.

## Asignación de medidores

En **Aguabán → Medidores**, asigna el equipo a su punto de medición y selecciona su propietario y función:

- **Aguabán (control)** identifica la fuente del consumo del punto.
- **Cliente (contraste)** identifica el medidor opcional cuya lectura se conserva por separado.

Cada punto admite un medidor activo por función. Un punto puede permanecer sin medidores mientras se configura. Para reemplazar un equipo, desactívalo y asigna el sustituto. Conserva el equipo anterior y sus lecturas para consultar el histórico. El identificador del medidor distingue capturas del mismo punto y turno.

La migración de roles agrega un índice único condicional. Ejecuta primero el plan con `tools/migrations/aguaban_medidor_roles.php` y confirma que no hay asignaciones duplicadas. El cálculo de consumo, la comprobación de concordancia y el cierre del periodo corresponden a las siguientes etapas.
