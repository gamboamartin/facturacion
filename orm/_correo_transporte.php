<?php

declare (strict_types=1);
namespace gamboamartin\facturacion\models;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
/** La entrada a DATA se acredita por el protocolo, nunca por texto del error. */
final class _correo_smtp extends SMTP
{
    public bool $data_iniciado = false;
    public string $ultimo_codigo = '';
    protected function setError($message, $detail = '', $smtp_code = '', $smtp_code_ex = '')
    {
        if (preg_match('/^[2-5][0-9]{2}$/D', (string) $smtp_code)) {
            $this->ultimo_codigo = (string) $smtp_code;
        }
        parent::setError($message, $detail, $smtp_code, $smtp_code_ex);
    }
    public function data($msg_data)
    {
        $this->data_iniciado = true;
        return parent::data($msg_data);
    }
}
use RuntimeException;
use stdClass;
use Throwable;
/** Adaptador local: nunca serializa excepciones SMTP ni sus argumentos PDO. */
class _correo_transporte
{
    public function preparar(stdClass $mensaje, array $adjuntos): PHPMailer
    {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->setSMTPInstance(new _correo_smtp());
            $mail->SMTPAuth = true;
            $mail->Host = $mensaje->not_emisor_host;
            $mail->Port = (int) $mensaje->not_emisor_port;
            $mail->Username = $mensaje->not_emisor_user_name;
            $mail->Password = $mensaje->not_emisor_password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->SMTPOptions = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]];
            $mail->setFrom($mensaje->not_emisor_email, $mensaje->not_emisor_email);
            $mail->addAddress($mensaje->not_receptor_email, $mensaje->not_receptor_alias);
            $mail->isHTML(true);
            $mail->Subject = $mensaje->not_mensaje_asunto;
            $mail->Body = $mensaje->not_mensaje_mensaje;
            $mail->AltBody = $mensaje->not_mensaje_mensaje;
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';
            foreach ($adjuntos as $adjunto) {
                $mail->addAttachment($adjunto['doc_documento_ruta_absoluta'], $adjunto['not_adjunto_name_out']);
            }
            // MIME y archivos se validan antes de registrar el inicio del transporte.
            if (!$mail->preSend()) {
                throw new RuntimeException();
            }
            return $mail;
        } catch (Throwable) {
            throw new RuntimeException('No se preparó el correo. Revise los destinatarios y los archivos adjuntos.');
        }
    }
    /** Solo escalares públicos; los errores no prueban por sí solos que SMTP no entregó. */
    public function enviar(PHPMailer $mail): array
    {
        $aceptado = false;
        $codigo = '';
        try {
            $aceptado = $mail->postSend();
        } catch (Throwable) {
            // No se incluye Throwable, ErrorInfo, credenciales, asunto ni destinatarios.
        } finally {
            $error = $mail->getSMTPInstance()->getError();
            $smtp = $mail->getSMTPInstance() instanceof _correo_smtp ? $mail->getSMTPInstance()->ultimo_codigo : (string) ($error['smtp_code'] ?? '');
            if (preg_match('/^[2-5][0-9]{2}$/D', $smtp)) {
                $codigo = $smtp;
            }
            try {
                $mail->smtpClose();
            } catch (Throwable) {
            }
        }
        return ['aceptado' => $aceptado, 'codigo_smtp' => $codigo, 'antes_data' => $mail->getSMTPInstance() instanceof _correo_smtp && !$mail->getSMTPInstance()->data_iniciado];
    }
}
