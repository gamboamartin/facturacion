"""Prueba sin red el aislamiento PHP y el recorrido de documentación sobre vistas reales."""
import json
import os
from pathlib import Path
import subprocess
import sys

RAIZ = Path(__file__).resolve().parents[2]
DEMO = RAIZ / 'tools' / 'demo'


def ejecutar():
    casos = json.loads(Path(__file__).with_name('registro.json').read_text())['casos']
    servidor = subprocess.run([sys.executable, str(DEMO / 'servidor/probar.py')], cwd=RAIZ,
                              check=True, text=True, timeout=70, capture_output=True)
    if 'PASS_DEMO_DOCUMENTACION' not in servidor.stdout:
        raise RuntimeError('Faltan verificaciones de aislamiento.')
    salida = subprocess.run(['node', '--test', '--test-reporter=spec', *sorted(str(p) for p in (DEMO / 'test').glob('*.test.js'))],
                            cwd=RAIZ, env=os.environ.copy(), text=True, timeout=90, capture_output=True)
    if (salida.returncode or not all(titulo in salida.stdout for titulo in casos[1:])
            or f'ℹ pass {len(casos)-1}' not in salida.stdout):
        raise RuntimeError('Falló la prueba local del ejecutor de documentación.')
    print('PASS_DEMO_DOCUMENTACION', len(casos), 'casos')


if __name__ == '__main__':
    ejecutar()
