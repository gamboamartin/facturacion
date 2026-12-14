# Fuentes PDF de Aguabán por configuración

El formato de factura y nota de crédito de Aguabán permite elegir la definición
DejaVu mediante una opción de `config/generales.php`, archivo privado de cada
instalación:

```php
public string $formato_fuentes_pdf = 'json';
```

Los valores admitidos son exactamente `php` y `json`. Si la propiedad no existe
(o no está inicializada), se conserva `php` por compatibilidad con instalaciones
anteriores. Un valor nulo, de otro tipo o desconocido devuelve un error antes de
preparar o emitir el PDF. Esta opción no cambia los formatos de otros proyectos,
la selección de plantilla, los permisos ni las reglas fiscales.

FPDF 1.9 mantiene la carga de definiciones PHP, pero emite un aviso de obsolescencia.
La opción `json` evita ese aviso sin ocultar errores del servidor ni modificar
`vendor/`. No es necesario convertir las fuentes al iniciar una petición.

`plantillas/fonts/DejaVuSans.json` y `DejaVuSans-Bold.json` son recursos comunes
versionados, derivados de las definiciones PHP existentes mediante la conversión
oficial de FPDF. Conservan los 256 anchos, los descriptores y los archivos `.z`
embebidos. No contienen configuración particular de una empresa y no deben
mantenerse como archivos sueltos de un servidor. La familia, tamaños y diseño del
formato se conservan.

## Publicación

1. Confirmar el destino y respaldar el estado servido completo: commit, cambios
   locales, fuentes, configuración, `composer.json`, `composer.lock` y dependencias.
   Extraer el respaldo en un directorio privado independiente y verificar hashes,
   permisos y propietarios, incluido el mismo `composer.lock` que está activo.
2. Ejecutar la puerta unitaria, el render PDF con datos ficticios y la batería
   completa registrada en un laboratorio aislado. Una revisión estática o la
   puerta unitaria no sustituyen la batería completa. Registrar cualquier bloqueo
   antes de publicar; no cambiar expectativas ni omitir casos para obtener éxito.
3. Integrar el código y los recursos comunes desde Git. En la instalación Aguabán
   que lo necesite, declarar `formato_fuentes_pdf = 'json'` en su configuración
   privada. No copiar ese archivo a Git ni reemplazar el resto de sus opciones.
4. Verificar que los archivos de aplicación servidos coinciden con el commit y
   que los dos JSON ya están bajo seguimiento. Generar un PDF sintético desde el
   contexto PHP del destino, sin invocar endpoints fiscales ni documentos reales.
5. Conservar un diario de archivos publicados, hashes antes/después y reversa.
   No actualizar dependencias de aplicación para cambiar esta opción: se conserva
   su lock. La actualización de la herramienta Composer es una operación separada.

## Reversa

Restaurar el código, las dependencias, las fuentes y la configuración del mismo
respaldo verificado. No combinar el código previo con un lock o un `vendor/` de
otra fecha. Validar los hashes publicados antes de restaurar: si existen cambios
posteriores, detenerse y revisarlos en vez de sobrescribirlos. Los documentos
operativos y la base de datos se conservan; no requieren restauración para este
ajuste.

Si el estado anterior contenía un parche local funcional, el respaldo debe
conservar también ese parche y sus recursos. Recuperar únicamente su commit no
reproduce ese estado.
