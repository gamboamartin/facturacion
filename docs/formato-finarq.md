# Formatos FINARQ por instalación

La representación de factura, nota de crédito y complemento de pago usa la marca de la plantilla aportada por el cliente, en tamaño carta. El cuerpo se compone con los datos del comprobante y continúa en otras páginas cuando conceptos, pagos o sellos lo requieren. No se conservan textos fiscales de ejemplo ocultos en el fondo. La tabla de conceptos utiliza cuadrícula rectangular con cabecera blanca y bordes finos azules, conforme a la referencia del cliente.

La configuración privada de FINARQ activa explícitamente:

```php
public ?string $formato_pdf_factura_nota = 'finarq';
public ?string $formato_pdf_complemento_pago = 'finarq';
```

No se requiere cambiar `ruta_factura_pdf`, `plantilla_tipo` ni `proyecto_custom_pdf`. Sin la nueva selección de factura/nota se mantiene su renderizador anterior. El complemento acepta `estandar`, `aguaban` y `finarq`; una selección desconocida se rechaza. La selección explícita de factura/nota FINARQ tiene prioridad sobre el selector histórico de proyecto.

La marca se conserva en `plantillas/finarq/documento.pdf` y `img/finarq/logo.png`; la plantilla anterior `plantillas/factura_finarq.pdf` permanece disponible para reversa. Los datos de emisor y receptor se obtienen del sistema, sin sustituirlos por los textos de la plantilla de referencia.

Las descargas, archivos para ZIP y adjuntos comparten el renderizador seleccionado. Un borrador se identifica como pendiente y no recibe UUID ni sellos inventados. La generación del PDF no timbra ni modifica importes fiscales. Los archivos guardados anteriormente no se reescriben automáticamente.

Antes de publicar se respaldan código, vendor, configuración, plantillas y base de datos, y se ensaya la restauración aislada. La reversa operativa recupera código/vendor/configuración conservando el directorio de documentos y sin restaurar automáticamente SQL; de esta forma no sobrescribe las operaciones posteriores al despliegue. Las configuraciones particulares y permisos se verifican antes y después.

Validación dirigida: puerta unitaria registrada, pruebas del adaptador/entrega y nueve escenarios PDF sintéticos con revisión visual de páginas normales y extensas. No requiere emitir, cancelar o enviar comprobantes reales.
