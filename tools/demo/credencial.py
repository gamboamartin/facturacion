#!/usr/bin/env python3
"""Guardar o retirar una identidad de documentación en el llavero de la sesión."""
import ctypes as c
import json
import re
import sys


def llavero(operacion, instalacion):
    if not re.fullmatch(r'demo-[a-z0-9-]{1,32}', instalacion):
        raise ValueError()
    lib = c.CDLL('libsecret-1.so.0')
    # SECRET_SCHEMA_COMPAT_NETWORK no corresponde a una identidad de documentación.
    lib.secret_schema_new.restype = c.c_void_p
    schema = c.c_void_p(lib.secret_schema_new(
        b'org.freedesktop.Secret.Generic', 0, b'servicio', 0, b'instalacion', 0, None))
    if not schema:
        raise ValueError()
    args = (None, None, b'servicio', b'ivitec-demo', b'instalacion', instalacion.encode(), None)
    try:
        if operacion == 'guardar':
            datos = json.loads(sys.stdin.buffer.read(4097))
            if set(datos) != {'user', 'password'} or not all(isinstance(v, str) and v for v in datos.values()):
                raise ValueError()
            if not lib.secret_password_store_sync(schema, b'default', b'IVITEC Demo - Documentacion',
                                                  json.dumps(datos).encode(), *args):
                raise ValueError()
        elif operacion == 'eliminar':
            if not lib.secret_password_clear_sync(schema, *args):
                raise ValueError()
        elif operacion == 'leer' and not sys.stdout.isatty():
            lib.secret_password_lookup_sync.restype = c.c_void_p
            secreto = c.c_void_p(lib.secret_password_lookup_sync(schema, *args))
            if not secreto:
                raise ValueError()
            try:
                sys.stdout.buffer.write(c.string_at(secreto))
            finally:
                lib.secret_password_free(secreto)
        else:
            raise ValueError()
    finally:
        lib.secret_schema_unref(schema)


if __name__ == '__main__':
    try:
        llavero(*sys.argv[1:])
    except Exception:
        sys.exit('Credencial de documentación no disponible.')
