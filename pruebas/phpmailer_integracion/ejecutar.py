#!/usr/bin/env python3
"""SMTP real exclusivo loopback. No importa configuración de aplicación ni usa correo externo."""
from pathlib import Path
from email import policy
from email.parser import BytesParser
from email.utils import getaddresses
import base64
import hashlib
import json
import os
import secrets
import socket
import ssl
import subprocess
import tempfile
import threading

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
XML = b'<?xml version="1.0" encoding="UTF-8"?><QA>No es comprobante fiscal</QA>'
PDF = b'%PDF-1.4\n% PDF ficticio local QA\n%%EOF\n'


class SMTPFicticio:
    """Servidor mínimo, sin relay: conserva sólo un mensaje ficticio en memoria."""

    def __init__(self, cert, key, user, password, *, implicit=True, reject_auth=False,
                 reject_rcpt=False, starttls=True, inject=False):
        self.implicit, self.reject_auth, self.reject_rcpt = implicit, reject_auth, reject_rcpt
        self.starttls, self.inject = starttls, inject
        self.user, self.password = user, password
        self.context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        self.context.minimum_version = ssl.TLSVersion.TLSv1_2
        self.context.load_cert_chain(cert, key)
        self.socket = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self.socket.bind(('127.0.0.1', 0))
        self.socket.listen(1)
        self.socket.settimeout(.2)
        self.port = self.socket.getsockname()[1]
        self.stop = threading.Event()
        self.connection = None
        self.encrypted = self.authenticated = self.auth_attempted = False
        self.auth_method = None
        self.recipients, self.messages = [], []
        self.error = None
        self.thread = threading.Thread(target=self.serve, daemon=True)

    def __enter__(self):
        self.thread.start()
        return self

    def __exit__(self, *args):
        self.stop.set()
        if self.connection:
            try:
                self.connection.shutdown(socket.SHUT_RDWR)
            except OSError:
                pass
            self.connection.close()
        self.socket.close()
        self.thread.join(5)
        assert not self.thread.is_alive(), 'Servidor SMTP local no cerró'

    def send(self, line):
        self.connection.sendall(line.encode('ascii') + b'\r\n')

    def line(self):
        data = bytearray()
        while not data.endswith(b'\n'):
            chunk = self.connection.recv(1)
            if not chunk:
                return b''
            data.extend(chunk)
            if len(data) > 2_000_000:
                raise ValueError('Límite de mensaje QA')
        return bytes(data)

    def credentials(self, user, password):
        self.auth_attempted = True
        valid = user == self.user and password == self.password and not self.reject_auth
        self.authenticated = valid
        self.send('235 2.7.0 OK' if valid else '535 5.7.8 Authentication rejected by QA')

    def serve(self):
        try:
            while not self.stop.is_set():
                try:
                    self.connection, peer = self.socket.accept()
                    assert peer[0] == '127.0.0.1'
                    break
                except socket.timeout:
                    continue
            if self.stop.is_set():
                return
            self.connection.settimeout(6)
            if self.implicit:
                self.connection = self.context.wrap_socket(self.connection, server_side=True)
                self.encrypted = True
            self.send('220 localhost QA SMTP, no relay')
            while not self.stop.is_set():
                raw = self.line()
                if not raw:
                    break
                command = raw.decode('ascii', errors='strict').strip()
                verb, _, argument = command.partition(' ')
                if verb in ('EHLO', 'HELO'):
                    self.send('250-localhost')
                    if self.starttls and not self.encrypted:
                        self.send('250-STARTTLS')
                    self.send('250-AUTH LOGIN PLAIN')
                    self.send('250 SIZE 2000000')
                elif verb == 'STARTTLS':
                    if not self.starttls:
                        self.send('454 TLS not available in QA')
                        continue
                    self.send('220 Ready for TLS')
                    if self.inject:
                        # Datos fuera del túnel no deben interpretarse como respuesta TLS.
                        self.send('250 Untrusted response before TLS')
                    self.connection = self.context.wrap_socket(self.connection, server_side=True)
                    self.encrypted = True
                elif verb == 'AUTH':
                    assert self.encrypted, 'Credenciales enviadas sin TLS'
                    self.auth_method, _, initial = argument.partition(' ')
                    if self.auth_method == 'LOGIN':
                        self.send('334 VXNlcm5hbWU6')
                        username = base64.b64decode(self.line().strip()).decode()
                        self.send('334 UGFzc3dvcmQ6')
                        password = base64.b64decode(self.line().strip()).decode()
                        self.credentials(username, password)
                    elif self.auth_method == 'PLAIN':
                        if not initial:
                            self.send('334 ')
                            initial = self.line().strip()
                        fields = base64.b64decode(initial).split(b'\x00')
                        self.credentials(fields[-2].decode(), fields[-1].decode())
                    else:
                        raise AssertionError('AUTH QA no soportado')
                elif verb == 'MAIL':
                    assert self.authenticated and self.encrypted
                    self.send('250 Sender OK')
                elif verb == 'RCPT':
                    if self.reject_rcpt:
                        self.send('550 5.1.1 Recipient rejected by QA')
                    else:
                        self.recipients.append(argument)
                        self.send('250 Recipient OK')
                elif verb == 'DATA':
                    assert self.authenticated and self.encrypted
                    self.send('354 End with dot')
                    lines = []
                    while True:
                        line = self.line()
                        if line == b'.\r\n':
                            break
                        assert line, 'DATA truncado'
                        lines.append(line[1:] if line.startswith(b'..') else line)
                    self.messages.append(b''.join(lines))
                    self.send('250 Message captured locally, not delivered')
                elif verb == 'QUIT':
                    self.send('221 Bye')
                    break
                elif verb in ('RSET', 'NOOP'):
                    self.send('250 OK')
                else:
                    raise AssertionError('Comando SMTP inesperado')
        except (OSError, ValueError, AssertionError) as error:
            # Rechazos TLS/cliente cerrado son esperados en los casos negativos.
            self.error = type(error).__name__


