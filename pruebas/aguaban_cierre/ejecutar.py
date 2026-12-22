#!/usr/bin/env python3
"""Prueba el concentrado y cierre de Aguabán en MySQL efímero, sin red."""
import json
from pathlib import Path
import subprocess
import sys

BASE = Path(__file__).resolve().parent
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql


def main():
    with laboratorio_mysql() as socket:
        proceso = subprocess.run(['php', str(BASE / 'probar.php'), str(socket)], check=True,
                                 capture_output=True, text=True, timeout=60)
        casos = json.loads(proceso.stdout)
    esperados = json.loads((BASE / 'registro.json').read_text())['casos']
    if casos != esperados:
        raise RuntimeError('La prueba ejecutada no coincide con el registro del concentrado.')
    print(f'PASS_AGUABAN_CIERRE {len(casos)} verificaciones con MySQL aislado')


if __name__ == '__main__':
    try:
        main()
    except subprocess.CalledProcessError as error:
        sys.stderr.write(error.stderr or '')
        raise
