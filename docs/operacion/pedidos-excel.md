# Importar un pedido de Excel en IVITEC

## Preparación

En **Prefacturas → Nueva prefactura → Importar pedido de Excel**, selecciona **Descargar plantilla**. Usa la hoja única **Pedido** y conserva los cuatro encabezados exactos de la fila 1. Escribe un concepto por fila a partir de la 2.

| Código de producto | Descripción | Cantidad | Precio unitario |
| --- | --- | ---: | ---: |
| DEMO-MATERIAL | Material | 2 | 300 |
| DEMO-MANO-OBRA | Mano de obra | 1 | 200 |

Estos códigos son de la demostración. En producción usa códigos únicos de productos activos. Mantén la columna de códigos como texto para conservar ceros iniciales. Si dejas la descripción en blanco, se toma la del catálogo. La cantidad debe ser positiva y el precio puede ser cero. Usa hasta nueve cifras enteras y cuatro decimales, sin separadores de miles ni fórmulas.

## Revisión y guardado

1. Guarda el archivo como XLSX con hasta 100 conceptos y 2 MB. Cierra el archivo antes de cargarlo.
2. En **Archivo del pedido**, elige el libro y pulsa **Importar pedido**. Confirma el reemplazo de la captura actual si corresponde.
3. Comprueba **Pedido cargado**, los conceptos y el subtotal. En el ejemplo, 2 × 300 + 1 × 200 = 800 antes de impuestos.
4. Completa emisor, cliente y datos fiscales. Revisa el cálculo del sistema y guarda con el botón habitual. La importación solo prepara la captura. El guardado crea la prefactura y se aplican las validaciones habituales.
5. Si aparece un error, corrige la fila indicada y vuelve a cargar el archivo completo. Para códigos ambiguos o inactivos revisa el catálogo. Si faltan encabezados, descarga una plantilla nueva. Si falta la opción, solicita al administrador revisar el grupo y vuelve a iniciar sesión.

## Permisos e instalación

El módulo usa la sesión existente y las acciones de `fc_prefactura` en `adm_accion_grupo`. Se requieren `alta`, `plantilla_pedido` para descargar e `importar_pedido` para cargar. El POST multipart exige `csrf` y el archivo `pedido`. El guardado independiente requiere `alta_bd`. El perfil de demostración solo puede preparar la captura.

El lector usa PhpSpreadsheet del lock, valida el paquete antes de leerlo y limita el contenido descomprimido a 4 MiB. Rechaza enlaces externos, macros y fórmulas. Comprueba los límites de carga de PHP y del servidor web.

En IVITEC el grupo administrador es el 2. Confirma la identidad del grupo en cada instalación. Respalda la revisión, configuración y base. Instala las dependencias del lock y revisa primero el plan de permisos. Ejecuta la aplicación del plan con un diario nuevo en un directorio privado 0700 fuera del sitio.

```sh
php tools/migrations/prefactura_pedido.php --database=ivitec --groups=2
php tools/migrations/prefactura_pedido.php --database=ivitec --groups=2 --apply --journal=/srv/privado/pedido.json
```

Comprueba las dos acciones y la descarga autenticada. Repite la prueba del subtotal en el entorno de documentación con el recorrido [pedido-excel](ivitec-demo.md). Para revertir, detén el acceso al importador, usa el diario original y recupera la revisión previa con su lock. Verifica las acciones y recarga PHP.

```sh
php tools/migrations/prefactura_pedido.php --database=ivitec --rollback-journal=/srv/privado/pedido.json
```

La reversión se limita a las entradas creadas por la instalación. Conserva las prefacturas guardadas.
