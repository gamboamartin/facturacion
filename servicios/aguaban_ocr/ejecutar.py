"""Prueba portátil del contrato HTTP sobre Unix socket, sin inferencia ni red."""

from http.client import HTTPConnection
import json
from pathlib import Path
import socket
from tempfile import TemporaryDirectory
from threading import Thread
import unittest

from servidor import Config, Servidor


class ConexionOCR(HTTPConnection):
    def __init__(self, ruta: Path):
        super().__init__("ocr", timeout=5)
        self.ruta = ruta

    def connect(self) -> None:
        self.sock = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
        self.sock.settimeout(self.timeout)
        self.sock.connect(str(self.ruta))


def solicitar(ruta: Path, metodo: str, recurso: str, cuerpo=None, cabeceras=None) -> tuple[int, dict]:
    conexion = ConexionOCR(ruta)
    try:
        conexion.request(metodo, recurso, cuerpo, cabeceras or {})
        respuesta = conexion.getresponse()
        return respuesta.status, json.loads(respuesta.read())
    finally:
        conexion.close()


class ImagenDePruebaInvalida(ValueError):
    pass


class MotorDePrueba:
    def leer(self, imagen: bytes, mime: str, revisar: bool) -> dict:
        if imagen != b"visor":
            raise ImagenDePruebaInvalida("La imagen del visor no es válida.")
        candidatos = [{"origen": "principal", "texto": "012345", "confianza": 0.95}]
        if revisar:
            candidatos.append({"origen": "revision", "texto": "012345", "confianza": 0.96})
        return {"candidatos": candidatos, "modelo": "Small", "modelo_revision": "Tiny" if revisar else None}


class ContratoOCR(unittest.TestCase):
    def setUp(self) -> None:
        self.temporal = TemporaryDirectory()
        ruta = Path(self.temporal.name)
        self.socket = ruta / "ocr.sock"
        self.servidor = Servidor(Config(self.socket, ruta, True, 1, 16, 1600, 3),
                                 MotorDePrueba(), ImagenDePruebaInvalida)
        self.hebra = Thread(target=self.servidor.serve_forever, kwargs={"poll_interval": 0.01})
        self.hebra.start()

    def tearDown(self) -> None:
        self.servidor.shutdown()
        self.hebra.join(timeout=2)
        self.servidor.server_close()
        self.temporal.cleanup()

    def lectura(self, cuerpo=b"visor", mime="image/png", revision="1") -> tuple[int, dict]:
        return solicitar(self.socket, "POST", "/v1/lectura", cuerpo,
                         {"Content-Type": mime, "X-OCR-Review": revision})

    def test_salud_y_permisos_del_socket(self) -> None:
        estado, salida = solicitar(self.socket, "GET", "/salud")
        self.assertEqual((estado, salida), (200, {"exito": True, "revision": True}))
        self.assertEqual(self.socket.stat().st_mode & 0o777, 0o660)

    def test_revision_se_puede_apagar_por_peticion(self) -> None:
        estado, salida = self.lectura(revision="0")
        self.assertEqual(estado, 200)
        self.assertEqual([c["origen"] for c in salida["candidatos"]], ["principal"])
        self.assertIsNone(salida["modelo_revision"])

    def test_dos_candidatos_cuando_se_solicita_revision(self) -> None:
        estado, salida = self.lectura()
        self.assertEqual(estado, 200)
        self.assertEqual([c["origen"] for c in salida["candidatos"]], ["principal", "revision"])
        self.assertEqual(salida["modelo_revision"], "Tiny")

    def test_techo_servidor_apagado_evitar_revision(self) -> None:
        self.servidor.config = Config(self.socket, Path(self.temporal.name), False, 1, 16, 1600, 3)
        estado, salida = self.lectura()
        self.assertEqual(estado, 200)
        self.assertIsNone(salida["modelo_revision"])

    def estado_con_cabeceras(self, longitud: int, mime="image/png", revision="1") -> int:
        # El servicio debe rechazar los metadatos inválidos antes de recibir el cuerpo.
        estado, _ = solicitar(self.socket, "POST", "/v1/lectura", cabeceras={
            "Content-Length": str(longitud), "Content-Type": mime, "X-OCR-Review": revision,
        })
        return estado

    def test_rechaza_archivo_grande_o_tipo_incompatible(self) -> None:
        self.assertEqual(self.estado_con_cabeceras(17), 413)
        self.assertEqual(self.estado_con_cabeceras(5, mime="application/pdf"), 415)

    def test_rechaza_binario_no_decodificable_y_bandera_invalida(self) -> None:
        self.assertEqual(self.lectura(b"ficticio")[0], 422)
        self.assertEqual(self.estado_con_cabeceras(5, revision="2"), 400)


if __name__ == "__main__":
    unittest.main()
