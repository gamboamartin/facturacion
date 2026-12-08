# Contratos de `gamboa.martin/where` v3.5.1

Referencia `2d072cc51fa56d1e79868001abb8f717a0edf03f`. La migración modifica únicamente distribución hacia Satis: se conserva el código y todos sus contratos de generación SQL, incluidos sus espacios y errores históricos.

```sh
FUENTE_VENDOR=/ruta/absoluta/vendor python3 pruebas/where_satis/ejecutar.py
```

Se ejecutan 41 contratos y dos procesos aislados del constructor (**43 casos**). Las expectativas se fijaron por lectura del código antes de ejecutar: igualdad y LIKE, valores escapados mediante addslashes, cero, subquery, IN/NOT IN, fechas y rangos, comparaciones, estructura de nueve componentes, validaciones y estado de error. Incluye el consumidor real `base\orm\where::in_sql`, sin dobles de biblioteca.

La superficie pública completa se verifica por Reflection; las nueve fuentes reales de Where, SQL, validaciones y el adaptador del administrador se cargan mediante Composer PSR-4 restringido y se comprueban por SHA256 antes/después. PHP arranca sin INI y habilita solo mbstring; sin extensiones BD, autoload global, configuración privada, sesión persistente, red ni PAC. Los fragmentos SQL son ficticios y **nunca se ejecutan**.

El constructor con error global previo termina dentro de `validacion` mediante exit cero: el runner exige dump original, marcadores, hashes y ausencia de finalización. Los dumps quedan en evidencia privada 0700/0600, no en la salida principal. Ninguna expectativa histórica se modifica para normalizar ese comportamiento.

Límites relevantes: `verifica_tipo_filtro('')` acepta su valor predeterminado local, pero `genera_sentencia_base` con tipo vacío conserva la salida vacía. Algunos métodos interpolan directamente expresiones/campos y no todos aplican el mismo escapado. Caracterizar no certifica seguridad contra inyección, reglas fiscales ni semántica del motor. Tampoco acredita todas las versiones, ZIP Satis, todos los consumidores o despliegue; esas verificaciones son independientes.

Ante fallos, detener integración y discutir antes de cambiar expectativas. No modificar vendor ni algoritmos en esta migración. El despliegue autorizado se limita a IVITEC, conservando permisos, configuración y UI.
