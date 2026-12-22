# Lector de fotos de medidores de Aguabán

En **Aguabán → Operación de medición**, abre un punto, selecciona el medidor y sube una foto del visor. El formulario permite ajustar el recorte y consultar una sugerencia sin salir de la captura. Un valor sugerido puede editarse y el registro solo se guarda cuando el usuario lo confirma mediante el botón **Guardar lectura**. Si el grupo tiene permiso de adjuntar, la foto original se guarda en el expediente de esa lectura. La sugerencia por sí sola no persiste datos.

Configura en Medidores el número total de dígitos del visor, incluidos los decimales, y cuántos de esos dígitos son decimales. Un visor de seis dígitos y dos decimales convierte `001234` en `0012.34`. Una lectura incompleta o una posición decimal incoherente queda para revisión manual. El OCR se aplica a fotos JPG, PNG o WebP de medidores.

## Configuración por ambiente

El motor corre fuera de PHP, por un socket Unix privado. OpenCV prepara el recorte y RapidOCR usa ONNX Runtime en CPU. La segunda lectura puede usar PP‑OCRv6 Tiny local o la API de OpenAI. RapidOCR sigue siendo la primera lectura en ambos modos. Los pesos de PaddleOCR se verifican por SHA‑256.

| Variable | Componente | Valor inicial y efecto |
| --- | --- | --- |
| `AGUABAN_OCR_ENABLED` | PHP-FPM de Medición | `0`. Habilita el formulario y el endpoint de lectura sugerida. |
| `AGUABAN_OCR_REVIEW_ENABLED` | PHP-FPM y motor | `0`. Habilita la segunda lectura en PHP-FPM. Para el modo local, habilítala también en el motor. Para OpenAI basta habilitarla en PHP-FPM. |
| `AGUABAN_OCR_COINCIDENCIA_OBLIGATORIA` | PHP-FPM | `1`. Cuando la segunda lectura está activa, requiere que ambas lecturas confiables coincidan para sugerir un número. Con `0`, una principal confiable puede sugerirse cuando la revisión no estuvo disponible. Si discrepan, OpenAI puede producir una sugerencia que el operador aplica explícitamente. |
| `AGUABAN_OCR_UMBRAL` | PHP-FPM | `0.85`. Confianza mínima del candidato principal. |
| `AGUABAN_OCR_UMBRAL_REVISION` | PHP-FPM | `0.75`. Confianza mínima del candidato del modelo local de revisión. |
| `AGUABAN_OCR_SOCKET` | PHP-FPM | `/run/aguaban-ocr/ocr.sock`. Ruta privada del socket del servicio. |
| `AGUABAN_OCR_MAX_BYTES` | PHP-FPM y motor | `2097152` (2 MiB). Tamaño máximo del recorte OCR. La foto original sigue los límites de evidencias de Medición. |
| `AGUABAN_OCR_TIMEOUT_MS` | PHP-FPM | `4500`. Tiempo máximo de espera desde Facturación. |
| `AGUABAN_OCR_MAX_PIXELS` | Motor | `2073600`. Máximo de píxeles decodificados por recorte. |
| `AGUABAN_OCR_THREADS` | Motor | `1`. Cantidad de hilos de inferencia. |
| `AGUABAN_OCR_READ_TIMEOUT` | Motor | `3`. Tiempo de lectura de la petición local en segundos. |

El botón de guardar, los permisos y las reglas de Medición son los mismos para captura manual y asistida. Al desactivar la revisión tanto en PHP como en el motor, el segundo modelo tampoco se carga en memoria. El efecto de los umbrales debe medirse con las fotos de los equipos reales antes de fijarlos para operación.

## Revisión opcional con OpenAI

Configura estos valores en el PHP-FPM dedicado de Medición.

| Variable | Valor inicial y efecto |
| --- | --- |
| `AGUABAN_OCR_REVIEW_PROVIDER` | `local`. Usa `openai` para la segunda lectura mediante la API. |
| `AGUABAN_OCR_OPENAI_KEY_FILE` | Ruta del secreto de un proyecto de OpenAI. Archivo fuera de la raíz web, con acceso restringido al pool y permisos de escritura reservados a administración. |
| `AGUABAN_OCR_OPENAI_MODEL` | `gpt-4.1-mini-2025-04-14`. Configurable con un modelo compatible con imagen y salida estructurada. |
| `AGUABAN_OCR_OPENAI_DETAIL` | `high`. Usa `low` para reducir el detalle procesado. Primero comprueba la legibilidad de visores y ceros iniciales en pruebas. |
| `AGUABAN_OCR_OPENAI_TIMEOUT_MS` | `6000` ms. Intervalo admitido de 1000 a 12000. |
| `AGUABAN_OCR_OPENAI_PREFERIR_OCR_DESDE` | `0.97`. Si ambos números válidos difieren, elige el OCR principal cuando llega a este umbral. En los demás casos sugiere la lectura clara de OpenAI. |

