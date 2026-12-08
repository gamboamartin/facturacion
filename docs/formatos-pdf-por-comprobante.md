# Formatos PDF por comprobante

La configuración privada de cada interfaz permite elegir el formato de cada tipo de comprobante sin cambiar los de otras interfaces.

| Propiedad de `config\generales` | Tipo | Valores |
| --- | --- | --- |
| `formato_pdf_factura` | Factura | `ivitec`, `gutell`, `ivitec`, `gutell`, `finarq`, `aguaban`, `estandar` |
| `formato_pdf_nota_credito` | Nota de crédito | `ivitec`, `gutell`, `finarq`, `aguaban`, `estandar` |
| `formato_pdf_complemento_pago` | Complemento de pago | `ivitec`, `gutell`, `finarq`, `aguaban`, `estandar` |

Para activar la referencia Guttell solamente en facturas, configura `formato_pdf_factura = 'gutell'`. No agregues esa selección en notas de crédito ni complementos. Para la referencia de complemento FinArq, conserva `formato_pdf_complemento_pago = 'finarq'`; su factura y nota mantienen su formato independiente.

Si factura/nota no tienen selección explícita, se conserva la opción heredada `formato_pdf_factura_nota = 'finarq'`; después se aplica el proyecto Aguaban y finalmente el formato estándar. Los valores heredados desconocidos no activan un formato nuevo. El complemento conserva su selector y fallback anterior. Una selección explícita nueva inválida produce un error de configuración.

Las selecciones se reutilizan al generar, guardar y descargar PDF, incluyendo las exportaciones ZIP. No se modifica la configuración privada desde los renderizadores. La reversa consiste en restaurar únicamente las propiedades de formato anteriores de esa interfaz y la versión desplegada, sin modificar comprobantes fiscales.

Los nombres, RFC, domicilios, conceptos, certificados, sellos y UUID proceden de los datos del comprobante. En complementos certificados, el XML es la fuente de los pagos, documentos relacionados, parcialidades, impuestos y totales. Los pendientes se representan como borradores y no simulan un timbrado. El importe recibido se distingue del total cero del comprobante de pago; el total de pagos se presenta en MXN.

`orm/_importe_pdf.php` agrega el símbolo monetario sólo en la presentación: conserva como mínimo dos decimales y la precisión adicional de los precios, sin modificar XML ni cálculos. Las cantidades, tasas, tipos de cambio, equivalencias y números de parcialidad no reciben símbolo. Las monedas se identifican en los campos del comprobante/pago/documento; los importes de cada documento relacionado usan su propia moneda.

El fondo nuevo es `orm/plantillas/comercial-neutro.pdf`, sin datos fiscales ni identidad de una empresa. El logotipo FinArq se toma del recurso existente `img/finarq/logo.png`. Los recursos privados anteriores de factura/nota FinArq permanecen independientes.
