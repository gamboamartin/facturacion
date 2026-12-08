# PHPMailer resuelto: SMTP, TLS y MIME

La suite conserva los doce casos históricos de `phpmailer_integracion` y repite sus mismas condiciones mediante el mismo módulo, sin copiar ni relajar las aserciones. Su registro separado fija PHPMailer 7.5.0, commit `1e4667f4341d9c084a5ab1f1cb8399f99f5a6741`, y los hashes SHA-256 de los tres archivos principales. Los hashes se contrastaron contra el ZIP oficial de ese commit y contra los archivos instalados por Composer antes de registrarlos.

`python3 pruebas/phpmailer_resuelto/ejecutar.py` exige que versión y referencia del lock, metadatos instalados y registro coincidan. Se pasan explícitamente la fuente real del vendor y el registro correspondiente al cliente; no hay fallback a un baseline. El cliente conserva el guard de tres fuentes exactas y además comprueba la ruta real de la clase cargada mediante Reflection.

Utiliza únicamente SMTP ficticio exclusivo de loopback con TLS validado, adjuntos sintéticos y certificados efímeros. No carga configuración privada, no envía correos externos, ni consulta BD o PAC. Un futuro release requiere registro y verificación explícitos de sus fuentes; no se aceptan automáticamente hashes arbitrarios del vendor.
