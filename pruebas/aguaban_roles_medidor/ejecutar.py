#!/usr/bin/env python3
"""Verifica asignaciones e integridad de los roles en un MySQL privado."""
import json
from pathlib import Path
import subprocess
import sys

BASE = Path(__file__).resolve().parent
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql


def comprueba_migracion(socket):
    salida = subprocess.check_output(['php', str(BASE / 'probar.php'), str(socket)], text=True, timeout=60)
    casos = json.loads(salida)
    if casos != json.loads((BASE / 'registro.json').read_text())['casos']:
        raise RuntimeError('Identidades de casos de roles inconsistentes con el registro.')
    print(f'PASS_AGUABAN_ROLES_MEDIDOR {len(casos)} casos de migración e integridad', flush=True)


def comprueba_modelo(socket):
    salida = subprocess.check_output(['php', str(BASE / 'probar_modelo.php'), str(socket)], text=True, timeout=60)
    if not salida.strip().startswith('PASS_AGUABAN_ROLES_MODELO'):
        raise RuntimeError('El modelo nativo no confirmó su conjunto de pruebas.')
    print(salida.strip())


if __name__ == '__main__':
    with laboratorio_mysql() as socket:
        comprueba_migracion(socket)
        comprueba_modelo(socket)
