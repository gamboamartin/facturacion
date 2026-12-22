"""Prueba los dos modelos ONNX locales con una imagen de visor generada al vuelo."""

import argparse
import json
import os
from pathlib import Path
from statistics import median
import subprocess
import sys
from tempfile import TemporaryDirectory
from time import monotonic, sleep

import cv2
import numpy as np

from ejecutar import solicitar


def visor() -> bytes:
    imagen = np.full((100, 450, 3), 245, dtype=np.uint8)
    cv2.putText(imagen, "012345", (15, 74), cv2.FONT_HERSHEY_SIMPLEX, 2.6, (15, 15, 15), 4, cv2.LINE_AA)
    existe, salida = cv2.imencode(".png", imagen)
    if not existe:
        raise RuntimeError("Falló la generación del visor ficticio.")
    return salida.tobytes()


def esperar_socket(ruta: Path, proceso: subprocess.Popen) -> None:
    fin = monotonic() + 8
    while monotonic() < fin:
        if proceso.poll() is not None:
            raise RuntimeError("El servicio terminó antes de verificar su salud.")
        if ruta.exists() and solicitar(ruta, "GET", "/salud") == (200, {"exito": True, "revision": True}):
            return
        sleep(0.05)
    raise TimeoutError("El servicio no está listo.")


def verificar_lecturas(ruta: Path, imagen: bytes, revisar: bool) -> float:
    duraciones = []
    origenes = ["principal", "revision"] if revisar else ["principal"]
    for _ in range(12):
        inicio = monotonic()
        estado, salida = solicitar(ruta, "POST", "/v1/lectura", imagen,
                                   {"Content-Type": "image/png", "X-OCR-Review": str(int(revisar))})
        duraciones.append(monotonic() - inicio)
        if estado != 200 or [(c["origen"], c["texto"]) for c in salida["candidatos"]] != [
            (origen, "012345") for origen in origenes
        ]:
            raise RuntimeError(f"El visor ficticio produjo una lectura inesperada: {estado}, {salida}")
    return round(median(duraciones) * 1000, 1)


def medir(pesos: Path, ruta: Path) -> dict:
    ruta_programa = Path(__file__).with_name("servidor.py")
    entorno = {**os.environ, "AGUABAN_OCR_REVIEW_ENABLED": "1", "AGUABAN_OCR_THREADS": "1"}
    proceso = subprocess.Popen([sys.executable, str(ruta_programa), "--socket", str(ruta),
                                "--modelos", str(pesos)], env=entorno)
    try:
        esperar_socket(ruta, proceso)
        imagen = visor()
        principal = verificar_lecturas(ruta, imagen, False)
        con_revision = verificar_lecturas(ruta, imagen, True)
        estado, _ = solicitar(ruta, "POST", "/v1/lectura", b"no es PNG", {"Content-Type": "image/png"})
        if estado != 422:
            raise RuntimeError("El servicio debería rechazar una imagen inválida.")
        memoria = Path(f"/proc/{proceso.pid}/status").read_text()
        pico = next(fila.split()[1] for fila in memoria.splitlines() if fila.startswith("VmHWM:"))
        return {"imagen": "sintética", "lectura": "012345", "principal_ms_mediana": principal,
                "revision_ms_mediana": con_revision, "pico_RSS_KiB": int(pico), "invalidas_HTTP": estado}
    finally:
        proceso.terminate()
        try:
            proceso.wait(timeout=4)
        except subprocess.TimeoutExpired:
            proceso.kill()
            proceso.wait()


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--modelos", type=Path, required=True)
    args = parser.parse_args()
    with TemporaryDirectory(prefix="aguaban-ocr-prueba-") as directorio:
        datos = medir(args.modelos, Path(directorio) / "ocr.sock")
    print(json.dumps({"exito": True, **datos}, ensure_ascii=False))


if __name__ == "__main__":
    main()
