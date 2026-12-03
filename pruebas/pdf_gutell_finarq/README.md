# PDF Guttell y FinArq: pruebas sintéticas

```
PDF_VENDOR=/ruta/vendor-validado python3 pruebas/pdf_gutell_finarq/verificar.py /tmp/qa-pdf-gutell-finarq
```

El ejecutor genera fixtures de factura Guttell (corta,60conceptos,pendiente) y complemento FinArq desde XML ficticio Pagos2.0 (multimoneda y72documentos). Verifica campos dinámicos, grillas mediante encabezados, precisión monetaria, integridad de últimas filas, límites de texto y tamañoCarta. También exporta PNG para inspección visual obligatoria de cuadrículas, logotipo, certificación, continuación y solapes.

El ejemplo multimoneda conserva totalCFDI0/monedaXXX separado de pagos:730MXN+100USD a tipo17=2430MXN. Las tasas, cantidades, equivalencias y tipos de cambio no llevan símbolo monetario. No se modifica XML ni se calcula un CFDI nuevo.

La regresión previa de nueve documentos permanece en `pruebas/pdf_finarq/verificar.py`. El cambio autorizado de símbolos monetarios admite texto distinto en importes; los nombres, campos no monetarios y posiciones del formatoFinArqFC/NC se comparan con la referencia anterior durante QA. No se sustituyen plantillas privadas ni se activan configuraciones desde estas pruebas.

No hay acceso a BD, SMTP, PAC, certificados o configuración privada. Todos los RFC,folios,sellos y UUID son ficticios. Los archivos resultantes no son comprobantes fiscales válidos.
