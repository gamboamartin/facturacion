# Validacion singular 5.43.0 mediante Satis

Revisión de contratos: **8 de diciembre de 2026**. El alcance de despliegue de esta entrega continúa limitado a **facturacion.ivitec.mx**. La batería histórica se incorpora sin cambiar sus 43 casos ni sus expectativas; su ejecución actual acredita el código cargado desde el vendor QA indicado explícitamente. La publicación privada, el inventario de versiones y la procedencia del lock requieren la evidencia independiente del despliegue; no se deducen de estos contratos.

Esta migración conserva `gamboa.martin/validacion` **5.43.0**, referencia `47c851beb19e0d7c957be5e498722b0704efff55`. Es una biblioteca distinta del paquete plural `gamboa.martin/validaciones`. No se modifica su código, API, respuestas, herencia ni requisitos.

## Distribución y recuperación

Satis conserva las 66 versiones estables publicadas y la captura de `dev-main`, con sus referencias y archivos originales. El historial y todos los tags también se respaldan mediante un bundle Git. Las entradas de Composer 1 y 2 se verifican frente a los archivos de cada referencia; los 11 archivos de 5.43.0 coinciden con el ZIP oficial y el vendor anterior probado.

La raíz de cada aplicación consumidora debe incluir el nombre **singular** en `repositories[].only` del repositorio canonical `https://paquetes.ivitec.mx`. Composer no hereda repositorios declarados dentro de dependencias. El lock utiliza el ZIP HTTPS autenticado de Satis, con checksum y la misma referencia; no contiene fallback source a GitHub ni notificación a Packagist para este paquete. Las demás dependencias y sus versiones se conservan.

El constructor de publicaciones utiliza una llave de GitHub de solo lectura. Los consumidores utilizan su autenticación normal de Satis fuera de Git. No se desactiva TLS, no se amplían listas de IP y no se cambian contraseñas ni protecciones de Composer.

La publicación del catálogo usa bloqueo y reemplazo atómico del enlace, preservando los artefactos e índices anteriores. Se conserva el release previo para recuperación. No reemplazar ZIP publicados ni mover tags.

## Contratos y comportamiento observado

`pruebas/validacion_satis/ejecutar.py` comprueba 41 contratos existentes con clases y consumidores reales, más dos procesos aislados del constructor: 43 casos. Verifica ocho fuentes y la superficie pública; no abre BD, sesión, red ni PAC y no carga configuración privada. La batería registrada completa añade integración nativa, frontend y documentos.

El caso de conservación del error crea la instancia con estado limpio y después activa `errores::$error`. El método `valida_existencia_keys` debe devolver `true` para los datos válidos y conservar el error previo. Las dos expectativas originales permanecen intactas: no se limpia el estado para forzar el éxito.

Por separado se acredita la conducta histórica del constructor: con estado limpio termina y crea la instancia real; con error previo imprime `Error al inicializar regex` y ejecuta `exit`. El código cero del proceso no se interpreta como éxito: se exigen los marcadores, la ausencia de finalización en el segundo caso, el mensaje original y los hashes de las fuentes. El dump íntegro se conserva en evidencia privada 0600. Esta migración documenta esa conducta; no cambia la biblioteca ni promete corregirla.

## Alcance por interfaz

El despliegue autorizado corresponde únicamente a **facturacion.ivitec.mx**. Facturación 3, Guttell, FinArq, Aguaban y las interfaces antiguas permanecen sin cambios. Las interfaces excluidas pueden conservar locks que apuntan a GitHub. Publicar sus versiones en Satis no adapta esos locks: antes de reinstalar una interfaz excluida se requiere migrar su manifiesto raíz, lock y autenticación, preservando su versión.

La comprobación del acceso se realiza mediante la ruta HTTPS normal del servidor de IVITEC: DNS `paquetes.ivitec.mx` → `31.220.98.150`, origen `31.220.98.150`, segmento previamente autorizado. Se exige HTTP 401 sin autenticación y 200 con las credenciales vigentes, conservando TLS y reglas. Un origen loopback no autorizado no se agrega a la lista ni se utiliza para eludirla.

El retiro de versiones de Packagist requiere autorización específica del propietario. No confundir una retirada recuperable de versiones estables con la eliminación permanente de la entrada de desarrollo. La ficha histórica, copias previamente descargadas y las instalaciones excluidas requieren un tratamiento explícito.
