# Preparación de catálogos fiscales

Los pares nativos Factura/Partida, Nota de crédito/Partida NC y Complemento/Partida CP deben preparar una sola vez y resolver los precios mediante el catálogo compartido. Los controladores personalizados o pares distintos mantienen el flujo previo. Los tests conservan la descripción, el precio, los impuestos y las propiedades de los selectores.

La prueba de precios en `precios_vigencia` usa la implementación real de `com_producto` con persistencia ficticia: compara cien resoluciones individuales con el catálogo completo, incluyendo precio cero, vigencia y configuración de impuestos por cliente. Verifica 300 lecturas delegadas de catálogos y 100 de vigencias frente a tres y una respectivamente; los accesos individuales al producto son adicionales. No mide latencia SQL o HTTP.

El alta reutiliza los CSD ya leídos. Nueve escenarios cubren los tres módulos con catálogo vacío, único y múltiple, conservando opciones, selección automática y etiqueta. Se comprueba una lectura explícita de CSD y ninguna de tipos de cambio descartados, sin alterar el mecanismo que genera los demás inputs.
