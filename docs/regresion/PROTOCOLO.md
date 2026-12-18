# Regresión de Facturación desde el 16 de noviembre de 2026

## Ejecución única
Desde la raíz de una copia local aislada:

    composer install --working-dir=pruebas/herramientas --no-plugins --no-scripts
    python3 pruebas/regresion/ejecutar_phpunit.py

El segundo comando es la puerta unitaria previa a commit. Ejecuta PHPUnit, exige todos los casos del registro sin omisiones y guarda `pruebas/resultados/resultado.json` con hashes, fecha, salida y código de retorno. `pruebas/resultados/phpunit.xml` contiene los resultados JUnit. Cualquier fallo, excepción, ausencia de PHPUnit, tiempo agotado o diferencia de conteo bloquea el commit. No reutilices un resultado obtenido antes de un cambio relevante.

Ejecutor: PHPUnit 10.5.66 fijado en `pruebas/herramientas/composer.lock`, independiente del Composer de aplicación. Requisitos: Python 3, PHP 8.3, Composer y las extensiones que PHPUnit exige. Instalación sin plugins ni scripts. El XML descubre únicamente clases `*Test.php` bajo `pruebas/regresion`, con procesos separados y sin autoload/configuración de aplicación. Los dobles usan datos ficticios, sin conectar PDO ni servicios. PHPUnit conserva sus dependencias dentro de `pruebas/herramientas/vendor`, ignorado por Git; se reconstruyen con el lock.

Comando directo para diagnóstico, sin sustituir la puerta de registro:

    php pruebas/herramientas/vendor/bin/phpunit -c phpunit.xml

El registro central vive en `pruebas/regresion/registro.json`. Añade cada suite con sus casos, entradas, expectativas, número previsto y límites. La batería completa (`python3 pruebas/ejecutar_completa.py`) añade las suites complementarias y las de interfaz según los requisitos del laboratorio. Conserva las expectativas vigentes hasta confirmar un cambio en la regla de negocio.

## Incidentes y verificación antes de desplegar

1. Identifica el resultado esperado, el flujo, el ambiente y la revisión activa. Reproduce el síntoma con datos ficticios o reúne evidencia de solo lectura. Distingue los hechos confirmados de las hipótesis.
2. Clasifica la causa con evidencia. **Regla de negocio** cuando cambió el resultado esperado y el responsable del proceso debe validar la nueva regla. **Configuración** cuando el código permite el resultado y falta o difiere un permiso, acción, transición, catálogo, dato o parámetro operativo. **Código** cuando el comportamiento falla con una configuración válida. Si intervienen varias causas, identifica la principal y los factores adicionales. Si falta evidencia, indica qué dato o comprobación permitiría decidir.
3. Para una corrección de código, agrega o amplía una prueba automatizada en el punto de entrada o contrato que falló. Comprueba que el caso específico falla en la revisión anterior y pasa con el candidato. Usa un caso válido de control y casos de error o reintento pertinentes. Registra la identidad en la batería y mantén ficticios los datos, servicios y credenciales. Para una corrección de configuración, verifica el estado antes y después con la comprobación reproducible que corresponda.
4. Antes de desplegar cualquier cambio, ejecuta las puertas vigentes en una copia aislada de la revisión exacta. Usa la puerta unitaria registrada para cambios de código y las integraciones pertinentes al flujo, dependencias y contratos afectados. Cumple también las suites obligatorias del registro y los requisitos del ambiente. En Facturación 3 de Konsulta, verifica además el parche sobre la base activa y las huellas de la proyección que se publicará. Probar solo el árbol de la rama no acredita una proyección con archivos históricos.
5. Si una comprobación requerida falla o no puede ejecutarse, detén la publicación y documenta el comando, el resultado, la capa pendiente y el recurso o corrección que falta. Reproduce un fallo ajeno en la revisión base cuando sea posible, conserva el caso y registra el resultado de la batería completa como bloqueado hasta resolverlo. Cambia una expectativa únicamente cuando esté confirmado que cambió la regla de negocio correspondiente.
6. Registra en Drive la causa, la revisión y el ambiente, el resultado antes y después, las pruebas ejecutadas y lo que sigue sin comprobarse. Después de la activación, valida la salud del sitio y el flujo pertinente con comprobaciones acordes con el alcance autorizado.

Mantén los timbrados y correos de prueba en un laboratorio aislado con un PAC simulado y un transporte controlado. Los resultados deben distinguir la lógica verificada de la conectividad o entrega real.

## Alcance y decisiones
Esta primera batería cubre contratos unitarios de modelos y controladores FC factura, nota de crédito y complemento de pago. No equivale a pruebas completas de integración, persistencia, navegador, timbrado, pagos, cancelaciones o PDF. Antes de despliegue verificar respaldo recuperable, compatibilidad, pruebas pertinentes y plan de recuperación. Nunca ejecutar operaciones reales con esta batería. Los fallos o cambios de expectativas requieren discusión con Martín; no adaptar pruebas para ocultar errores.

## Pruebas anteriores
Inventario adjunto: 78 archivos de main `14e8dbaf6e3ad70797315fdc28240228e7f1acdc`. Se retiraron del conjunto activo de esta copia 72 archivos de `tests/` y la caché PHPUnit. No se eliminaron definitivamente. Respaldo completo `pruebas-anteriores.tar.gz`, SHA256 `bf6dc11f339fd16f31348c729a7cdda7015431ec0d538d3320ac269c5b4f1661`; cada contenido se verificó contra el inventario antes del traslado. El origen y producción no se modificaron. Cinco scripts test_* de herramientas de migraciones permanecen en su ubicación, fuera del ejecutor nuevo, pendientes de revisión específica; no se han ejecutado ni retirado.

Para recuperar las pruebas anteriores, comprobar SHA256 del archivo y de cada entrada del inventario, y extraer el tar en otra copia aislada vacía. No extraer sobre producción ni sobre trabajo sin respaldo. El respaldo está conservado externamente a esta copia y debe custodiarse junto al registro antes de integrar el cambio.

## Diferencia detectada en Partida
La expectativa original CP incluye `total` y `total_retenciones`. main verificado conserva ambos. El candidato de rendimiento Partida los omitía y falla ese contrato. No se cambió la expectativa; no integrar ese candidato sin resolver y discutir la diferencia. Rendimiento permanece fuera del alcance de esta entrega.

## Estado de integración
No hay commit, push ni despliegue. No se instalaron hooks ni se modificó Composer de aplicación. Las dependencias de desarrollo aisladas se fijan en herramientas/composer.json y composer.lock: el control previo a commit queda explícito mediante este ejecutor y la regla del proyecto. Las referencias técnicas originales se conservan cuando son identificadores de código.

## Capas posteriores
La integración con PAC sandbox y CSD de prueba será una batería separada, explícitamente autorizada. No forma parte de estos contratos unitarios ni requiere aquí secretos, red o certificados. No se transmitió información al PAC.
