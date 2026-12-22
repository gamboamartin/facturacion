"""Dos lecturas independientes del mismo recorte, sin reglas de consumo."""

from io import BytesIO
import math
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageOps, PngImagePlugin, UnidentifiedImageError
from rapidocr import ModelType, RapidOCR

from pesos import Modelo, leer_modelos

FORMATOS = {"image/jpeg": "JPEG", "image/png": "PNG", "image/webp": "WEBP"}

# El visor no necesita texto PNG incrustado ni conservar metadatos de cámara.
PngImagePlugin.MAX_TEXT_CHUNK = 262144
PngImagePlugin.MAX_TEXT_MEMORY = 1048576


class ImagenInvalida(ValueError):
    """El contenido no es un recorte del formato y tamaño esperados."""


def abrir_recorte(contenido: bytes, mime: str, max_pixeles: int) -> np.ndarray:
    try:
        with Image.open(BytesIO(contenido), formats=[FORMATOS[mime]]) as imagen:
            ancho, alto = imagen.size
            if not (12 <= ancho <= 4096 and 12 <= alto <= 4096 and ancho * alto <= max_pixeles):
                raise ImagenInvalida("Ajusta el tamaño del recorte del visor.")
            if getattr(imagen, "is_animated", False):
                raise ImagenInvalida("Usa una imagen fija del visor.")
            corregida = ImageOps.exif_transpose(imagen).convert("RGB")
            return cv2.cvtColor(np.asarray(corregida), cv2.COLOR_RGB2BGR)
    except ImagenInvalida:
        raise
    except (UnidentifiedImageError, OSError, ValueError, Image.DecompressionBombError) as error:
        raise ImagenInvalida("No se pudo abrir la foto con el formato indicado.") from error


def ajustar_recorte(imagen: np.ndarray) -> np.ndarray:
    alto, ancho = imagen.shape[:2]
    escala = min(1.0, 768 / ancho, 192 / alto)
    if escala == 1.0:
        return imagen
    destino = (max(1, round(ancho * escala)), max(1, round(alto * escala)))
    return cv2.resize(imagen, destino, interpolation=cv2.INTER_AREA)


def contraste_local(imagen: np.ndarray) -> np.ndarray:
    gris = cv2.cvtColor(imagen, cv2.COLOR_BGR2GRAY)
    contraste = cv2.createCLAHE(clipLimit=1.8, tileGridSize=(8, 4)).apply(gris)
    return cv2.cvtColor(contraste, cv2.COLOR_GRAY2BGR)


class Reconocedor:
    def __init__(self, modelo: Modelo, directorio: Path, hilos: int) -> None:
        ruta = directorio / modelo.archivo
        modelo.verificar(ruta)
        self.nombre = modelo.nombre
        self.motor = RapidOCR(params={
            "Global.use_det": False,
            "Global.use_cls": False,
            "Global.use_rec": True,
            "Global.text_score": 0.0,
            "Global.log_level": "error",
            "Rec.model_type": ModelType(modelo.tipo),
            "Rec.model_path": str(ruta),
            "Rec.rec_batch_num": 1,
            "EngineConfig.onnxruntime.intra_op_num_threads": hilos,
            "EngineConfig.onnxruntime.inter_op_num_threads": 1,
        })

    def leer(self, imagen: np.ndarray, origen: str) -> dict | None:
        resultado = self.motor(imagen, use_det=False, use_cls=False, use_rec=True)
        if not resultado.txts or not resultado.scores:
            return None
        texto, confianza = resultado.txts[0].strip(), float(resultado.scores[0])
        if not texto or len(texto) > 80 or not math.isfinite(confianza) or not 0 <= confianza <= 1:
            return None
        return {"origen": origen, "texto": texto, "confianza": round(confianza, 6)}


class Motor:
    def __init__(self, directorio: Path, hilos: int, con_revision: bool, max_pixeles: int) -> None:
        cv2.setNumThreads(hilos)
        self.max_pixeles = max_pixeles
        modelos = leer_modelos()
        self.principal = Reconocedor(modelos["principal"], directorio, hilos)
        self.revision = Reconocedor(modelos["revision"], directorio, hilos) if con_revision else None

    def preparar(self) -> None:
        """Carga solo los reconocedores configurados y verifica que puedan ejecutar."""
        muestra = np.full((64, 128, 3), 245, dtype=np.uint8)
        cv2.putText(muestra, "123", (10, 46), cv2.FONT_HERSHEY_SIMPLEX, 1.5, (15, 15, 15), 2, cv2.LINE_AA)
        self.principal.leer(muestra, "principal")
        if self.revision is not None:
            self.revision.leer(muestra, "revision")

    def leer(self, contenido: bytes, mime: str, revisar: bool) -> dict:
        imagen = ajustar_recorte(abrir_recorte(contenido, mime, self.max_pixeles))
        candidatos = [self.principal.leer(imagen, "principal")]
        modelo_revision = None
        if revisar and self.revision is not None:
            candidatos.append(self.revision.leer(contraste_local(imagen), "revision"))
            modelo_revision = self.revision.nombre
        return {
            "candidatos": [candidato for candidato in candidatos if candidato is not None],
            "modelo": self.principal.nombre,
            "modelo_revision": modelo_revision,
        }