Para activar, configura el archivo de la clave, `AGUABAN_OCR_REVIEW_ENABLED=1` y `AGUABAN_OCR_REVIEW_PROVIDER=openai`. La clave no va en Git, Drive ni en la petición del navegador. El pool requiere salida HTTPS hacia `api.openai.com`. El motor Unix puede seguir sin acceso de red y la revisión Tiny puede quedar apagada en el motor mientras se use OpenAI. Para volver a la revisión enteramente local, selecciona `local` y habilita de nuevo Tiny en el motor si se hubiera apagado.

OpenAI recibe solo el recorte recodificado sin metadatos, la cantidad de dígitos y los decimales. No recibe nombres, datos del cliente, IDs ni la lectura de RapidOCR. Se realiza una llamada por intento, sin reintentos automáticos y con `store: false`. El uso se cobra en el proyecto API o se aplica contra créditos elegibles. Consulta la [guía de visión](https://developers.openai.com/api/docs/guides/images-vision) y la [facturación API](https://help.openai.com/es-es/articles/9039756-managing-billing-for-chatgpt-and-the-api-platform).

Si ambas lecturas coinciden y la principal supera el umbral, se precarga la cifra editable. Si difieren, el sistema muestra las dos cifras y una sugerencia elegida por configuración. Aplicarla requiere un clic. Si la segunda lectura es ilegible o el servicio no está disponible, se aplica la regla de coincidencia obligatoria del ambiente. La comparación es asistencia para captura. Las validaciones de Medición y el guardado siguen su procedimiento.

## Instalación reproducible

1. Usa el mismo commit de Facturación y el directorio `servicios/aguaban_ocr`. Prepara un entorno Python 3.12 x86-64 con `requirements.lock`, `--require-hashes` y un wheelhouse del mismo sistema. El proceso se instala separado de PHP y puede funcionar sin Docker.
2. Descarga los modelos en la fase de preparación con `instalar_modelos.py --modelos /opt/aguaban-ocr/modelos`. Agrega `--con-revision` si se habilitará la segunda pasada. El proceso de inferencia usa solo los pesos locales verificados.
3. Instala la unidad de referencia y configura `/etc/aguaban-ocr.env` siguiendo `servicio.env.example`. Configura los interruptores, umbrales y socket en PHP-FPM de Medición, y comprueba la sintaxis y el estado del servicio antes de habilitar la web.
4. Encauza las solicitudes web de guardar/leer foto y `POST /api/v1/aguaban/puntos/{id}/ocr` al PHP de Medición, con el límite de fotos correspondiente y los controles de la instalación. Mantén el entorno y los pesos fuera de la raíz web. Bloquea el acceso HTTP al directorio versionado `/servicios/aguaban_ocr/` en el servidor web. Verifica el contrato sin autenticar y luego con una foto ficticia y un usuario autorizado.

Para desactivar, deja ambos interruptores en `0` y recarga el PHP de Medición. Retira el servicio si se requiere revertir la instalación. Las fotos y lecturas ya confirmadas siguen en su almacén y expediente. Esta integración no requiere migraciones de base de datos.

## Endpoint de sugerencia

`POST /api/v1/aguaban/puntos/{id}/ocr` acepta `multipart/form-data` con `medidor_id` y `archivo`. Usa la sesión Bearer de Facturación y la acción nativa `aguaban_medicion → registrar_lectura`. Comprueba la ruta y el medidor del punto. Devuelve `exito`, `estado` (`sugerida`, `coincide`, `revisar`, `ilegible` o `discrepancia`), `lectura` (cadena o nulo), `revision_ia` y candidatos. Con `proveedor_revision: openai` y `estado: discrepancia`, `lectura` es una sugerencia que el consumidor debe presentar para aceptación explícita. Un candidato de OpenAI válido incluye la cifra y el origen, sin un porcentaje de confianza estimado. El consumidor guarda la lectura confirmada mediante el endpoint existente de captura. Este último también admite formulario multipart con la foto original bajo el campo opcional `foto_lectura`, sujeto al permiso para adjuntarla.

```sh
curl -H "Authorization: Bearer $SESION" \
  -F 'medidor_id=7' -F 'archivo=@visor-recortado.jpg' \
  "$BASE/api/v1/aguaban/puntos/48/ocr"
```
