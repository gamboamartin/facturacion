# Reportes de lecturas de Aguabán

Abre **Operación de medición → Reportes**. Elige el formato, el periodo y, si lo necesitas, escribe el código o nombre del punto, cliente, ruta o número de serie. El catálogo se limita a los puntos que el perfil puede consultar. La pantalla muestra páginas de 25 puntos. **Descargar Excel** aplica el mismo periodo y búsqueda a todos los puntos autorizados del resultado, hasta 250. Si supera el límite, acota la búsqueda.

## Qué contiene cada formato

| Formato | Qué muestra | Ejemplo de periodo |
| --- | --- | --- |
| Diario | Acumulados de mañana y tarde de Aguabán y del medidor de contraste, consumo diurno del medidor de control, y alturas de cisternas. Los pozos aparecen con sus acumulados cuando tienen medidor de control. | Para el formato original del 1 de diciembre, selecciona ese día. |
| Semanal | Un acumulado de cierre por fecha, consumo entre cierres y resumen por día en m³ y L/s equivalentes a 24 horas. | Para la semana original, usa 30 de noviembre a 6 de diciembre. |
| Mensual | Serie de control vigente, acumulado anterior y actual y consumo conciliado. El corte anterior es el de la víspera del primer día de consumo. | Para los cortes 31 de octubre y 30 de noviembre, consulta desde el 1 hasta el 30 de noviembre. |

Las celdas vacías representan datos ausentes o campos que no aplican. El cero representa una lectura o consumo registrado de cero. Los días futuros se conservan como columnas vacías cuando corresponda. En una cisterna, las alturas se reportan en metros. Una capacidad o un volumen de cisterna requiere datos de capacidad y calibración. El lote y la tarifa de los formatos originales quedan vacíos sin una fuente inequívoca para el punto y el periodo. El precio configurado en facturación se aplica en su flujo correspondiente.

El volumen que ya se pudo calcular puede aparecer en el resumen con cobertura parcial. Los puntos con pendientes se identifican junto al total. Los resúmenes de la web corresponden a la página, y los de Excel al resultado de la descarga. El caudal semanal de resumen equivale a los litros del día distribuidos en 24 horas. La consulta individual conserva el cálculo de caudal a partir de la duración de su intervalo.

## Cómo atender las alertas

| Color | Qué indica | Qué puedes hacer |
| --- | --- | --- |
| Blanco | Dato sin alerta, campo no aplicable o fecha futura. | Consulta el punto si necesitas el historial. |
| Amarillo | Falta una captura requerida, una lectura sigue pendiente de validar o el contraste requiere aclaración. | Abre Capturar, Revisar o Aclarar desde el motivo de la alerta, según el permiso de tu grupo. |
| Rojo | Existe una inconsistencia, por ejemplo un acumulado descendente, cortes duplicados, orden de horas inválido o un cambio de equipo pendiente de conciliar. | Revisa las lecturas y, cuando corresponda, abre el procedimiento de sustitución. |

La alerta muestra la causa y dirige a los controles nativos de Medición. Abrir el enlace no cambia datos. Para un día histórico el enlace de captura preselecciona la fecha programada y deja pendiente capturar la hora real. Cualquier corrección o aclaración se confirma mediante el formulario y sus permisos vigentes.

El archivo XLSX conserva los valores numéricos y las series como texto, incluidos sus ceros iniciales. La pestaña **Lecturas** permite filtrar y ordenar. **Alertas** reúne los motivos y acciones con la fecha, y **Resumen** presenta la cobertura y los totales. No se ejecutan operaciones sobre Aguabán desde el archivo.

## Referencias

Se cotejaron *lectura por dia.pdf*, *lectura por semana.pdf*, *REPORTE MENSUAL DE LECTURAS.pdf* y el [plan de Medición de Aguabán](https://docs.google.com/document/d/1QCnY0aywPB_Ew2q0vvXGTPVC7sFiCV2qPfEbN2oymG8/edit). Las capturas y las pruebas de la implementación usan datos ficticios. Al volver a la revisión anterior se conserva el esquema y el historial de Medición.
