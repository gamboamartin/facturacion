# Configurar puntos y medidores de Aguabán

La ficha del punto reúne el cliente receptor y los equipos que participan en la medición. Se abre desde **Puntos de medición**. Desde **Operación de medición** también puedes abrir **Configurar cliente y equipos** en el punto que estés consultando. Cada acceso depende de las acciones que tenga el grupo en Facturación.

## Preparar el punto

1. Abre **Puntos de medición → Alta**. Captura el código, nombre, tipo y ubicación. Cuando corresponda, selecciona la ruta y el estado del servicio.
2. Busca el cliente por nombre o por los identificadores disponibles para tu grupo y confirma que sea el receptor correcto. El punto puede guardarse sin cliente para capturar mediciones. Para preparar su prefactura necesitará un receptor asignado.
3. Guarda el punto. La ficha de edición muestra la asignación y permite continuar con los equipos. El estado de configuración orienta la captura. La revisión de la prefactura sigue el procedimiento RF‑04 vigente.

## Configurar los equipos

En la ficha, elige el rol que corresponda. En un mismo punto puede haber un medidor activo por rol.

| Rol | Función |
| --- | --- |
| **Aguabán** | Su acumulado determina el consumo del punto. Vincúlalo para calcular consumo en los puntos cuyo volumen proviene de medidores. |
| **Cliente** | Su acumulado sirve para contrastar la medición. Es opcional. |

El acceso para agregar un equipo desde la ficha preselecciona el punto y su rol. Confirma el número de serie y el formato del visor. Los dígitos totales incluyen los decimales. Por ejemplo, seis dígitos y dos decimales se representan como `0012.34`; cuatro dígitos sin decimales se representan como `0123`. Captura el acumulado inicial según el visor, guarda el medidor y regresa a la ficha del punto. Si el equipo ya está registrado, abre el listado de medidores desde la ficha, búscalo por serie y edita su punto y rol.

Para un cambio físico de equipo con historial, abre el punto en **Operación de medición → Consumo → Registrar sustitución de medidor**, con el permiso correspondiente. Conserva la continuidad entre los dos equipos y la lectura de cada uno. Una cisterna también permite capturar altura sin un medidor vinculado. El estado de la captura y los requisitos de consumo se determinan mediante las reglas del punto.

## Revisar la configuración

- Confirma que el cliente seleccionado corresponde al receptor que se utilizará para la prefactura.
- Comprueba el número de serie del medidor de Aguabán y el del cliente cuando exista.
- Revisa el formato del visor y la vista previa antes de usar el OCR. La lectura sugerida requiere confirmación del operador.
- Verifica que el grupo del operador tenga acceso al punto por su ruta en Operación de medición y que el grupo de configuración cuente con las acciones administrativas que utiliza.

Esta mejora usa las acciones existentes. Su despliegue se puede revertir regresando a la revisión anterior y conservando las asignaciones que ya se hayan guardado.
