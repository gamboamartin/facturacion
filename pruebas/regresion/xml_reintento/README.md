# Regresión de preparación y reintento del XML

Ejecuta los métodos reales `genera_xml` y, en el fallo de archivo previo al envío,
`timbra_xml` de `_transacciones_fc.php`. Los modelos de persistencia, la generación
CFDI y el transporte son dobles; los archivos son ficticios en un directorio temporal
exclusivo. No carga configuración privada, abre BD ni llama al PAC.

Cubre escrituras completas, falsas, parciales y excepciones; detención antes de
consultar/modificar documentos; un alta y una regeneración legítima sin duplicar
el vínculo; filtro por código XML igual en existencia/lectura para los tres módulos;
y aislamiento/restauración de cargas anidadas `documento`/`DOCUMENTO`.

El doble del documento modifica `$_FILES` para comprobar que el `finally` restaura
el contexto en éxito, error y excepción, incluyendo su ausencia original. No se
simula como éxito un intento fiscal incierto: las guardas existentes de
`timbrado_guardia` siguen rechazando estados pendientes de revisión; no se alteraron.
El caso TIMBRADO también confirma que no se regenera el archivo ni se llama al PAC.

Estas pruebas verifican un defecto concreto de preparación de archivos y su
endurecimiento. No demuestran que un caso productivo concreto sufra ese defecto ni autorizan
reenviar documentos cuyo intento requiere conciliación.