def certificate(directory, name):
    cert, key = directory / (name + '.crt'), directory / (name + '.key')
    subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
                    '-subj', '/CN=localhost', '-addext', 'subjectAltName=DNS:localhost,IP:127.0.0.1',
                    '-keyout', str(key), '-out', str(cert)], stdout=subprocess.DEVNULL,
                   stderr=subprocess.PIPE, check=True, timeout=15)
    key.chmod(0o600)
    return cert, key


def invoke(vendor, cert, smtp, attachments, *, registry=None, mailer_source=None, mode='wrapper', starttls=False, **extra):
    registry = registry or json.loads((HERE / 'registro.json').read_text())
    mailer_source = Path(mailer_source or os.environ['QA_CORREO_PHPMAILER_741']).resolve(strict=True)
    data = {'vendor': str(vendor), 'mailer_source': str(mailer_source), 'host': ('tls://' if starttls else '') + '127.0.0.1',
            'port': smtp.port, 'user': smtp.user, 'password': smtp.password,
            'mode': mode, 'secure': 'tls' if starttls else 'ssl', 'attachments': attachments,
            'release_source_sha256': registry['release_source_sha256'], 'release': registry['version'], **extra}
    p = subprocess.run(['php', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
                        '-d', 'openssl.cafile=' + str(cert), '-d', 'default_socket_timeout=5',
                        '-d', 'allow_url_fopen=0', str(HERE / 'enviar.php')],
                       input=json.dumps(data), capture_output=True, text=True, timeout=20)
    assert p.returncode == 0 and not p.stderr, 'Cliente PHP falló: ' + p.stderr
    out = json.loads(p.stdout)
    assert out['release'] == registry['version'] and out['version_constant'] == registry['version_constant_upstream']
    assert not out['session_persisted']
    assert Path(out['runtime_source']).resolve() == mailer_source / 'PHPMailer.php'
    return out


def mime(smtp, names=('factura.xml', 'factura.pdf'), recipients=3):
    assert smtp.encrypted and smtp.authenticated and smtp.error is None
    assert len(smtp.messages) == 1 and len(smtp.recipients) == recipients
    expected_to = ['primero@example.test', 'segundo@example.test'] if recipients == 4 else ['receptor@example.test']
    envelope = {entry.split('<', 1)[1].split('>', 1)[0] for entry in smtp.recipients}
    assert envelope == set(expected_to + ['copia@example.test', 'oculta@example.test'])
    message = BytesParser(policy=policy.default).parsebytes(smtp.messages[0])
    assert str(message['Subject']) == 'Prueba local: información de pago'
    assert message['Bcc'] is None, 'BCC no debe publicarse en encabezados'
    assert [address for _, address in getaddresses(message.get_all('To', []))] == expected_to
    assert [address for _, address in getaddresses(message.get_all('Cc', []))] == ['copia@example.test']
    assert 'oculta@example.test' not in str(message['To']) + str(message['Cc'])
    parts = list(message.iter_attachments())
    assert [p.get_filename() for p in parts] == list(names)
    assert [p.get_payload(decode=True) for p in parts] == [XML, PDF]
    assert [p.get_content_type() for p in parts] == ['text/xml', 'application/pdf']
    assert all(p['Content-Transfer-Encoding'].lower() == 'base64' for p in parts)
    bodies = [p.get_content() for p in message.walk() if p.get_content_type() in ('text/plain', 'text/html')]
    assert len(bodies) == 2 and all('México' in body for body in bodies)
    return message


