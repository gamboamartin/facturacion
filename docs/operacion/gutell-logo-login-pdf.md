# Marca de Guttell en login y PDF

La interfaz conserva sus formatos: factura con selector `formato_pdf_factura = 'gutell'`, complemento estándar y nota de crédito con su plantilla heredada.

El login usa `es_principal` cuando existe una sola empresa activa. Con varias empresas no selecciona una al azar. Para una marca explícita de la interfaz se utiliza la opción existente `generales::$logo_interfaz`, con una ruta local a una imagen válida de `archivos/doc_documento`. La selección fiscal de los PDF sigue dependiendo de la empresa emisora y del logo activo con `logo_pdf = 'activo'`; no debe utilizarse la marca del login como sustitución del logo de otra empresa.

La plantilla `plantillas/gutell/documento-logo-externo.pdf` conserva los textos, coordenadas, cajas y colores de la plantilla heredada de Guttell. Se ha cubierto únicamente el círculo de muestra del área de marca, dentro de x=9..46 mm, y=7..43 mm, para que una imagen PNG transparente procedente de org_logo no se superponga sobre ese círculo. Su uso requiere configurar explícitamente `generales::ruta_factura_pdf` en esa interfaz; ninguna otra instalación se activa automáticamente.

Validación: comparación de todas las palabras y sus coordenadas, render raster y comprobación de que los píxeles distintos permanecen dentro del área del logo, más generación en lectura de factura y nota mediante `_pdf::con_salida_temporal` y del complemento con su ruta Dompdf. No se modifican XML, importes, permisos, empresas ni documentos fiscales almacenados para probar la marca.

Las dos propiedades de configuración se respaldan antes de aplicar el cambio. La reversa consiste en restaurar la configuración previa y conservar la plantilla original. No requiere migraciones ni cambios de dependencias.
