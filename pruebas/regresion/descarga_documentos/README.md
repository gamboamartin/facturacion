# Adaptador de documentos y endpoint de descarga masiva

`DescargaDocumentosTest` ejecuta el adaptador real con dobles ORM que registran parámetros y archivos sintéticos temporales propios: filtros/proyección/rango/LIKE/OR/IN, límites, raíces seguras, XML/UUID/DOCTYPE/entidades, modo XML sin PDF, firma PDF y estados fiscales. No carga configuración privada ni ejecuta consultas SQL.

`DescargaMasivaControladorTest` ejecuta el trait real con PDO ACL simulado, configuración temporal y motor/adaptador dobles: método HTTP, CSRF, cláusulas de entidades activas, formatos autorizados, contexto de usuario/sección/sesión, proyección DTO, respuestas y ausencia de inicialización PDF en modo XML. La segregación y la persistencia del motor real se verifican en `descarga_lote`; Un caso adicional carga la fábrica PDF y el destino temporal reales con generadores falsos: verifica selección de formato default/Aguaban/FinArq, argumentos de render sin persistencia y archivo exclusivo privado en spool. Otro verifica que los ocho modelos PDF se inicialicen antes de procesar el trabajo. No ejecutan salida HTTP binaria ni maquetación PDF auténtica.

Sin SMTP, PAC, emisión, cancelación fiscal, documentos reales ni red. Limpian sólo sus directorios temporales. Ejecutar con las herramientas PHPUnit del lock desde checkout aislado; el coordinador ejecuta la puerta registrada completa.
