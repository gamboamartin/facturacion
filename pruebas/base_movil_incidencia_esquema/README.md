# Esquema de incidencias móviles

Migración aditiva para el modelo `base_movil_incidencia` y el registro que construye `app_dispositivo::sincroniza_incidencias`. Solo crea `base_movil_incidencia`; no registra acciones, concede permisos ni modifica dispositivos o usuarios.

El helper `EsquemaBaseMovilIncidencia` ofrece:

- `sql(PDO)`: lee los padres y devuelve el DDL, sin aplicarlo.
- `validar(PDO)`: exige columnas, tipos, nulabilidad, valores predeterminados, índices y las dos FK esperadas. Rechaza tablas parciales y restricciones CHECK adicionales.
- `aplicar(PDO)`: exige conexión fuera de transacción y serializa la instalación con un bloqueo nominal. Crea únicamente cuando falta la tabla; una tabla preexistente debe pasar la validación y se conserva íntegra. Devuelve `creado`, hash de la base y hash del SQL; al crear incluye también el hash de SHOW CREATE TABLE.

No hay DROP ni reparación automática de objetos incompatibles. El DDL aditivo se conserva al restaurar código anterior. Antes de aplicar a una instalación se requiere respaldo verificado y revisión del SQL con los tipos efectivos de esa base.

## Decisiones del esquema

- Las FK de dispositivo y usuario adoptan el tipo efectivo INT/BIGINT y signedness de sus claves primarias InnoDB. No se alteran los padres. No hay cascadas ni restricciones de unicidad añadidas sobre los eventos.
- `tipo_incidencia` y `nivel_severidad` no son enumeraciones; el segundo es opcional. Coordenadas DOUBLE opcionales, sin rangos geográficos nuevos.
- `datos_diagnostico` es LONGTEXT opcional: la API admite tanto cadenas libres como JSON serializado; no se impone JSON válido.
- Los tiempos de dispositivo y servidor son DATETIME sin valores predeterminados: los proporciona la API. Las fechas de auditoría usan CURRENT_TIMESTAMP y el estado inicial `activo` coincide con el ORM y el dispositivo existente.
- Los códigos/descripciones auxiliares del ORM son opcionales porque el registro de esta API no los proporciona. El ORM real aporta los usuarios de auditoría; no se inventan identidades ni códigos.

## Ensayo aislado

El ejecutor requiere una base QA dedicada inicialmente vacía, con nombre fijo `qa_base_movil_incidencia_20261201`, servidor sin TCP y usuario limitado a esa base. Comprueba DSN e identidad efectiva antes de crear o borrar tablas. El archivo privado de conexión tiene las claves `dsn`, `user` y `password`; no debe guardarse en Git.

```sh
php pruebas/base_movil_incidencia_esquema/ejecutar.php /ruta/privada/secret-incidencia.json
```

Opcional: `QA_INCIDENCIA_DEPS` apunta a una copia aislada del proyecto con su vendor instalado. El valor por defecto corresponde al laboratorio de este despliegue. Las clases de configuración del ensayo son ficticias; no se carga configuración privada de la aplicación.

La salida JSON exige `PASS_BASE_MOVIL_INCIDENCIA_ESQUEMA` y `base_limpia=true`. Cubre 15 casos nativos, incluida inserción con el modelo ORM real y el payload mínimo de la API dentro de una transacción revertida, en SQL estricto. Verifica idempotencia, preservación de filas, FK, unsigned, metadatos incompatibles, ausencia de restricciones JSON y rechazo de transacción abierta. Limpia únicamente las tres tablas sintéticas conocidas de su base dedicada.

Este ensayo no realiza llamadas HTTP, autenticación JWT, operaciones VPN ni cambios en usuarios o permisos reales. Los tests de migraciones se ejecutan aparte de la batería registrada de aplicación.
