#!/usr/bin/env python3
"""Contratos de autorización excepcional con MariaDB real exclusivamente sintética."""
import hashlib,json,os,subprocess,sys
from pathlib import Path
root=Path(__file__).resolve().parents[2]
try:
    reg=json.loads(Path(__file__).with_name('registro.json').read_text())
    sha=lambda n:hashlib.sha256((root/n).read_bytes()).hexdigest()
    before={n:sha(n) for n in reg['fuentes']}
    secret=Path(os.environ['QA_AUTORIZACION_SECRET_FILE'])
    if secret.stat().st_mode&0o077:raise RuntimeError('La credencial QA necesita permisos privados.')
    cfg=json.loads(secret.read_text());env=dict(os.environ)
    env.update(QA_AUTORIZACION_DSN=cfg['dsn'],QA_AUTORIZACION_USER=cfg['user'],QA_AUTORIZACION_PASSWORD=cfg['password'])
    p=subprocess.run(['php','-d','display_errors=stderr','-d','zend.exception_ignore_args=1',str(Path(__file__).with_name('integracion.php'))],cwd=root,env=env,capture_output=True,text=True,timeout=120)
    evidence=root/'pruebas/resultados/autorizacion_excepcional.json'
    evidence.parent.mkdir(parents=True,exist_ok=True)
    evidence.write_text(json.dumps({'codigo':p.returncode,'salida':p.stdout,'errores':p.stderr},ensure_ascii=False,indent=2))
    evidence.chmod(0o600)
    if p.returncode or p.stderr:raise RuntimeError('Integración fallida; revisar pruebas/resultados/autorizacion_excepcional.json en la copia aislada.')
    out=json.loads(p.stdout)
    if out['casos']!=reg['casos'] or len(out['casos'])!=reg['casos_previstos'] or not out['limpieza_confirmada']:raise RuntimeError('Casos o limpieza incompletos.')
    if before!={n:sha(n) for n in reg['fuentes']}:raise RuntimeError('Las fuentes cambiaron durante ejecución.')
    out['fuentes_sha256']=before
    print(json.dumps(out,ensure_ascii=False));print('PASS_AUTORIZACION_EXCEPCIONAL')
except (KeyError,ValueError,OSError,RuntimeError,subprocess.TimeoutExpired) as e:
    print(str(e),file=sys.stderr);sys.exit(1)
