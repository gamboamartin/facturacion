# OCR local de medidores de Aguabán

Este servicio recibe el recorte del visor por un socket Unix. OpenCV ajusta el tamaño y el segundo pase usa contraste local. RapidOCR ejecuta PP‑OCRv6 Small, con PP‑OCRv6 Tiny como segunda lectura opcional. Cada candidato conserva el texto y confianza de su propio modelo. Facturación decide si muestra una sugerencia y el operador confirma la captura.

## Instalación reproducible

En Linux x86_64 con Python 3.12, usa el lock con huellas y las dos construcciones ONNX registradas. El instalador descarga y comprueba los artefactos antes de habilitar el servicio. Los pesos se distribuyen bajo Apache 2.0. [Origen y licencias de los modelos](https://github.com/RapidAI/RapidOCR/blob/main/python/MODEL_LICENSES.md)

```sh
python3 -m venv /opt/aguaban-ocr/venv
/opt/aguaban-ocr/venv/bin/python -m pip install --only-binary=:all: --require-hashes \
  -r servicios/aguaban_ocr/requirements.lock
/opt/aguaban-ocr/venv/bin/python servicios/aguaban_ocr/instalar_modelos.py \
  --modelos /opt/aguaban-ocr/modelos --con-revision
```

Para el despliegue, copia `servidor.py`, `motor.py`, `pesos.py` y `modelos.json` a `/opt/aguaban-ocr/app` con permisos de lectura para el servicio. La unidad de referencia ejecuta el proceso con `www-data`, crea el directorio `/run/aguaban-ocr` y limita los recursos. Instala la unidad `aguaban-ocr.service` y la configuración `/etc/aguaban-ocr.env` a partir de sus ejemplos. Se puede adaptar la unidad a otras rutas y ajustar los límites antes de activarla en un ambiente autorizado.

| Configuración del proceso | Predeterminado | Efecto |
|---|---|---|
| `AGUABAN_OCR_REVIEW_ENABLED` | `0` | Permite habilitar Tiny cuando la solicitud pide revisión mediante `X-OCR-Review: 1` |
| `AGUABAN_OCR_THREADS` | `1` | Hilos de cálculo de CPU |
| `AGUABAN_OCR_MAX_BYTES` | `2097152` | Límite del cuerpo de la solicitud |
| `AGUABAN_OCR_MAX_PIXELS` | `2073600` | Límite del recorte antes de decodificar |
| `AGUABAN_OCR_READ_TIMEOUT` | `3` | Tiempo máximo de espera de una lectura del socket, en segundos |

El interruptor del proceso pone un techo a la revisión que puede pedir Facturación. Las fotografías permanecen en memoria durante la solicitud. La unidad bloquea el acceso a redes IP y restringe el socket al dueño y su grupo.

## Contrato

Usa HTTP sobre `/run/aguaban-ocr/ocr.sock`. `GET /salud` confirma el arranque del servicio. Para `POST /v1/lectura`, envía el recorte como JPEG, PNG o WebP estático con la longitud explícita. La cabecera `X-OCR-Review: 0|1` vale `0` si se omite.

```json
{
  "candidatos": [
    {"origen": "principal", "texto": "012345", "confianza": 0.98},
    {"origen": "revision", "texto": "012345", "confianza": 0.94}
  ],
  "modelo": "PP-OCRv6 Small",
  "modelo_revision": "PP-OCRv6 Tiny"
}
```

Una lectura sin candidato devuelve la lista vacía. El cuerpo grande recibe 413, el formato ausente o no admitido recibe 415 y la imagen inválida recibe 422. El proceso deja a Facturación el formato decimal, la comparación de candidatos y la interacción con el operador.

## Verificación

```sh
python3 servicios/aguaban_ocr/ejecutar.py
/opt/aguaban-ocr/venv/bin/python servicios/aguaban_ocr/probar_motor.py --modelos /opt/aguaban-ocr/modelos
```

La primera prueba usa un motor doble, sin dependencias de inferencia. La segunda inicia un socket efímero, genera un visor ficticio y verifica los dos modelos reales y el rechazo de una imagen ilegible.
