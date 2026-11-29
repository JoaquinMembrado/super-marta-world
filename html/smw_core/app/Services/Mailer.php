<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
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

    public function sendInvitationEmail(
        string $toEmail,
        string $inviterNickname,
        string $codeDisplay,
        string $inviteUrl,
        ?string $expiresAtUtc,
        int $maxUses
    ): bool {
        if (preg_match('/[\r\n\0]/', $toEmail) === 1) {
            return false;
        }
        $cleanToEmail = trim($toEmail);
        if ($cleanToEmail === '' || strlen($cleanToEmail) > 190 || filter_var($cleanToEmail, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $rawAppName = str_replace(["\r", "\n", "\0"], '', trim((string) $this->config->get('app.name', 'Super Marta World')));
        if ($rawAppName === '') {
            $rawAppName = 'Super Marta World';
        }
        $rawNick = str_replace(["\r", "\n", "\0"], '', trim($inviterNickname));
        if ($rawNick === '') {
            $rawNick = 'Un jugador';
        }

        $safeAppName = htmlspecialchars($rawAppName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeNick = htmlspecialchars($rawNick, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCode = htmlspecialchars($codeDisplay, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeInviteUrl = htmlspecialchars($inviteUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $baseUrl = rtrim((string) $this->config->get('app.url', 'https://www.super-marta-world.com'), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://www.super-marta-world.com';
        }
        $registerUrl = $baseUrl . '/register';
        $safeRegisterUrl = htmlspecialchars($registerUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $expirationText = 'Sin caducidad';
        if ($expiresAtUtc !== null && trim($expiresAtUtc) !== '') {
            try {
                $tzName = trim((string) $this->config->get('app.timezone', 'Europe/Madrid'));
                $targetTz = new DateTimeZone($tzName !== '' ? $tzName : 'Europe/Madrid');
                $dtUtc = new DateTimeImmutable($expiresAtUtc, new DateTimeZone('UTC'));
                $expirationText = $dtUtc->setTimezone($targetTz)->format('d/m/Y H:i');
            } catch (Throwable) {
                $expirationText = $expiresAtUtc . ' UTC';
            }
        }
        $safeExpiration = htmlspecialchars($expirationText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $usesText = $maxUses === 1 ? '1 uso disponible' : "{$maxUses} usos disponibles";
        $safeUsesText = htmlspecialchars($usesText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $subject = "{$rawAppName} — ¡{$rawNick} te ha invitado a jugar!";
        $body = "<!DOCTYPE html><html lang=\"es\"><body style=\"font-family:Arial,sans-serif;background:#121629;color:#f4f7ff;padding:24px;margin:0;\">"
            . "<div style=\"max-width:540px;margin:0 auto;background:#1d2442;border:3px solid #f7c948;padding:24px;border-radius:8px;\">"
            . "<h1 style=\"color:#f7c948;font-size:21px;margin-top:0;margin-bottom:12px;\">{$safeAppName}</h1>"
            . "<p style=\"line-height:1.55;\">¡Hola! <strong>{$safeNick}</strong> te ha invitado a unirte a la aventura en <strong>{$safeAppName}</strong>.</p>"
            . "<p style=\"line-height:1.55;\">Pulsa el botón para entrar directamente al registro con tu invitación ya completada:</p>"
            . "<p style=\"margin:20px 0;\"><a href=\"{$safeInviteUrl}\" style=\"display:inline-block;background:#38bdf8;color:#08101e;font-weight:bold;padding:12px 20px;text-decoration:none;border-radius:6px;\">Aceptar invitación y crear mi personaje</a></p>"
            . "<div style=\"background:#0b0f1f;border:2px solid #3b4b80;border-radius:6px;padding:14px;margin:18px 0;text-align:center;\">"
            . "<div style=\"font-size:12px;color:#cbd5e1;margin-bottom:6px;\">Tu código de invitación (también puedes introducirlo manualmente en <a href=\"{$safeRegisterUrl}\" style=\"color:#38bdf8;\">super-marta-world.com/register</a>):</div>"
            . "<div style=\"font-family:'Courier New',Courier,monospace;font-size:20px;font-weight:bold;color:#f7c948;letter-spacing:1px;\">{$safeCode}</div>"
            . "</div>"
            . "<p style=\"font-size:13px;color:#cbd5e1;line-height:1.5;\"><strong>Caducidad:</strong> {$safeExpiration} &middot; <strong>Capacidad:</strong> {$safeUsesText}</p>"
            . "<p style=\"font-size:12px;color:#cbd5e1;word-break:break-all;line-height:1.5;\">Si el botón no funciona, copia y pega este enlace en tu navegador:<br>{$safeInviteUrl}</p>"
            . "<hr style=\"border:0;border-top:1px solid #334155;margin:18px 0;\">"
            . "<p style=\"font-size:11px;color:#94a3b8;line-height:1.5;margin-bottom:0;\">Si no esperabas este mensaje, puedes ignorarlo con tranquilidad. Por privacidad, {$safeAppName} no almacena tu dirección de correo electrónico salvo que decidas registrarte.</p>"
            . "</div></body></html>";

        return $this->sendHtml($cleanToEmail, $subject, $body, 'invitation_email');
    }

    /**
     * Envía una alerta administrativa estructurada al correo del super-admin.
     * Por privacidad de menores, nunca acepta ni incluye texto libre de sugerencias,
     * correos de jugadores, fechas de nacimiento ni contraseñas/tokens.
     *
     * @param array<string, string> $structuredMeta Pares etiqueta => valor ya sanitizados
     */
    public function sendAdminAlertEmail(
        string $toEmail,
        string $adminDisplayName,
        string $severity,
        string $categoryLabel,
        string $title,
        string $summaryBody,
        string $actionPath,
        array $structuredMeta = []
    ): bool {
        if (preg_match('/[\r\n\0]/', $toEmail) === 1) {
            return false;
        }
        $cleanToEmail = trim($toEmail);
        if ($cleanToEmail === '' || strlen($cleanToEmail) > 190 || filter_var($cleanToEmail, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $rawAppName = str_replace(["\r", "\n", "\0"], '', trim((string) $this->config->get('app.name', 'Super Marta World')));
        if ($rawAppName === '') {
            $rawAppName = 'Super Marta World';
        }
        $rawTitle = str_replace(["\r", "\n", "\0"], ' ', trim($title));
        $rawTitle = mb_substr($rawTitle !== '' ? $rawTitle : 'Nueva alerta administrativa', 0, 140, 'UTF-8');

        $sevClean = in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info';
        $sevBadgeLabel = match ($sevClean) {
            'critical' => 'CRÍTICA',
            'warning' => 'AVISO',
            default => 'INFO',
        };
        $sevColor = match ($sevClean) {
            'critical' => '#dc2626',
            'warning' => '#d97706',
            default => '#0284c7',
        };

        $cleanActionPath = str_replace(["\r", "\n", "\0"], '', trim($actionPath));
        if ($cleanActionPath === '' || ($cleanActionPath !== '/merengue' && !str_starts_with($cleanActionPath, '/merengue/'))) {
            $cleanActionPath = '/merengue/notifications';
        }

        $baseUrl = rtrim((string) $this->config->get('app.url', 'https://www.super-marta-world.com'), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://www.super-marta-world.com';
        }
        $actionFullUrl = $baseUrl . $cleanActionPath;

        $safeAppName = htmlspecialchars($rawAppName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeAdmin = htmlspecialchars(trim($adminDisplayName) !== '' ? $adminDisplayName : 'Administrador', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCat = htmlspecialchars($categoryLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeTitle = htmlspecialchars($rawTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeBody = htmlspecialchars(mb_substr(trim($summaryBody), 0, 500, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($actionFullUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $metaRowsHtml = '';
        foreach ($structuredMeta as $metaLabel => $metaValue) {
            $k = htmlspecialchars(mb_substr((string) $metaLabel, 0, 60, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $v = htmlspecialchars(mb_substr((string) $metaValue, 0, 140, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($k !== '' && $v !== '') {
                $metaRowsHtml .= "<tr><td style=\"padding:6px 10px;color:#94a3b8;font-size:13px;border-bottom:1px solid #1e293b;\">{$k}</td>"
                    . "<td style=\"padding:6px 10px;color:#f8fafc;font-size:13px;font-weight:bold;border-bottom:1px solid #1e293b;\">{$v}</td></tr>";
            }
        }

        $metaTableHtml = $metaRowsHtml !== ''
            ? "<table role=\"presentation\" style=\"width:100%;border-collapse:collapse;background:#0f172a;border:1px solid #334155;border-radius:6px;margin:16px 0;\">{$metaRowsHtml}</table>"
            : '';

        $subject = "[Merengue Admin · {$sevBadgeLabel}] {$rawTitle}";
        $html = "<!DOCTYPE html><html lang=\"es\"><body style=\"font-family:Arial,sans-serif;background:#0b1120;color:#e2e8f0;padding:24px;margin:0;\">"
            . "<div style=\"max-width:560px;margin:0 auto;background:#111827;border:1px solid #334155;border-top:4px solid {$sevColor};padding:24px;border-radius:8px;\">"
            . "<div style=\"font-size:12px;color:#94a3b8;margin-bottom:8px;\">Merengue Admin &middot; {$safeAppName}</div>"
            . "<div style=\"margin-bottom:12px;\">"
            . "<span style=\"display:inline-block;background:{$sevColor};color:#ffffff;font-size:11px;font-weight:bold;padding:3px 8px;border-radius:4px;letter-spacing:0.04em;\">{$sevBadgeLabel}</span> "
            . "<span style=\"display:inline-block;background:#1e293b;color:#cbd5e1;font-size:11px;font-weight:bold;padding:3px 8px;border-radius:4px;\">{$safeCat}</span>"
            . "</div>"
            . "<h1 style=\"color:#f8fafc;font-size:19px;margin:0 0 10px;\">{$safeTitle}</h1>"
            . "<p style=\"color:#cbd5e1;font-size:14px;line-height:1.55;margin:0 0 14px;\">Hola <strong>{$safeAdmin}</strong>, {$safeBody}</p>"
            . $metaTableHtml
            . "<p style=\"margin:20px 0;\"><a href=\"{$safeUrl}\" style=\"display:inline-block;background:#4f46e5;color:#ffffff;font-weight:bold;padding:11px 18px;text-decoration:none;border-radius:6px;\">Abrir en Merengue Admin</a></p>"
            . "<p style=\"font-size:12px;color:#94a3b8;word-break:break-all;line-height:1.45;\">Enlace directo:<br>{$safeUrl}</p>"
            . "<hr style=\"border:0;border-top:1px solid #1e293b;margin:18px 0;\">"
            . "<p style=\"font-size:11px;color:#64748b;line-height:1.5;margin:0;\">Por protección de menores y privacidad, este correo contiene únicamente metadatos estructurados y nunca incluye texto libre ni datos sensibles. Revisa el detalle completo tras iniciar sesión en /merengue.</p>"
            . "</div></body></html>";

        return $this->sendHtml($cleanToEmail, $subject, $html, 'admin_alert');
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

        $cleanFrom = str_replace(["\r", "\n", "\0"], '', trim($fromEmail));
        $cleanTo = str_replace(["\r", "\n", "\0"], '', trim($toEmail));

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
