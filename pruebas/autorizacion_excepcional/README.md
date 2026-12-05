# Autorización excepcional: persistencia real aislada

`QA_AUTORIZACION_SECRET_FILE=/ruta/privada.json python3 pruebas/autorizacion_excepcional/ejecutar.py`

La credencial JSON 0600 contiene `dsn`, `user`, `password` de una instancia local de MariaDB con red deshabilitada. El esquema debe estar vacío, llamarse `qa_autorizacion_excepcional_*` y pertenecer a un usuario limitado a ese esquema. La suite crea y retira únicamente sus tablas sintéticas. No carga configuración privada de aplicación ni autoload del repositorio, y no incluye adaptadores PAC o SMTP.

Se ejecuta el modelo de aplicación con PDO real. Se prueban auditoría y cambio de estado atómicos, fallos mediante triggers reales, permisos activos, bloqueo fiscal y CSD entre conexiones, token desactualizado y conservación de identidad fiscal. Los errores deliberados no se imprimen, para evitar exponer SQL o credenciales. No certifica una respuesta del PAC ni permite afirmar ausencia de emisión.
