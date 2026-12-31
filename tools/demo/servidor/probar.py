"""Comprueba la autorización de documentación en MySQL sin red y sin datos reales."""
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[2] / 'pruebas'))
from aguaban_punto_migracion.ejecutar import laboratorio_mysql

if __name__ == '__main__':
    with laboratorio_mysql() as socket:
        subprocess.run(['php', str(HERE / 'probar.php'), str(socket)], timeout=30, check=True)
