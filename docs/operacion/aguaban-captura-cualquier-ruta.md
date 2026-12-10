# Captura móvil en cualquier ruta

Regla confirmada por el propietario el 10 de diciembre de 2026: un operador con sesión válida, usuario y grupo activos puede registrar lecturas en tomas de cualquier ruta activa. La asignación de la ruta al operador no limita la captura. Se conservan los controles de actividad, transacción e idempotencia. Reutilizar un UUID perteneciente a otro usuario sigue sujeto al permiso administrativo vigente.

Para una toma nueva de contingencia, el cliente puede enviar `aguaban_ruta_id` como entero positivo. La ruta debe existir y estar activa; no necesita estar asignada al operador. Si se omite el campo, solo se infiere cuando existe exactamente una ruta activa asignada al usuario. Cero o varias rutas requieren selección explícita (HTTP 400). Una ruta explícita inexistente o inactiva devuelve HTTP 404. No se elige la primera ruta libre o activa del catálogo.

Las expectativas de autorización anteriores se actualizan por este cambio de negocio, no para ocultar un fallo: las rutas ajenas y sin asignación se permiten, mientras la cuenta y el grupo activos, los estados de toma/ruta y los controles de duplicados siguen verificados. Los casos de contingencia y sus identidades se registran junto a la batería.

La publicación de este código en Facturación no crea tablas ni habilita el proyecto móvil Aguabán en una instalación que no lo tenga configurado. La validación unitaria utiliza dobles y datos ficticios; no certifica capturas reales, evidencias almacenadas, OCR ni la integración móvil completa.
