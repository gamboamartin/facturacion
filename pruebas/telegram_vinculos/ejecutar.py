#!/usr/bin/env python3
"""Verifica el ciclo de vínculos con MySQL efímero y un doble del catálogo."""
from pathlib import Path
import subprocess as sp
import tempfile
import time

base = Path(__file__).resolve().parent
sql = base.parent.parent / "tools/migrations/sql/fc_telegram_delegacion_api.sql"
with tempfile.TemporaryDirectory(prefix="telegram-vinculos-") as nombre:
    lab = Path(nombre)
    socket = lab / "mysql.sock"
    datos = lab / "datos"
    with (lab / "mysql.log").open("w+") as log:
        sp.run(["mysqld", "--no-defaults", "--initialize-insecure", f"--datadir={datos}"],
               stdout=log, stderr=log, check=True, timeout=35)
        servidor = sp.Popen(["mysqld", "--no-defaults", f"--datadir={datos}", f"--socket={socket}",
                             "--skip-networking", "--mysqlx=OFF", f"--pid-file={lab / 'mysql.pid'}"],
                            stdout=log, stderr=log)
        admin = ["mysqladmin", "--no-defaults", f"--socket={socket}", "-u", "root"]
        try:
            for _ in range(100):
                if sp.run([*admin, "ping"], capture_output=True).returncode == 0:
                    break
                if servidor.poll() is not None:
                    raise RuntimeError("MySQL aislado no inició.")
                time.sleep(0.15)
            else:
                raise RuntimeError("MySQL aislado no respondió.")
            sp.run(["mysql", "--no-defaults", f"--socket={socket}", "-u", "root", "--default-character-set=utf8mb4"],
                   input=(base / "fixture.sql").read_text() + "\n" + sql.read_text(), text=True, check=True, timeout=15)
            sp.run(["php", str(base / "probar.php"), str(socket)], check=True, timeout=20)
        finally:
            if servidor.poll() is None:
                sp.run([*admin, "shutdown"], capture_output=True, timeout=15)
                servidor.wait(timeout=15)
