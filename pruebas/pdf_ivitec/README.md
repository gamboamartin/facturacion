# Formatos IVITEC: comprobantes sintéticos

Desde el checkout aislado con dependencias verificadas:

```sh
PDF_VENDOR=/ruta/vendor-validado python3 pruebas/pdf_ivitec/verificar.py /tmp/qa-pdf-ivitec
```

La suite genera nueve documentos reales con el renderizador IVITEC: factura y nota de crédito de una partida, sesenta partidas y pendiente; complemento de pago multimoneda, setenta y dos documentos relacionados y pendiente. Los datos son ficticios. No se conecta a configuración privada, base de datos, SMTP, PAC ni certificados.

Los veintisiete casos registrados incluyen esos nueve documentos, selección independiente de formatos por módulo, presencia del dispatch dedicado, rechazo de un tipo no admitido y quince contratos de entrega. Estos últimos ejecutan `_pdf` y `_doctos` reales, con datos, maquetación y cargador simulados: por cada módulo verifican descarga exacta, copia persistida, limpieza ante error de carga, limpieza ante error de registro y preservación cuando la ruta registrada es el propio intermedio. No queda un archivo temporal huérfano ni se elimina la única copia válida. La comprobación estática de dispatch no acredita por sí sola entrega HTTP ni persistencia SQL; las suites vigentes de entrega y controlador se ejecutan además en la puerta completa.

Se comprueban tamaño Carta, límites de texto, última partida y documento, UUID/certificación sólo para timbrados, datos de emisor y receptor, identificación de concepto, número de operación, precisión monetaria y montos del complemento. El total de pagos en MXN se distingue del total fiscal cero del CFDI P/XXX. Los casos pendientes no presentan una certificación ficticia.

El ejecutor conserva PDF, texto extraído, PNG de primera/última página e informe JSON. Es obligatoria la inspección visual de los PNG para detectar solapes, jerarquía, tablas y continuación. Los límites geométricos detectan texto fuera del papel; no sustituyen esa revisión. No se valida firma, XSD ni envío fiscal.

Si no se indica salida, se usa `.git/qa/pdf-ivitec` o `QA_PDF_IVITEC_OUTPUT`. Las dependencias se resuelven desde `PDF_VENDOR`, `FUENTE_VENDOR` o el `vendor` del checkout. Una falla detiene la suite sin omitir casos ni alterar expectativas.

La extracción de texto normaliza ligaduras con Unicode NFKC y usa el orden de palabras `bbox` para códigos partidos entre líneas, conservando sus guiones. No se eliminan caracteres de los datos esperados.
