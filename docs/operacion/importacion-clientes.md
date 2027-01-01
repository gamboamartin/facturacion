# Importación de clientes desde Excel

**Clientes > Importar desde Excel > Descargar plantilla**. La acción autenticada es `index.php?seccion=com_cliente&accion=importar_excel`. Para descargar la plantilla, agrega `&formato=plantilla` desde la sesión de Facturación.

## Uso

1. Verifica el destino mostrado. El directorio de clientes es común a cada instalación. La carga exige una única empresa activa. Usa la demo solo con datos ficticios.
2. En la hoja Clientes, conserva los 18 encabezados de A1 a R1. Pega valores desde A2. Las filas vacías y la hoja Guía no cuentan. Conserva como texto los códigos, el teléfono y el CP. Usa la plantilla de la instalación y evita fórmulas, objetos, macros y vínculos.
3. Captura RFC, razón social, tipo de persona (Física o Moral), teléfono de diez dígitos, código postal de cinco, municipio, colonia, calle y número exterior. El interior y un correo por cliente son opcionales. Usa la correspondencia exacta del domicilio en el catálogo. La importación registra el correo sin enviar mensajes.
4. Indica el tipo de cliente por nombre o código. Para régimen fiscal, moneda, forma y método de pago, uso de CFDI y tipo de comprobante usa claves públicas. Un valor omitido solo se completa con un predeterminado activo y único. Examina las opciones aplicadas en la vista previa.
5. Pulsa **Revisar archivo**. El sistema muestra el total, las filas listas, duplicadas y con errores. Filtra por estado o número de fila. Descarga el reporte CSV con la causa y corrección. Corrige el archivo original y revisa el libro completo otra vez.
6. Con todas las filas listas, selecciona de nuevo el mismo XLSX y confirma el destino y el número de altas. La operación se revierte completa ante cualquier fallo. Si se interrumpe la conexión, consulta el directorio y repite la confirmación con el mismo archivo y revisión vigente. Si venció la revisión, comprueba el resultado antes de iniciar otra.

## Instalación

Se usa el grupo administrador PA y las acciones de `com_cliente` en `adm_accion_grupo`. Para operar se requieren lista, importar_excel, alta_bd y los permisos de registro de correos. El directorio restringido por contacto no admite importaciones masivas. Antes de habilitar el módulo, verifica el catálogo del destino y las tablas InnoDB, incluida `com_cliente_operacion_api`, y respalda la base y la aplicación.

Instala Composer desde el lock. El script `tools/migrations/cliente_excel.php` admite `--database=ivitec --groups=2` para revisar el plan. Para aplicarlo agrega `--apply --journal=/srv/privado/cliente-excel.json` con un diario nuevo en un directorio privado 0700. En la demo usa la base `demo_ivitec` y otro diario. Verifica el grupo local antes de ejecutar. Para revertir usa `--database=ivitec --rollback-journal=/srv/privado/cliente-excel.json` y restaura la revisión previa con su lock. La reversión de permisos conserva los clientes registrados.

Los límites predeterminados son 1000 filas y 2 MiB. Para cambiarlos usa `config/escenario/importar_clientes.toml` a partir del ejemplo versionado. Verifica también los límites de carga y tiempo del servidor. El máximo expandido es de 32 MiB. La revisión dura 20 minutos y está vinculada al usuario, grupo, empresa, instalación, versión de formato y archivo. Se guarda una sola revisión por sesión, sin conservar el XLSX ni las razones sociales. El reporte queda disponible hasta confirmar, iniciar otra revisión o vencer el plazo.

La clave de repetición se vincula a la huella de la operación. La bitácora de altas y fallos usa `com_cliente_operacion_api` con usuario, grupo, empresa y conteos. El modelo nativo crea el cliente y su sucursal. Se verifica el domicilio de la matriz y se registra el correo en la misma transacción.

## Verificación

Ejecuta `python3 pruebas/correos_cliente_integracion/ejecutar.py` en el laboratorio aislado con sus recursos QA. Comprueba el registro de casos de la suite, el rechazo de archivos inválidos, las altas completas, la idempotencia y la reversión. La batería completa se ejecuta con `python3 pruebas/ejecutar_completa.py`. Las muestras de la demo deben contener únicamente información ficticia.
