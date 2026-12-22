"""Servidor privado de OCR para recortes del visor de Aguabán."""

import argparse
from dataclasses import dataclass
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler
import json
import logging
import os
from pathlib import Path
from socketserver import UnixStreamServer


def entero_env(nombre: str, inicial: int, minimo: int, maximo: int) -> int:
    valor = int(os.environ.get(nombre, inicial))
    if not minimo <= valor <= maximo:
        raise ValueError(f"{nombre} debe estar entre {minimo} y {maximo}.")
    return valor


@dataclass(frozen=True)
class Config:
    socket: Path
    modelos: Path
    revisar: bool
    hilos: int
    max_bytes: int
    max_pixeles: int
    pausa_lectura: int

    @classmethod
    def desde_entorno(cls, socket: Path, modelos: Path) -> "Config":
        revision = os.environ.get("AGUABAN_OCR_REVIEW_ENABLED", "0")
        if revision not in {"0", "1"}:
            raise ValueError("AGUABAN_OCR_REVIEW_ENABLED debe ser 0 o 1.")
        return cls(
            socket, modelos, revision == "1",
            entero_env("AGUABAN_OCR_THREADS", 1, 1, 4),
            entero_env("AGUABAN_OCR_MAX_BYTES", 2 * 1024 * 1024, 1024, 6 * 1024 * 1024),
            entero_env("AGUABAN_OCR_MAX_PIXELS", 2_073_600, 144, 4_194_304),
            entero_env("AGUABAN_OCR_READ_TIMEOUT", 3, 1, 15),
        )


class SolicitudInvalida(ValueError):
    def __init__(self, codigo: HTTPStatus, mensaje: str) -> None:
        super().__init__(mensaje)
        self.codigo = codigo


class Servidor(UnixStreamServer):
    request_queue_size = 4

    def __init__(self, config: Config, motor, imagen_invalida: type[ValueError]):
        self.config = config
        self.motor = motor
        self.imagen_invalida = imagen_invalida
        super().__init__(str(config.socket), Peticion, bind_and_activate=False)
        try:
            previo = os.umask(0o117)
            try:
                self.server_bind()
            finally:
                os.umask(previo)
            self.server_activate()
        except OSError:
            self.server_close()
            raise


class Peticion(BaseHTTPRequestHandler):
    server_version = "AguabanOCR"
    sys_version = ""

    def setup(self) -> None:
        self.request.settimeout(self.server.config.pausa_lectura)
        super().setup()

    def log_message(self, *_args) -> None:
        # No registrar caracteres reconocidos, metadatos de imágenes ni solicitudes.
        pass

    def responder(self, estado: HTTPStatus, datos: dict) -> None:
        cuerpo = json.dumps(datos, ensure_ascii=False, allow_nan=False).encode("utf-8")
        self.send_response(estado)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(cuerpo)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(cuerpo)

    def do_GET(self) -> None:
        if self.path == "/salud":
            self.responder(HTTPStatus.OK, {"exito": True, "revision": self.server.config.revisar})
        else:
            self.responder(HTTPStatus.NOT_FOUND, {"exito": False})

    def do_POST(self) -> None:
        if self.path != "/v1/lectura":
            self.responder(HTTPStatus.NOT_FOUND, {"exito": False})
            return
        try:
            longitud, mime, revisar = self.datos_peticion()
            cuerpo = self.rfile.read(longitud)
            if len(cuerpo) != longitud:
                raise SolicitudInvalida(HTTPStatus.BAD_REQUEST, "La imagen está incompleta.")
            respuesta = self.server.motor.leer(cuerpo, mime, revisar)
        except SolicitudInvalida as error:
            self.responder(error.codigo, {"exito": False, "mensaje": str(error)})
        except self.server.imagen_invalida as error:
            self.responder(HTTPStatus.UNPROCESSABLE_ENTITY, {"exito": False, "mensaje": str(error)})
        except TimeoutError:
            self.responder(HTTPStatus.REQUEST_TIMEOUT, {"exito": False, "mensaje": "La carga tardó demasiado."})
        except Exception:
            logging.error("Falló la inferencia local de OCR.")
            self.responder(HTTPStatus.SERVICE_UNAVAILABLE, {"exito": False, "mensaje": "OCR no disponible."})
        else:
            self.responder(HTTPStatus.OK, respuesta)

    def datos_peticion(self) -> tuple[int, str, bool]:
        longitudes = self.headers.get_all("Content-Length", [])
        if len(longitudes) != 1 or self.headers.get("Transfer-Encoding") is not None:
            raise SolicitudInvalida(HTTPStatus.BAD_REQUEST, "Indica la longitud del recorte.")
        longitud = longitudes[0]
        if not longitud.isascii() or not longitud.isdecimal() or len(longitud) > 9:
            raise SolicitudInvalida(HTTPStatus.BAD_REQUEST, "Longitud de recorte inválida.")
        bytes_imagen = int(longitud)
        if not 0 < bytes_imagen <= self.server.config.max_bytes:
            raise SolicitudInvalida(HTTPStatus.REQUEST_ENTITY_TOO_LARGE, "El recorte supera el límite de carga.")
        mime = self.headers.get_content_type()
        if mime not in {"image/jpeg", "image/png", "image/webp"}:
            raise SolicitudInvalida(HTTPStatus.UNSUPPORTED_MEDIA_TYPE, "Usa una imagen JPEG, PNG o WebP.")
        revision = self.headers.get_all("X-OCR-Review", ["0"])
        if revision not in (["0"], ["1"]):
            raise SolicitudInvalida(HTTPStatus.BAD_REQUEST, "La selección de revisión OCR no es válida.")
        return bytes_imagen, mime, revision == ["1"] and self.server.config.revisar


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--socket", type=Path, required=True)
    parser.add_argument("--modelos", type=Path, required=True)
    args = parser.parse_args()
    config = Config.desde_entorno(args.socket, args.modelos)

    os.environ.setdefault("OMP_NUM_THREADS", str(config.hilos))
    os.environ.setdefault("OPENBLAS_NUM_THREADS", str(config.hilos))
    from motor import ImagenInvalida, Motor

    motor = Motor(config.modelos, config.hilos, config.revisar, config.max_pixeles)
    motor.preparar()
    with Servidor(config, motor, ImagenInvalida) as servidor:
        servidor.serve_forever()


if __name__ == "__main__":
    main()
