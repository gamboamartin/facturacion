"""Descarga únicamente los artefactos cuya huella está fijada en modelos.json."""

import argparse
from pathlib import Path
from tempfile import NamedTemporaryFile
from urllib.request import urlopen

from pesos import Modelo, leer_modelos


def instalar(modelo: Modelo, directorio: Path) -> None:
    destino = directorio / modelo.archivo
    if destino.is_file():
        modelo.verificar(destino)
        return
    ruta_temporal = None
    try:
        with NamedTemporaryFile(prefix=".modelo-", dir=directorio, delete=False) as temporal:
            ruta_temporal = Path(temporal.name)
            with urlopen(modelo.url, timeout=30) as descarga:
                if not descarga.url.startswith("https://"):
                    raise ValueError("El servidor de modelos debe responder por HTTPS.")
                contenido = descarga.read(32 * 1024 * 1024 + 1)
                if len(contenido) > 32 * 1024 * 1024:
                    raise ValueError("El peso descargado supera el tamaño esperado.")
                temporal.write(contenido)
        modelo.verificar(ruta_temporal)
        ruta_temporal.chmod(0o644)
        ruta_temporal.replace(destino)
    finally:
        if ruta_temporal is not None:
            ruta_temporal.unlink(missing_ok=True)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--modelos", type=Path, required=True)
    parser.add_argument("--con-revision", action="store_true", help="Instala también PP-OCRv6 Tiny.")
    args = parser.parse_args()

    args.modelos.mkdir(mode=0o755, parents=True, exist_ok=True)
    inventario = leer_modelos()
    instalar(inventario["principal"], args.modelos)
    if args.con_revision:
        instalar(inventario["revision"], args.modelos)


if __name__ == "__main__":
    main()
