# Marca de Guttell en login y PDF

La interfaz utiliza el diseño Guttell de forma explícita e independiente en factura, nota de crédito y complemento: `formato_pdf_factura = 'gutell'`, `formato_pdf_nota_credito = 'gutell'` y `formato_pdf_complemento_pago = 'gutell'`. El complemento adapta la referencia FINARQ autorizada con datos fiscales dinámicos y logo del emisor de Guttell; no incorpora la marca ni los datos de FINARQ.

El login usa `es_principal` cuando existe una sola empresa activa. Con varias empresas no selecciona una al azar. Para una marca explícita de la interfaz se utiliza la opción existente `generales::$logo_interfaz`, con una ruta local a una imagen válida de `archivos/doc_documento`. La selección fiscal de los PDF sigue dependiendo de la empresa emisora y del logo activo con `logo_pdf = 'activo'`; no debe utilizarse la marca del login como sustitución del logo de otra empresa.

La plantilla `plantillas/gutell/documento-logo-externo.pdf` conserva los textos, coordenadas, cajas y colores de la plantilla heredada de Guttell. Se ha cubierto únicamente el círculo de muestra del área de marca, dentro de x=9..46 mm, y=7..43 mm, para que una imagen PNG transparente procedente de org_logo no se superponga sobre ese círculo. Su uso requiere configurar explícitamente `generales::ruta_factura_pdf` en esa interfaz; ninguna otra instalación se activa automáticamente.

Validación: comparación de todas las palabras y sus coordenadas, render raster y comprobación de que los píxeles distintos permanecen dentro del área del logo, más generación en lectura de factura y nota mediante `_pdf::con_salida_temporal` y del complemento con su ruta Dompdf. No se modifican XML, importes, permisos, empresas ni documentos fiscales almacenados para probar la marca.

Las dos propiedades de configuración se respaldan antes de aplicar el cambio. La reversa consiste en restaurar la configuración previa y conservar la plantilla original. No requiere migraciones ni cambios de dependencias.

## Selección nueva de complemento y nota de crédito

La descarga individual del complemento, su almacenamiento y exportaciones comparten el mismo renderizador configurable. El logo del complemento se resuelve por el RFC del emisor del XML validado contra la cabecera; no se sustituye por el de otra empresa. Notas y facturas conservan el proveedor por empresa emisora. Importes, pagos, parcialidades, saldos y UUID se leen de sus fuentes fiscales; no se timbran ni cancelan documentos para generar la representación.

Los valores predeterminados permanecen iguales en instalaciones sin selección explícita. Por solicitud del usuario del 4 de diciembre de 2026, la nota de crédito admite ahora el opt-in Guttell: el caso anterior que rechazaba esa selección se sustituye por su aceptación explícita y una comprobación de que seleccionar factura Guttell no cambia automáticamente la nota. El registro unitario incorpora dos casos para selección y entrega/almacenamiento del complemento. Las pruebas PDF incluyen notas y complementos de varias páginas, multimoneda y logotipo sintético.

La activación queda limitada a Guttell; Facturación 3 y las demás interfaces no se despliegan con este cambio. Se conservan los archivos previos y la configuración para reversa.
