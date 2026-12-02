# Representación FINARQ

Prueba aislada, sin conexiones a base de datos, PAC ni red. Genera nueve documentos ficticios para los tres tipos soportados; comprueba Letter, campos autoritativos, ausencia de textos ocultos del original, límites de todos los textos extraíbles, continuidad de 65 conceptos/72 documentos pagados, sellos extensos y estado pendiente. Requiere PHP compatible, dependencias Composer existentes y Poppler (`pdfinfo`, `pdftotext`, `pdftoppm`).

```bash
PDF_VENDOR=/ruta/vendor python3 pruebas/pdf_finarq/verificar.py /tmp/finarq-pdf-20261202
pdftoppm -scale-to 1300 -png /tmp/finarq-pdf-20261202/factura.pdf /tmp/finarq-pdf-20261202/revision
```

La prueba de cajas no sustituye la inspección visual de las imágenes generadas. Las cantidades/importes se muestran como datos recibidos; no se recalculan totales fiscales. `render()` no consulta configuración, documentos, base de datos ni URLs. El QR se genera localmente solo con una URL HTTPS del verificador SAT; no abre rutas suministradas por el DTO.

## Procedencia de la marca

La imagen `img/finarq/logo.png` se extrajo sin remuestreo mediante `pdfimages -png` del PDF de referencia proporcionado por el usuario (`Plantilla_Factura_FINARQ.pdf`). Resolución nativa 497 x 442 píxeles; la marca del PDF original ya era una imagen, no un trazado vectorial. `plantillas/finarq/documento.pdf` es una hoja Letter nueva que únicamente incrusta esa imagen a 163 x 9.5 mm con dimensiones 41.5 x 36.9 mm. No conserva textos fiscales ni placeholders ocultos de la referencia; la plantilla legacy permanece intacta.
a5bc536764b66d4d3429a42a099843847e09e04d5b80cd340c5cbd48ff745149  /home/em3/Descargas/Plantilla_Factura_FINARQ.pdf
5090cf5d37353150f66b11cc761c777e103fd9731611a67f3a47b5f9ed824a2c  /var/www/html/facturacion/img/finarq/logo.png

Las tablas reproducen la cuadrícula rectangular de la referencia: fondo blanco, contornos y divisiones azules, cabeceras navy; conceptos con fila mínima14mm, incluyendo catálogo vacío. El desglose conserva impuestos individuales, códigos001 ISR/002 IVA y sus montos recibidos, independiente del total agregado.
