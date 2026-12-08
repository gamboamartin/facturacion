# Contrato del paquete singular `gamboa.martin/validacion`

Suite de caracterización de la versión **5.43.0**, referencia Git `47c851beb19e0d7c957be5e498722b0704efff55`. El paquete plural `gamboa.martin/validaciones` es distinto: se carga aquí como consumidor heredado, junto con `administrador/modelado/validaciones` y los generadores de fragmentos SQL `where` y `base/orm/where`.

Los datos son ficticios. El cargador PSR-4 de Composer se restringe a ocho fuentes reales declaradas; no se carga el autoload global ni archivos de configuración de la aplicación. PHP arranca sin configuración INI y sólo habilita mbstring; no se habilitan extensiones de BD. No se abre sesión PHP, no se ejecuta SQL, no se usa PAC y no se hace ninguna instalación ni descarga. Las funciones de red y ejecución de procesos PHP están deshabilitadas.

Después de la revisión estática y autorización para ejecutar:

```sh
FUENTE_VENDOR=/ruta/absoluta/candidato/vendor python3 pruebas/validacion_satis/ejecutar.py
```

La variable es obligatoria: no existe fallback a un vendor anterior ni al código de GitHub. El ejecutor verifica manifiestos, hashes acordados, casos/orden/conteo y fuentes inmutables antes y después. El cambio de procedencia Composer se valida aparte mediante lock y artefacto Satis, conservando idéntico código del paquete.

Las expectativas se fijaron por lectura del código y contratos existentes antes de ejecutar. Se conserva el comportamiento real: `valida_ids` devuelve un array de éxito; los predicados de formato devuelven false; las validaciones estructurales generan arrays de error y estado global; una validación posterior exitosa no borra ese estado. La fecha comprueba formato mediante regex, no calendario completo. Estos límites no constituyen una nueva regla de negocio ni una certificación de correos/RFC/calendarios reales.

Ante cualquier fallo, recurso ausente o ejecución incompleta, se detiene la integración: no realizar commit ni despliegue ni adaptar expectativas para ocultar el resultado. Esta suite no sustituye la batería registrada completa, la identidad del artefacto/tag ni las pruebas reales de BD, interfaz, documentos o servicios.

## Constructor y estado de error previo

El caso `error_previo_no_se_borra_en_validacion_exitosa` conserva sus expectativas: una validación exitosa sobre una instancia ya construida devuelve true y mantiene la señal de error previa. Su preparación construye la instancia **antes** de activar esa señal. No es equivalente a intentar construir otra instancia después de un error: el constructor original detecta el estado global, imprime `Error al inicializar regex` y termina el proceso mediante `exit` con código cero. La biblioteca no se modifica para cambiar esa conducta.

Dos procesos PHP separados observan ambos casos, además de los 41 casos originales (43 en total). Cada uno imprime `ANTES` y el estado previo. Sólo el limpio debe alcanzar `DESPUES` y producir una instancia de la clase real. Un observador de cierre acredita hashes, aislamiento, estado y ausencia/presencia de finalización; no convierte un exit cero anticipado en éxito. El runner conserva el dump original íntegro del caso legado y stderr de ambos procesos en evidencia privada con directorio 0700 y archivos 0600, por defecto `pruebas/resultados/validacion-satis-constructor/ejecucion-*` o bajo `QA_OUTPUT` explícito. La salida principal muestra únicamente el resultado de esos dos casos, ubicación de evidencia y las salidas normales del contrato. Los hashes incluyen también `constructor_aislado.php` y se comprueban antes/después.

Se verifican prefijos/sentinelas exactos y el encabezado original del error. Las rutas y líneas internas del dump dependen de la instalación: se preservan sin filtrar, se acredita su SHA256 y el observador debe coincidir íntegramente con el JSON esperado. No se reemplaza el dump por un mensaje artificial ni se cambia una expectativa para esconder la terminación.
