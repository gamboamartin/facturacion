#!/usr/bin/env python3
"""Prueba el catálogo de Control Consumo con el laboratorio MySQL de Aguabán."""
import json
from pathlib import Path
import subprocess
import sys

BASE = Path(__file__).resolve().parent
sys.path.insert(0, str(BASE.parent))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql


if __name__ == '__main__':
    with laboratorio_mysql() as socket:
        salida = subprocess.check_output(['php', str(BASE / 'probar.php'), str(socket)], text=True, timeout=60)
        casos = json.loads(salida)
        if casos != json.loads((BASE / 'registro.json').read_text())['casos']:
            raise RuntimeError('Identidades de los casos de Control Consumo inconsistentes.')
        print(f'PASS_CC_MEDIDOR {len(casos)} casos con MySQL privado')
