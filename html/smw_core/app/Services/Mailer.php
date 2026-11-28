<?php
declare(strict_types=1);

namespace SMW\Services;

use SMW\Core\Config;
use SMW\Core\Logger;
use Throwable;

final class Mailer
{
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger
    ) {
    }

    public function isReady(): bool
    {
        if (!(bool) $this->config->get('mail.configured', false)) {
            return false;
        }
        $fromEmail = trim((string) $this->config->get('mail.from_email', ''));
        if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $transport = (string) $this->config->get('mail.transport', 'smtp');
        if ($transport === 'smtp') {
            $host = trim((string) $this->config->get('mail.smtp_host', ''));
            $pass = (string) $this->config->get('mail.smtp_password', '');
            if ($host === '' || $pass === '' || str_starts_with($pass, 'CHANGE_ME_')) {
                return false;
            }
        }
        return true;
    }

    public function sendVerificationEmail(string $toEmail, string $nickname, string $verifyUrl, int $ttlHours): bool
    {
        $safeNick = htmlspecialchars($nickname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($verifyUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $appName = htmlspecialchars((string) $this->config->get('app.name', 'Super Marta World'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $subject = "{$appName} — Verifica tu correo electrónico";
        $body = "<!DOCTYPE html><html lang=\"es\"><body style=\"font-family:Arial,sans-serif;background:#121629;color:#f4f7ff;padding:24px;\">"
            . "<div style=\"max-width:540px;margin:0 auto;background:#1d2442;border:3px solid #f7c948;padding:24px;border-radius:8px;\">"
            . "<h1 style=\"color:#f7c948;font-size:20px;margin-top:0;\">{$appName}</h1>"
            . "<p>Hola <strong>{$safeNick}</strong>, tu aventura está casi lista.</p>"
            . "<p>Confirma tu dirección de correo pulsando este enlace (caduca en {$ttlHours} horas):</p>"
            . "<p><a href=\"{$safeUrl}\" style=\"display:inline-block;background:#38bdf8;color:#08101e;font-weight:bold;padding:10px 18px;text-decoration:none;border-radius:4px;\">Verificar mi correo</a></p>"
            . "<p style=\"font-size:12px;color:#cbd5e1;word-break:break-all;\">Si el botón no funciona, copia y pega este enlace:<br>{$safeUrl}</p>"
            . "</div></body></html>";

        return $this->sendHtml($toEmail, $subject, $body, 'email_verification');
    }

    public function sendPasswordResetEmail(string $toEmail, string $nickname, string $resetUrl, int $ttlMinutes): bool
    {
        $safeNick = htmlspecialchars($nickname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $appName = htmlspecialchars((string) $this->config->get('app.name', 'Super Marta World'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $subject = "{$appName} — Restablecer contraseña";
        $body = "<!DOCTYPE html><html lang=\"es\"><body style=\"font-family:Arial,sans-serif;background:#121629;color:#f4f7ff;padding:24px;\">"
            . "<div style=\"max-width:540px;margin:0 auto;background:#1d2442;border:3px solid #f7c948;padding:24px;border-radius:8px;\">"
            . "<h1 style=\"color:#f7c948;font-size:20px;margin-top:0;\">{$appName}</h1>"
            . "<p>Hola <strong>{$safeNick}</strong>, hemos recibido una solicitud para restablecer tu contraseña.</p>"
            . "<p>Este enlace es de un solo uso y caduca en {$ttlMinutes} minutos:</p>"
            . "<p><a href=\"{$safeUrl}\" style=\"display:inline-block;background:#4ade80;color:#08101e;font-weight:bold;padding:10px 18px;text-decoration:none;border-radius:4px;\">Crear nueva contraseña</a></p>"
            . "<p style=\"font-size:12px;color:#cbd5e1;\">Si no solicitaste este cambio, ignora este mensaje.</p>"
            . "</div></body></html>";

        return $this->sendHtml($toEmail, $subject, $body, 'password_reset');
    }

    private function sendHtml(string $toEmail, string $subject, string $htmlBody, string $purpose): bool
    {
        if (!$this->isReady()) {
            $this->logger->info("Envío de correo ({$purpose}) pendiente de configuración SMTP/mail real.");
            return false;
        }

        $fromEmail = trim((string) $this->config->get('mail.from_email', ''));
        $fromName = str_replace(["\r", "\n"], '', (string) $this->config->get('app.name', 'Super Marta World'));
        $transport = (string) $this->config->get('mail.transport', 'smtp');

        if ($transport === 'smtp') {
            $host = trim((string) $this->config->get('mail.smtp_host', ''));
            $port = (int) $this->config->get('mail.smtp_port', 587);
            $encryption = (string) $this->config->get('mail.smtp_encryption', 'tls');
            $username = (string) $this->config->get('mail.smtp_username', '');
            $password = (string) $this->config->get('mail.smtp_password', '');

            if ($host === '' || $port <= 0) {
                $this->logger->error("Configuración SMTP incompleta para {$purpose}.");
                return false;
            }

            try {
                return $this->sendViaSmtpSocket($host, $port, $encryption, $username, $password, $fromEmail, $fromName, $toEmail, $subject, $htmlBody);
            } catch (Throwable $e) {
                $this->logger->error("Fallo enviando correo SMTP ({$purpose}).", ['code' => $e->getCode()]);
                return false;
            }
        }

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
            'X-Mailer: SuperMartaWorld-PHP85',
        ];

        $sent = @mail($toEmail, '=?UTF-8?B?' . base64_encode($subject) . '?=', $htmlBody, implode("\r\n", $headers));
        if (!$sent) {
            $this->logger->error("Fallo al invocar mail() en {$purpose}.");
        }
        return (bool) $sent;
    }

    private function sendViaSmtpSocket(
        string $host,
        int $port,
        string $encryption,
        string $username,
        string $password,
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $subject,
        string $htmlBody
    ): bool {
        $remoteTarget = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remoteTarget, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if (!is_resource($socket)) {
            $this->logger->error('No se pudo abrir conexión SMTP.', ['errno' => $errno]);
            return false;
        }

        stream_set_timeout($socket, 15);

        $readResponse = static function ($fp) {
            $data = '';
            while (($line = fgets($fp, 512)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };

        $sendCmd = static function ($fp, string $cmd, array $expectedCodes) use ($readResponse): bool {
            fwrite($fp, $cmd . "\r\n");
            $resp = $readResponse($fp);
            $code = (int) substr($resp, 0, 3);
            return in_array($code, $expectedCodes, true);
        };

        $greeting = $readResponse($socket);
        if ((int) substr($greeting, 0, 3) !== 220) {
            fclose($socket);
            return false;
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        if (!$sendCmd($socket, "EHLO {$ehloHost}", [250])) {
            fclose($socket);
            return false;
        }

        if ($encryption === 'tls') {
            if (!$sendCmd($socket, 'STARTTLS', [220])) {
                fclose($socket);
                return false;
            }
            if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
                fclose($socket);
                return false;
            }
            if (!$sendCmd($socket, "EHLO {$ehloHost}", [250])) {
                fclose($socket);
                return false;
            }
        }

        if ($username !== '') {
            if (!$sendCmd($socket, 'AUTH LOGIN', [334])) {
                fclose($socket);
                return false;
            }
            if (!$sendCmd($socket, base64_encode($username), [334])) {
                fclose($socket);
                return false;
            }
            if (!$sendCmd($socket, base64_encode($password), [235])) {
                fclose($socket);
                return false;
            }
        }

        $cleanFrom = str_replace(["\r", "\n"], '', trim($fromEmail));
        $cleanTo = str_replace(["\r", "\n"], '', trim($toEmail));

        if (!$sendCmd($socket, "MAIL FROM:<{$cleanFrom}>", [250])) {
            fclose($socket);
            return false;
        }
        if (!$sendCmd($socket, "RCPT TO:<{$cleanTo}>", [250, 251])) {
            fclose($socket);
            return false;
        }
        if (!$sendCmd($socket, 'DATA', [354])) {
            fclose($socket);
            return false;
        }

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedBody = base64_encode($htmlBody);
        $wrappedBody = chunk_split($encodedBody, 76, "\r\n");

        $message = "Date: " . date('r') . "\r\n"
            . "From: " . '=?UTF-8?B?' . base64_encode($fromName) . '?=' . " <{$cleanFrom}>\r\n"
            . "To: <{$cleanTo}>\r\n"
            . "Subject: {$encodedSubject}\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . $wrappedBody . "\r\n.";

        if (!$sendCmd($socket, $message, [250])) {
            fclose($socket);
            return false;
        }

        $sendCmd($socket, 'QUIT', [221]);
        fclose($socket);
        return true;
    }
}
