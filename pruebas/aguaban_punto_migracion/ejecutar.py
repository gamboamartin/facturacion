#!/usr/bin/env python3
"""Prueba el esquema de medición con MySQL efímero y un socket privado."""
from contextlib import contextmanager
import json
from pathlib import Path
import subprocess
import tempfile
import time

BASE = Path(__file__).resolve().parent


def espera_servidor(servidor, admin):
    for _ in range(100):
        if subprocess.run([*admin, 'ping'], capture_output=True, timeout=3).returncode == 0:
            return
        if servidor.poll() is not None:
            break
        time.sleep(0.15)
    raise RuntimeError('MySQL efímero no inició.')


def comprueba_casos(socket):
    comando = ['php', str(BASE / 'probar.php'), str(socket)]
    salida = subprocess.check_output(comando, text=True, timeout=60)
    realizados = json.loads(salida)
    esperados = json.loads((BASE / 'registro.json').read_text())['casos']
    if realizados != esperados:
        raise RuntimeError('Las identidades de pruebas no coinciden con el registro.')
    print(f'PASS_AGUABAN_PUNTO_MIGRACION {len(realizados)} casos con MySQL sin red')


@contextmanager
def laboratorio_mysql():
    """Carga el fixture histórico y devuelve un socket privado hasta terminar el ensayo."""
    with tempfile.TemporaryDirectory(prefix='aguaban-punto-qa-') as nombre:
        laboratorio = Path(nombre)
        socket = laboratorio / 'mysql.sock'
        datos = laboratorio / 'datos'
        admin = ['mysqladmin', '--no-defaults', f'--socket={socket}', '-u', 'root']
        cliente = ['mysql', '--no-defaults', f'--socket={socket}', '-u', 'root', '--default-character-set=utf8mb4']
        with (laboratorio / 'mysql.log').open('w+') as log:
            motor = ['mysqld', '--no-defaults', f'--datadir={datos}']
            subprocess.run([*motor, '--initialize-insecure'], stdout=log, stderr=log, check=True, timeout=35)
            servidor = subprocess.Popen(
                [*motor, f'--socket={socket}', '--skip-networking', '--mysqlx=OFF',
                 f'--pid-file={laboratorio / "mysql.pid"}'],
                stdout=log, stderr=log,
            )
            try:
                espera_servidor(servidor, admin)
                for nombre in ('esquema_legado.sql', 'fixture.sql'):
                    subprocess.run(cliente, input=(BASE / nombre).read_text(), text=True, check=True, timeout=15)
                yield socket
            finally:
                if servidor.poll() is None:
                    cierre = subprocess.run([*admin, 'shutdown'], capture_output=True, timeout=15)
                    servidor.wait(timeout=15)
                    if cierre.returncode != 0 or servidor.returncode != 0:
                        raise RuntimeError('No se pudo confirmar el cierre de MySQL efímero.')


def main():
    with laboratorio_mysql() as socket:
        comprueba_casos(socket)


if __name__ == '__main__':
    main()
