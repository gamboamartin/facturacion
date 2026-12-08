# Formatos IVITEC de factura, nota de crédito y complemento

Selección independiente en la configuración privada `config/generales.php`:

```php
public string $formato_pdf_factura = 'ivitec';
public string $formato_pdf_nota_credito = 'ivitec';
public string $formato_pdf_complemento_pago = 'ivitec';
```

El diseño sigue las referencias IVITEC entregadas el 8 de diciembre de 2026. La nota de crédito usa la identidad de la factura con título propio y comprobante de egreso. El complemento distingue los importes recibidos, saldos y parcialidades del total cero del CFDI de tipo P. Los datos fiscales proceden del comprobante y, para pagos certificados, de su XML. No se alteran XML, cálculos, permisos ni formatos de otras interfaces.

El renderizador es puro: recibe los datos normalizados y no consulta ni escribe en base de datos ni comunica con el PAC. Descargas, ZIP y adjuntos utilizan la misma selección de formato. El contenido crece en páginas adicionales; no limita el número de conceptos o documentos relacionados a las filas dibujadas en el ejemplo.

Para revertir, restaurar las tres propiedades privadas anteriores y los archivos del respaldo de la entrega. No restaurar bases de datos ni documentos fiscales: esta actualización no requiere migraciones ni cambia datos.
