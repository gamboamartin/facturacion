#!/usr/bin/env python3
"""Captura y almacenamiento de evidencias en un MySQL privado sin red."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

BASE = Path(__file__).resolve().parent
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql


def main():
    with laboratorio_mysql() as socket, tempfile.TemporaryDirectory(prefix='captura-medicion-qa-') as archivos:
        salida = subprocess.check_output(['php', str(BASE / 'probar.php'), str(socket), archivos], text=True, timeout=60)
    casos = json.loads(salida)
    esperados = json.loads((BASE / 'registro.json').read_text())
    if casos != esperados:
        raise RuntimeError('Los casos de captura no coinciden con el registro.')
    print(f'PASS_AGUABAN_CAPTURA {len(casos)} casos de captura y evidencias con MySQL privado')


if __name__ == '__main__':
    main()
