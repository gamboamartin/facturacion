<?php
declare(strict_types=1);
// Carga únicamente las tres dependencias probadas; nunca configuración privada.
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$vendor = realpath($input['vendor']);
$mailer = realpath($input['mailer_source']);
if (!$vendor || !$mailer || !is_dir($mailer) || !preg_match('/^(?:tls:\/\/)?127\.0\.0\.1$/D', $input['host'])
    || !is_int($input['port']) || $input['port'] < 1024 || $input['port'] > 65535) {
    throw new RuntimeException('FIXTURE_LOCAL_REQUERIDO');
}
spl_autoload_register(static function (string $class) use ($mailer): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    if (str_starts_with($class, $prefix)) {
        $name = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z]+$/D', $name)) require $mailer.'/'.$name.'.php';
    }
});
require $vendor.'/gamboa.martin/errores/src/errores.php';
require $vendor.'/gamboa.martin/notificaciones/src/_mail.php';
use PHPMailer\PHPMailer\PHPMailer;
use gamboamartin\notificaciones\mail\_mail;
use gamboamartin\errores\errores;

// Identificación del release por sus fuentes oficiales, sin modificar el vendor.
foreach ($input['release_source_sha256'] as $file => $expected) {
    if (!in_array($file, ['PHPMailer.php', 'SMTP.php', 'Exception.php'], true)
        || hash_file('sha256', $mailer.'/'.$file) !== $expected) {
        throw new RuntimeException('FUENTE_NO_COINCIDE_CON_RELEASE_REGISTRADO');
    }
}
if (count($input['release_source_sha256']) !== 3) throw new RuntimeException('RELEASE_NO_IDENTIFICADO');
if ((new ReflectionClass(PHPMailer::class))->getFileName() !== $mailer.'/PHPMailer.php') {
    throw new RuntimeException('FUENTE_CARGADA_DISTINTA_DEL_RELEASE_VERIFICADO');
}
$_SESSION = [];
$adjuntos = array_map(static fn(array $a): array => [
    'doc_documento_ruta_absoluta' => $a['path'], 'not_adjunto_name_out' => $a['name']
], $input['attachments']);
$mensaje = (object)[
    'not_emisor_host' => $input['host'], 'not_emisor_port' => $input['port'],
    'not_emisor_user_name' => $input['user'], 'not_emisor_password' => $input['password'],
    'not_emisor_email' => 'emisor@example.test', 'not_receptor_email' => $input['to'] ?? 'receptor@example.test',
    'not_receptor_alias' => 'Recepción ficticia', 'not_mensaje_asunto' => 'Prueba local: información de pago',
    'not_mensaje_mensaje' => '<p>Pago ficticio &amp; descripción UTF-8: México.</p>'
];
$out = ['version_constant' => PHPMailer::VERSION, 'runtime_source' => (new ReflectionClass(PHPMailer::class))->getFileName(), 'release' => $input['release'], 'mode' => $input['mode']];
try {
    if ($input['mode'] === 'wrapper') {
        $result = (new _mail())->envia($mensaje, $adjuntos, ['copia@example.test'], ['oculta@example.test']);
        $out['sent'] = $result instanceof PHPMailer;
        $out['handled_error'] = is_array($result) && ($result['error'] ?? null) === 1
            && ($result['mensaje_limpio'] ?? null) === 'Error al enviar mensaje' && errores::$error;
        if ($result instanceof PHPMailer) $out['mailer'] = $result->Mailer;
    } else {
        $mail = new PHPMailer(true);
        $mail->isSMTP(); $mail->Host = $input['host']; $mail->Port = $input['port'];
        $mail->SMTPAuth = true; $mail->Username = $input['user']; $mail->Password = $input['password'];
        $mail->AuthType = 'PLAIN'; $mail->Timeout = 4; $mail->Timelimit = 4;
        $mail->SMTPSecure = $input['secure'] === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->setFrom('emisor@example.test', 'Emisor ficticio');
        $mail->addAddress('primero@example.test', 'Primer receptor'); $mail->addAddress('segundo@example.test');
        $mail->addCC('copia@example.test'); $mail->addBCC('oculta@example.test');
        $mail->CharSet = 'UTF-8'; $mail->isHTML(true);
        $mail->Subject = $mensaje->not_mensaje_asunto; $mail->Body = $mensaje->not_mensaje_mensaje;
        $mail->AltBody = 'Pago ficticio. México.';
        foreach ($input['attachments'] as $attachment) {
            $type = $input['mime_type'] ?? '';
            $mail->addAttachment($attachment['path'], $attachment['name'], PHPMailer::ENCODING_BASE64, $type);
        }
        $out['sent'] = $mail->send(); $out['handled_error'] = false;
    }
} catch (Throwable $e) {
    $out['sent'] = false; $out['exception_class'] = get_class($e);
}
$out['session_persisted'] = session_status() !== PHP_SESSION_NONE;
echo json_encode($out, JSON_THROW_ON_ERROR);
