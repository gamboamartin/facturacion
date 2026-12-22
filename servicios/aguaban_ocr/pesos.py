"""Define y verifica los artefactos publicados para el reconocedor."""

from dataclasses import dataclass
from hashlib import file_digest
import json
from pathlib import Path


@dataclass(frozen=True)
class Modelo:
    nombre: str
    tipo: str
    archivo: str
    url: str
    sha256: str

    def verificar(self, ruta: Path) -> None:
        with ruta.open("rb") as archivo:
            calculado = file_digest(archivo, "sha256").hexdigest()
        if calculado != self.sha256:
            raise ValueError(f"La huella del modelo {self.nombre} no coincide.")


def leer_modelos() -> dict[str, Modelo]:
    fuente = Path(__file__).with_name("modelos.json")
    datos = json.loads(fuente.read_text(encoding="utf-8"))
    return {rol: Modelo(**config) for rol, config in datos["modelos"].items()}
