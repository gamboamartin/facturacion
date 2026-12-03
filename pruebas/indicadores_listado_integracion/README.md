# Indicadores de la lista: SQL real y memoria

```sh
QA_CSD_ENGINE_ROOT=/ruta/motor-validado QA_CSD_DEPS=/ruta/checkout-con-vendor python3 pruebas/indicadores_listado_integracion/ejecutar.py
```

`QA_INDICADORES_OUTPUT` selecciona la evidencia. Se utiliza el motor fijado por `engine-pins.json`, configuración ficticia y el esquema de `complemento_orm_real`. Fuentes y dependencias se montan como lectura; los datos existen únicamente en tmpfs dentro de namespaces sin red. No se leen comprobantes productivos ni se invoca PAC o SMTP.

La fixture crea 10 000 facturas y sellos ficticios. Cien fechas imposibles ordenadas al inicio obligan a verificar la paginación. Se compara el resultado del recorrido ORM conservado con la ruta agregada: importe, cantidad, clientes y última factura válida deben ser idénticos. También se comprueban el caso vacío y la conservación de la ruta ORM cuando existe un filtro de seguridad.

Se instrumentan las filas realmente leídas mediante `fetchObject`, `fetch`, `fetchAll` y `fetchColumn`, las sentencias y el pico de memoria PHP. Se ejecutan tres pares de muestras. Los tiempos se publican como observación; no son un umbral de aprobación ni representan latencia HTTP productiva. La aprobación exige equivalencia y reducción de filas y memoria, sin depender de fluctuaciones de tiempo.

La evidencia del 3 de diciembre de 2026 observó en caliente 20 002 filas y unos 11 MB de pico para el recorrido previo; la ruta agregada leyó 201 filas con unos 119 KB de pico. La fixture necesitó tres consultas agregadas por las cien fechas inválidas; normalmente bastan totales y primera página. Los valores concretos se vuelven a medir en cada ejecución.
