# Selección fiscal y permisos de descarga masiva

```sh
QA_CSD_ENGINE_ROOT=/ruta/motor-validado QA_CSD_DEPS=/ruta/vendor-validado python3 pruebas/descarga_masiva_integracion/ejecutar.py
```

Reutiliza el motor efímero y el catálogo ficticio de `complemento_orm_real` con namespaces sin red, fuentes de solo lectura y archivos en tmpfs. No carga configuración privada ni envía mensajes o solicitudes PAC. `QA_DESCARGAS_OUTPUT` selecciona la carpeta de evidencia privada.

Prueba los modelos ORM reales de factura, nota de crédito y complemento, proyección de IDs, los filtros visibles y búsqueda global, validación de selección manual y XML con UUID concordante. Comprueba que las lecturas de selección/archivos no modifican los comprobantes ni sus referencias documentales. La generación PDF se prueba separadamente con fixtures de render y callbacks temporales, sin registrar documentos.

Ejecuta también el instalador de permisos con catálogos ficticios: plan sin cambios, diario antes del commit, reversión, idempotencia, perfiles explícitos y formatos/permisos revocados. Los casos esperados están en `registro.json`. Exige `PASS_DESCARGA_MASIVA_INTEGRACION`, fuentes intactas y cierre identificado del motor.
