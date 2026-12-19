#!/usr/bin/env python3
"""Prueba el instalador de emisión por socket local en una base efímera."""
import pathlib
import subprocess
import tempfile
import time

base = pathlib.Path(__file__).resolve().parent
with tempfile.TemporaryDirectory(prefix="emision-instalacion-") as nombre:
    lab = pathlib.Path(nombre)
    privado = lab / "srv" / "privado"
    privado.mkdir(parents=True, mode=0o700)
    (privado / "laboratorio").touch()
    socket = lab / "mysql.sock"
    datos = lab / "datos"
    with (lab / "mysql.log").open("w+") as log:
        subprocess.run(["mysqld", "--no-defaults", "--initialize-insecure", f"--datadir={datos}"],
                       stdout=log, stderr=log, check=True, timeout=35)
        servidor = subprocess.Popen(["mysqld", "--no-defaults", f"--datadir={datos}",
                                     f"--socket={socket}", "--skip-networking", "--mysqlx=OFF",
                                     f"--pid-file={lab / 'mysql.pid'}"], stdout=log, stderr=log)
        admin = ["mysqladmin", "--no-defaults", f"--socket={socket}", "-u", "root"]
        try:
            for _ in range(100):
                if subprocess.run([*admin, "ping"], capture_output=True).returncode == 0:
                    break
                if servidor.poll() is not None:
                    raise RuntimeError("MySQL aislado no inició.")
                time.sleep(0.15)
            else:
                raise RuntimeError("MySQL aislado no respondió.")
            subprocess.run(["mysql", "--no-defaults", f"--socket={socket}", "-u", "root", "--default-character-set=utf8mb4"],
                           input=(base / "fixture.sql").read_text(), text=True, check=True, timeout=15)
            subprocess.run(["bwrap", "--ro-bind", "/", "/", "--bind", str(lab / "srv"), "/srv", "--dev", "/dev",
                            "--proc", "/proc", "php", str(base / "probar.php"), str(socket)], check=True, timeout=20)
        finally:
            if servidor.poll() is None:
                subprocess.run([*admin, "shutdown"], capture_output=True, timeout=15)
                servidor.wait(timeout=15)
