# Administración de seguridad: integración SQL aislada

Ejecutar desde un checkout de QA con `QA_CSD_ENGINE_ROOT` y `QA_CSD_DEPS` del laboratorio:

```sh
python3 pruebas/seguridad_integracion/probar.py
```

Resultado requerido: `PASS_SEGURIDAD_INTEGRACION`, código cero y los 13 casos exactos de `registro.json`. El ejecutor inicia MariaDB efímero dentro de un namespace sin red, verifica el motor mediante hashes fijados y comprueba su identidad antes del apagado. Reutiliza el esquema y constructor de datos ficticios de `complemento_orm_real`; no carga configuración privada ni certificados y no llama PAC.

Los escenarios ejecutan los servicios reales de permisos, ACL y diario privado con PDO real. Comprueban altas de concesiones, retiro sin eliminar, reactivación del mismo identificador, concurrencia optimista, conservación de datos ajenos, bloqueo propio, pérdida de permisos y reversa SQL ante fallo de auditoría. También crean un usuario mediante el modelo real y verifican que una contraseña vacía al modificar conserve el hash existente. Este último escenario siempre revierte su transacción.

No certifica el controlador HTTP completo, la sesión de login, el navegador ni una actualización de producción. Los informes y hashes de cada ejecución quedan en `pruebas/resultados/seguridad-sql/` y son evidencia exclusiva de las fuentes comprobadas durante esa ejecución.
