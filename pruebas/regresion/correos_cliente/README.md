# Destinatarios fiscales de clientes

Pruebas unitarias aisladas, con direcciones `example.invalid`, sin autoload privado ni servicios:

- Controlador: lectura/escritura con permisos independientes, todas las entidades ACL activas, POST y CSRF, contexto de cliente y feedback por cliente.
- Gestor: normalización, validación, duplicados e inactivos, aislamiento entre clientes, cambios exclusivamente de estado y transacciones.
- Generación de destinatarios: exige vínculo documental y correo maestro activos antes de crear nuevas notificaciones.

Los dobles PDO verifican contratos, no SQL real. La persistencia y herencia reales se comprueban por separado en `pruebas/correos_cliente_integracion`. Los tests no ejecutan envío SMTP, validación pública de contactos ni operaciones PAC.

El alta opcional añade casos de hasta diez destinatarios, campos vacíos, duplicados y permisos/CSRF antes de crear el cliente. Comprueba reversión de cliente, sucursal y primer destinatario cuando falla el segundo, tanto con transacción propia como con savepoint externo. Las variantes sin correos mantienen el flujo nativo y el transporte de campos/archivo CIF; la prueba de CIF no lee ni valida documentos reales. La variante Artistik usa datos adicionales ficticios sin fotos ni llamadas de calendario.
