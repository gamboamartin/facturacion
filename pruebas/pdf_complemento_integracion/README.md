# Lectura de complemento en SQL aislado

Ejecutar con `QA_CSD_ENGINE_ROOT` apuntando al motor fijado por `engine-pins.json` y `QA_CSD_DEPS` al checkout con vendor validado:

```
python3 pruebas/pdf_complemento_integracion/ejecutar.py
```

El laboratorio reutiliza el esquema sintético de 97 tablas. Comprueba los joins reales de conceptos y el total de pagos en MXN mediante aritmética SQL decimal: 730.01 MXN + 100.12 USD × 17.123456 = 2444.41 MXN. También exige redondeo decimal de medio centavo:0.01USD×0.5=0.01MXN al redondear a2decimales. El total fiscal del comprobante P/XXX permanece cero. No convierte ni modifica XML.

Se ejecuta con namespace de red independiente, sin rutas a configuración privada, motor en tmpfs y fuentes montadas en lectura. El cierre verifica identidad del proceso y salida cero. No utiliza PAC, SMTP, certificados ni registros de producción.

El caso detectó una referencia inexistente a `fc_partida_cp.cat_sat_obj_imp_id`: el objeto de impuesto procede del producto en el esquema de complementos. Un PDO simulado no hubiera detectado ese defecto.

El caso de medio centavo detectó que las columnas fuente son DOUBLE: convertir únicamente el resultado aCHAR no garantiza aritmética decimal. Se exige convertir ambos operandos aDECIMAL antes de SUM/ROUND.
