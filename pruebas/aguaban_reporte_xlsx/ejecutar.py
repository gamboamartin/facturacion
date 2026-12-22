#!/usr/bin/env python3
"""Prueba libros XLSX ficticios sin acceso a la aplicación ni a bases de datos."""
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

BASE = Path(__file__).resolve().parent

if __name__ == '__main__':
    with TemporaryDirectory(prefix='aguaban-reporte-xlsx-') as carpeta:
        salida = subprocess.check_output(['php', str(BASE / 'probar.php'), carpeta], text=True, timeout=60)
    casos = json.loads(salida)
    if casos != json.loads((BASE / 'registro.json').read_text())['casos']:
        raise RuntimeError('Identidades de casos XLSX inconsistentes con el registro.')
    print(f'PASS_AGUABAN_REPORTE_XLSX {len(casos)} casos de exportación y reapertura', flush=True)