def main(*, registry_path=None, vendor=None, mailer_source=None, output_name='phpmailer_integracion.json', emit_report=True):
    registry = json.loads(Path(registry_path or HERE / 'registro.json').read_text())
    vendor = Path(vendor or os.environ.get('FUENTE_VENDOR') or os.environ.get('QA_VENDOR') or ROOT / 'vendor').resolve(strict=True)
    mailer_source = Path(mailer_source or os.environ['QA_CORREO_PHPMAILER_741']).resolve(strict=True)
    assert Path(output_name).name == output_name, 'Nombre de informe inválido'
    def source_path(name):
        relative = Path(name).relative_to('vendor')
        return mailer_source / relative.name if relative.parts[:2] == ('phpmailer', 'phpmailer') else vendor / relative
    for name in registry['fuentes']:
        assert source_path(name).is_file(), 'Falta fuente ' + name
    def source_hashes():
        return {name: hashlib.sha256(source_path(name).read_bytes()).hexdigest()
                for name in registry['fuentes']}
    before = source_hashes()
    results = []
    with tempfile.TemporaryDirectory(prefix='qa-phpmailer-local-') as tmp:
        directory = Path(tmp)
        cert, key = certificate(directory, 'smtp')
        other_cert, _ = certificate(directory, 'otro')
        (directory / 'factura.xml').write_bytes(XML)
        (directory / 'factura.pdf').write_bytes(PDF)
        attachments = [{'path': str(directory / n), 'name': n} for n in ['factura.xml', 'factura.pdf']]
        user, password = 'qa-local', secrets.token_urlsafe(24)

        def server(**options):
            return SMTPFicticio(cert, key, user, password, **options)

        def success(name, *, direct=False, starttls=False, special=False):
            files = [dict(a) for a in attachments]
            if special:
                files[0]['name'] = 'folio\\"QA.xml'
            with server(implicit=not starttls) as smtp:
                result = invoke(vendor, cert, smtp, files, registry=registry, mailer_source=mailer_source, mode='api' if direct else 'wrapper', starttls=starttls)
                assert result['sent'] and not result['handled_error']
                mime(smtp, names=(files[0]['name'], 'factura.pdf'), recipients=4 if direct else 3)
                assert smtp.auth_method == ('PLAIN' if direct else 'LOGIN')
                results.append(name)

        success(registry['casos'][0])
        success(registry['casos'][1], starttls=True)
        success(registry['casos'][2], direct=True)
        for name, options, extra in [
            (registry['casos'][3], {'reject_auth': True}, {}),
            (registry['casos'][4], {'reject_rcpt': True}, {}),
            (registry['casos'][5], {}, {'untrusted': True}),
            (registry['casos'][6], {}, {'missing': True}),
            (registry['casos'][7], {}, {'invalid_to': True}),
        ]:
            files = attachments if not extra.get('missing') else [{'path': str(directory / 'ausente.xml'), 'name': 'ausente.xml'}]
            with server(**options) as smtp:
                result = invoke(vendor, other_cert if extra.get('untrusted') else cert, smtp, files,
                                registry=registry, mailer_source=mailer_source,
                                **({'to': 'direccion-invalida'} if extra.get('invalid_to') else {}))
                assert not result['sent'] and result['handled_error']
                assert not smtp.messages
                if extra.get('untrusted'):
                    assert not smtp.auth_attempted
                results.append(name)
        for index, options in [(8, {'starttls': False}), (9, {'inject': True})]:
            with server(implicit=False, **options) as smtp:
                result = invoke(vendor, cert, smtp, attachments, registry=registry, mailer_source=mailer_source, mode='api', starttls=True)
                assert not result['sent'] and not smtp.messages and not smtp.auth_attempted
                results.append(registry['casos'][index])
        with server() as smtp:
            result = invoke(vendor, cert, smtp, attachments, registry=registry, mailer_source=mailer_source, mode='api', mime_type='application/pdf\r\nX-QA-Inyectado: yes')
            assert result['sent'] and len(smtp.messages) == 1
            message = BytesParser(policy=policy.default).parsebytes(smtp.messages[0])
            assert all(part['X-QA-Inyectado'] is None for part in message.walk())
            results.append(registry['casos'][10])
        success(registry['casos'][11], direct=True, special=True)
    assert results == registry['casos'] and len(results) == registry['casos_previstos']
    hashes = source_hashes()
    assert hashes == before, 'Una fuente cambió durante las pruebas'
    report = {'estado': registry.get('estado_esperado', 'PASS_PHPMAILER_SMTP_LOCAL'), 'phpmailer_source': str(mailer_source), 'version': registry['version'],
              'version_constant_upstream': registry['version_constant_upstream'],
              'casos_ejecutados': len(results), 'casos': results, 'fuentes_sha256': hashes,
              'smtp_bind': '127.0.0.1', 'tls_verificado': True, 'correos_externos': 0,
              'fuentes_inmutables': True,
              'configuracion_privada_cargada': False, 'operaciones_bd_pac': 0}
    output = ROOT / 'pruebas/resultados'
    output.mkdir(parents=True, exist_ok=True)
    (output / output_name).write_text(json.dumps(report, ensure_ascii=False, indent=2) + '\n')
    if emit_report:
        print(json.dumps(report, ensure_ascii=False))
    return report


if __name__ == '__main__':
    main()
