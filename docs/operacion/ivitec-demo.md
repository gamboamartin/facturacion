# Documentación de la demo de Facturación

## Uso desde el equipo autorizado

El comando instalado en `/home/em3/.local/bin/ivitec-demo` ejecuta recorridos en un navegador aislado. El navegador entra por el formulario de Facturación, abre el ejercicio y cierra la sesión. El ámbito de IVITEC es `https://facturacion.ivitec.mx/demo-ivitec/documentacion/`. Producción y las instalaciones de Konsulta quedan excluidas del acceso de documentación.

```sh
ivitec-demo listar
ivitec-demo ejecutar --escenario prefactura-envio --id doc-201 --vista movil
ivitec-demo estado --id doc-201
ivitec-demo cancelar --id doc-201
ivitec-demo ejecutar --escenario prefactura-consulta --id doc-202 --vista escritorio
```

Para una petición estructurada, guarda como `solicitud.json` en el directorio actual y ejecuta `ivitec-demo ejecutar --solicitud solicitud.json`.

```json
{"id":"doc-203","instalacion":"demo-ivitec","escenario":"prefactura-envio","caso":"papeleria","vista":"escritorio","salidas":["png","mp4","json"]}
```

Usa un identificador nuevo para cada trabajo. Repetir los mismos parámetros devuelve su resultado. Cambiarlos con el mismo ID produce denegación. Una ejecución simultánea excluye otra. El JSON se conserva como registro de estado, con las observaciones disponibles durante 24 horas. Las muestras están en `~/.local/share/ivitec-demo/<id>/` y tienen permisos privados. Se retiran mediante `ivitec-demo depurar` y un temporizador del usuario. El máximo de una sesión es 20 minutos. Los tamaños iniciales son 390 × 844 y 1440 × 900.

El perfil de documentación ve **Inicio → Abrir prefactura de demostración → Modificar** o **Consultar**. En florería se conserva el arreglo de 600 y se ajusta el envío de 80 a 50. En papelería se conserva material por 300 y se cambia el envío de 40 a 25. El operador valida los dos conceptos y el subtotal persistido. Los archivos son muestras para revisión del titular antes de su uso en manuales.

## Habilitar una instalación

Usa una raíz, un servicio PHP-FPM y una base sintética exclusivos de la documentación. El servicio utiliza solo el socket de base de datos, sin salida a Internet, y cookies de sesión propias. Registra una ruta HTTPS bajo `/demo-<nombre>/documentacion/` en el sitio autorizado y publica únicamente el index y recursos estáticos. Excluye herramientas, configuración y archivos privados del acceso web. Desactiva el registro de URL y las trazas de errores del pool. No se requiere otro puerto. El entorno de producción solo distribuye las herramientas y mantiene el acceso web a ellas bloqueado.

Carga el esquema de la aplicación sin datos de negocio. Importa únicamente catálogos públicos, acciones, menús y secciones. Crea un solo usuario de documentación con hash Argon2id y grupo sin privilegios administrativos. Usa `tools/demo/semilla/catalogos.sql` solo sobre la base vacía con catálogos y cuenta provisionados. El perfil del piloto permite las acciones de sesión y `fc_prefactura` consulta, modifica y modifica_bd. Revisa las relaciones de catálogos antes de habilitar. Usa `tools/demo/servidor/schema.sql` para la reserva exclusiva. El usuario técnico de base requiere lectura local, bloqueo de tablas para las transacciones de Facturación y escritura limitada a adm_session, demo_recorrido y fc_prefactura. No se cargan credenciales fiscales, certificados ni expedientes reales.

Copia `tools/demo/semilla/{preparar,casos}.php` a `/etc/demo-ivitec-docs/`. En ese directorio privado configura `permiso.php` con base de tipo demo_<nombre>_docs, host, ruta de documentación, usuario, grupo, vigencia en segundos, version de Git y escenarios aprobados. Configura `auto_prepend_file` con la ruta absoluta a `tools/demo/servidor/entrada.php` únicamente para el pool de documentación. El sistema verifica en cada operación la sesión nativa, el navegador, la identidad, el grupo, la autorización y el registro vinculado. Instala el temporizador de limpieza de servidor para ejecutar `php tools/demo/servidor/limpiar.php` cada minuto desde la raíz de la instalación.

En el equipo autorizado instala Node, Chromium, Playwright, ffmpeg, Python 3 y libsecret. Enlaza el ejecutor en el directorio de comandos del usuario. Mantén `~/.config/ivitec-demo/instalaciones.json` como archivo privado con el perfil, la URL, la versión, los escenarios aprobados y los casos. Configura las rutas del navegador y de Playwright cuando se requieran. Provisiona la identidad a través de la entrada estándar de `python3 tools/demo/credencial.py guardar demo-ivitec` desde un almacén seguro. Nunca pongas credenciales en argumentos, archivos de solicitud o comandos. El llavero de la sesión de escritorio debe estar desbloqueado.

## Revocar, recuperar y retirar

Desactiva la cuenta en la base de documentación y ejecuta `php tools/demo/servidor/limpiar.php --revocar` desde la raíz de esa instalación. Verifica que las reservas y sesiones de documentación estén vacías. Retira la identidad local con `python3 tools/demo/credencial.py eliminar demo-ivitec`. Para recuperar el acceso, revisa el grupo y las acciones, provisiona una credencial nueva, habilita la cuenta y comprueba `listar`. Para retirar la instalación, desactiva el fragmento de Nginx, valida y recarga el servicio, detén el pool y el temporizador propios y conserva el respaldo de la configuración.

## Ampliación y pruebas

Un recorrido nuevo requiere aprobación del titular, una entrada versionada en el catálogo y la autorización correspondiente del servidor. El núcleo del ejecutor utiliza el catálogo para elegir los pasos. Una operación adicional requiere revisar las acciones permitidas. Los abonos necesitan una operación segura de pagos ficticios. El recorrido pedido-excel descarga la plantilla oficial, la llena con el caso pedido-demo y comprueba el subtotal de 800 sin guardar. Ejecuta `ivitec-demo ejecutar --escenario pedido-excel --id pedido-101 --vista escritorio` con un identificador nuevo. El perfil de documentación necesita alta, plantilla_pedido e importar_pedido en fc_prefactura. Consulta [Pedidos Excel](pedidos-excel.md). El ticket único requiere portal, caja y simulador aislado de emisión. Facturación debe confirmar esas dependencias antes de habilitar los escenarios.

Ejecuta `python3 pruebas/demo_documentacion/ejecutar.py` en el laboratorio aislado, con el módulo de Playwright disponible. El ensayo usa MySQL efímero, comprueba el aislamiento, la expiración y la revocación, y genera muestras de navegador sin conectarse a una instalación real.

Para pedidos variables, PDF y entrega simulada consulta [Muestras a medida](muestras-ivitec.md).
