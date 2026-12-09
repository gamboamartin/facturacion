# Contratos de `gamboa.martin/xml_cfdi_4` v5.3.0

Referencia `72722b06a1674543f27eee979eae9773cc3f7697`. La migración modifica distribución hacia Satis; conserva generación XML, firmas públicas, reglas, errores y formatos originales.

```sh
FUENTE_VENDOR=/ruta/absoluta/vendor python3 pruebas/xml_cfdi_4_satis/ejecutar.py
```

Se ejecutan 29 contratos y dos procesos del constructor (**31 casos**). Los documentos completos I, E y P se generan con las APIs reales de `cfdis`, datos ficticios y fecha fija. `expectativas.php` contiene árboles esperados independientes, escritos por lectura antes de ejecutar: comparan namespace, todos los nodos, atributos y orden completo de hijos; solo omiten atributos de declaración xmlns, cuya semántica se verifica en el namespace de cada elemento. Incluyen IVA de concepto y comprobante, relación de nota de crédito, Pagos 2.0, Totales, Pago, DoctoRelacionado e impuestos DR/P. Se verifica además determinismo mediante C14N de dos ejecuciones iguales, sin tratar esa canonicalización como cadena original del SAT.

El runner acredita hashes de los 14 PHP del paquete y tres dependencias reales antes/después. El cargador Composer PSR-4 permite solo nueve clases generadoras y sus tres dependencias, nunca timbra ni configuración privada. PHP inicia sin INI con mbstring/DOM, sin extensiones BD, SOAP o cURL; red, procesos y sesión persistente deshabilitados. XML se vuelve a cargar con LIBXML_NONET y sin DTD/entidades. Las URLs de namespace/schemaLocation son texto de atributos, no se consultan. No se usan certificados de los tests originales ni de producción.

Se caracterizan importes, fechas, serialización de caracteres especiales, validaciones de campos/números y errores actuales. Constructor con error previo termina desde `validacion`: se exige dump original, marcadores y ausencia de finalización; exit cero no acredita éxito por sí solo. Evidencia privada en directorio 0700/archivos 0600.

**Límites:** XML sintético previo a firma, sin Sello/Certificado/TimbreFiscalDigital. No se valida XSD, catálogos SAT, cadena original/XSLT, certificados, sellos, timbrado, cancelación, nómina, endpoints ni aceptación fiscal. No se envía ni emite documento alguno. Los árboles esperados sirven como línea base de código idéntico durante el cambio de distribución; no autorizan modificar resultados para encubrir fallos. ZIP Satis, versiones históricas y batería completa requieren evidencias separadas. Despliegue autorizado solo IVITEC.
