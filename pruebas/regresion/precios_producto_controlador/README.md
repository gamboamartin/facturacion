# Seguridad de acciones de precios

Suite unitaria del trait real `controllers/_precios_producto.php`. Utiliza PDO/PDOStatement sin conexión y dobles locales de errores y modelo. Verifica permiso de consulta y permisos de escritura independientes, estado de usuario/grupo/acción, CSRF y método HTTP, alcance y cliente, producto del controlador y actor de sesión, contrato de desactivación, contexto de lectura e historial. Las llamadas usan `header=false, ws=true`; no hay redirecciones, SQL, acceso real ni cambios a registros.

Desde copia aislada con herramientas:

```sh
php pruebas/herramientas/vendor/bin/phpunit -c phpunit.xml --filter PreciosControladorTest
```

El doble del modelo registra argumentos sin ejecutar validaciones de precios, fechas o solapamientos; esas reglas corresponden a la suite del modelo. La prueba comprueba que el controlador no tome producto/actor de campos manipulables del POST y que entregue el producto al modelo al desactivar; no sustituye la comprobación de pertenencia del registro en el modelo.
