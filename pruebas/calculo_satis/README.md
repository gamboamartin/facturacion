# Contratos de `gamboa.martin/calculo` v5.0.0

Caracterización de la referencia `fa910c793b040fa9af0c038a0f80d33e2cd89bf4`, conservando el código y sus respuestas históricas. Esta migración cambia únicamente la distribución de Composer hacia Satis: los contratos no corrigen ni reinterpretan reglas de fecha, calendario o errores.

Ejecutar desde la copia QA, con el vendor candidato explícito:

```sh
FUENTE_VENDOR=/ruta/absoluta/vendor python3 pruebas/calculo_satis/ejecutar.py
```

Se ejecutan 34 contratos y dos procesos del constructor (36 casos). El runner exige hashes de cuatro fuentes reales, superficie pública exacta, identidades/orden/conteo y fuentes inmutables antes/después. Usa Composer PSR-4 restringido, nunca el autoload global; PHP sin INI carga únicamente mbstring, sin extensiones de BD. Red, procesos y sesiones persistentes están deshabilitados; no se carga configuración privada, PAC ni servicios. Los dumps históricos del constructor quedan en evidencia privada 0700/0600 bajo `pruebas/resultados/calculo-satis-constructor/` o `QA_OUTPUT` explícito.

Expectativas fijadas por lectura de v5.0.0 antes de ejecutar: `microtime_float()` devuelve segundos enteros de `time()`, las diferencias entre fechas son absolutas e incluyen ambos extremos; la edad usa años absolutos de DateTime incluso para fechas futuras. La regex permite algunos días que DateTime/strtotime normalizan. El formato `Y-m-dTH:i:s` contiene `T` sin escapar y produce la abreviatura de zona; se acredita en UTC y también el error histórico al reutilizar ese formato desde `rangos_fechas`. No son reglas nuevas ni una certificación fiscal del calendario.

Una instancia construida antes de activar `errores::$error` conserva esa señal: edad puede devolver un entero, mientras la resta propaga el error existente. Construir una instancia nueva con error previo termina dentro del constructor de validación mediante `exit` cero. El runner no acepta ese código como éxito por sí solo: exige el dump original, los marcadores, hashes y ausencia de finalización.

Los consumidores localizados (`services::get_fecha_filtro_service` y `adm_session`) inicializan locks u ORM; no se ejecutan aquí. La batería registrada completa y la identidad de los ZIP/locks Satis se verifican por separado. Ante fallo, detener publicación; no adaptar expectativas para obtener un resultado verde.
