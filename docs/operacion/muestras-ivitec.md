# Muestras a medida de Facturación IVITEC

## Alcance y ejecución

El ejecutor local opera solo en la ruta autorizada de documentación de la demo. La instalación de producción distribuye el código con acceso web bloqueado. El perfil de documentación conserva sus permisos de grupo y la sesión nativa revocable. La operación de pedido prepara una captura sin guardar. La revisión PDF representa la captura observada, con la leyenda «Demostración sin valor fiscal». Para una prefactura guardada se utiliza el procedimiento nativo del sistema con su autorización propia.

Comprueba disponibilidad y revisión en el equipo autorizado con `ivitec-demo listar`. Verifica que la instalación y el servidor indiquen la misma revisión de Git. El escenario `pedido-excel` revisión 2 requiere `alta`, `plantilla_pedido` e `importar_pedido` de `fc_prefactura`. Los casos de consulta requieren `consulta` y la edición requiere también `modifica` y `modifica_bd`. Consulta la [guía de instalación](ivitec-demo.md) y las [reglas de la plantilla](pedidos-excel.md).

Crea un archivo privado `solicitud.json` con un identificador nuevo. El adaptador asigna la instalación y el identificador. Para una prueba local el operador puede indicarlos.

```json
{
  "id": "muestra-001",
  "instalacion": "demo-ivitec",
  "escenario": "pedido-excel",
  "vista": "movil",
  "plantilla": "revision_prefactura",
  "salidas": [
    "pdf",
    "json"
  ],
  "parametros": {
    "partidas": [
      {
        "codigo": "DEMO-MATERIAL",
        "cantidad": "2",
        "precio": "149.50"
      },
      {
        "codigo": "DEMO-MANO-OBRA",
        "cantidad": "1",
        "precio": "85.25"
      },
      {
        "codigo": "DEMO-ENVIO",
        "cantidad": "1",
        "precio": "40.00"
      }
    ]
  }
}
```

```sh
ivitec-demo ejecutar --solicitud solicitud.json
ivitec-demo estado --id muestra-001
ivitec-demo cancelar --id muestra-001
ivitec-demo ejecutar --id muestra-003 --escenario pedido-excel --vista movil --plantilla revision_prefactura --salidas pdf,json --parametros '{"partidas":[{"codigo":"DEMO-ENVIO","cantidad":"1","precio":"40.00"}]}'
ivitec-demo ejecutar --id muestra-004 --escenario pedido-excel --caso pedido-demo
```

Elige un caso registrado o `parametros.partidas`. Si omites ambos, se usa el caso predeterminado. Se admiten de 1 a 100 filas y un XLSX de hasta 2 MiB. Usa códigos activos de la demo, cantidades positivas y precios desde cero como cadenas decimales con hasta nueve enteros y cuatro decimales. La descripción es opcional. El lector oficial rechaza el pedido completo ante errores. El navegador compara códigos, descripciones, cantidades, precios, descuentos y subtotal. El ejemplo produce $299.00 + $85.25 + $40.00 = $424.25 MXN. Los importes sin observar son null. La captura muestra un estimado previo a impuestos y descuentos.

Los formatos de entrega admitidos son PDF y MP4. Solicita ambos únicamente con confirmación explícita. PNG y JSON quedan para uso interno. El manifiesto `resultado.json` contiene valores, pasos, estado, versión y revisión, con referencia, tipo, tamaño, SHA-256 y vencimiento de cada archivo. La copia interna `datos.json` se sella antes de construir el manifiesto. La plantilla original se conserva como evidencia. Los archivos locales se retiran al vencer. Configura `retencionHoras` en el perfil de la instalación entre 1 y 168 horas, con 24 por defecto. La ejecución tiene un límite de 20 minutos.

## Contrato con Herramientas

El módulo `tools/demo/muestras/index.js` expone `crearAdaptador`. El anfitrión proporciona la configuración autorizada, la resolución de referencias confirmadas, el control de permisos y un canal de simulación. Los contextos de cuenta, turno e instalación provienen del anfitrión. La referencia de origen vincula destinatario, versión del conocimiento, autorización temporal y datos confirmados. El catálogo informa los límites y permisos. No acepta rutas, scripts ni direcciones del consumidor.

- `solicitar_muestra(ctx, {solicitud})` reserva un trabajo. La repetición idéntica recupera el estado y los cambios de datos con la misma referencia se rechazan.
- `procesar()` ejecuta un trabajo pendiente en el trabajador local, fuera de la petición. El ejemplo de QA invoca esta etapa expresamente.
- `consultar_muestra(ctx, {trabajo})` devuelve el estado, referencias opacas o el motivo de fallo. Los estados son pendiente, en curso, completado, no disponible, denegado, fallido, cancelado y vencido.
- `resolver_resultado(ctx, {resultado})` lee la copia verificada para uso interno. El intercambio por socket se limita a referencias. El adaptador que lo consuma debe respetar 4096 bytes por línea, tres segundos por proceso y 2048 bytes de salida. Acota las consultas y reintentos.
- `entregar(ctx, {trabajo, formatos})` comprueba titular, turno, permiso, revisión, vencimiento e integridad por archivo. El canal simulado registra un acuse por formato. Ante confirmación incierta o parcial se detiene y avisa al titular.
- `cancelar(ctx, {trabajo})` invalida el trabajo y pide detener la ejecución activa.

Ejecuta `node tools/demo/muestras/ejemplo.js` en el equipo autorizado para probar la cola, el navegador y la confirmación simulada de PDF. El equipo de Herramientas debe conectar el catálogo y el trabajador a su entorno. La IA local decide con datos confirmados y el bot comprueba el destinatario. El ejemplo usa un canal en memoria.

## Reversión y pruebas

Para suspender la entrega, revoca la autorización de muestras, cancela los pendientes y retira la acción del catálogo del consumidor. Conserva los recorridos registrados. Para revertir el código recupera la revisión previa en el ejecutor, la versión del perfil local y la versión del servidor de documentación. Comprueba `listar` y los recorridos anteriores. Si se retira el escenario completo, quita `pedido-excel` de la lista autorizada de la demo. El mantenimiento de archivos se ejecuta con `ivitec-demo depurar`.

Ejecuta `python3 pruebas/demo_documentacion/ejecutar.py` en el laboratorio con Chromium, Playwright, ffmpeg, PHP y las dependencias del lock. La suite comprueba el aislamiento, los límites, los formatos, la integridad, la revocación y los acuses. Los recorridos de abonos y ticket único siguen pendientes de operaciones simuladas autorizadas.
