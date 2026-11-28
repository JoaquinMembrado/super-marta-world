<?php
declare(strict_types=1);

namespace SMW\Security;

use SMW\Core\Config;

final class SessionManager
{
    public function __construct(private readonly Config $config)
    {
    }

    public function start(bool $isHttps): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $name = (string) $this->config->get('security.session_name', 'SMW_SESSID');
        $lifetime = max(300, (int) $this->config->get('security.session_lifetime', 86400));
        $httponly = (bool) $this->config->get('security.session_cookie_httponly', true);
        $samesite = (string) $this->config->get('security.session_cookie_samesite', 'Lax');
        if (!in_array($samesite, ['Lax', 'Strict', 'None'], true)) {
            $samesite = 'Lax';
        }

        $secureCookie = $isHttps || $this->config->isProduction();

        session_name($name);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => $secureCookie,
            'httponly' => $httponly,
            'samesite' => $samesite,
        ]);

        session_start();

        $now = time();
        if (!isset($_SESSION['_smw_initiated_at'])) {
            $_SESSION['_smw_initiated_at'] = $now;
            $_SESSION['_smw_last_active'] = $now;
        } else {
            $lastActive = (int) ($_SESSION['_smw_last_active'] ?? $now);
            if (($now - $lastActive) > $lifetime) {
                $this->resetSession();
                $_SESSION['_smw_initiated_at'] = $now;
            }
            $_SESSION['_smw_last_active'] = $now;
        }
    }

    public function regenerate(bool $deleteOldSession = true): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($deleteOldSession);
            $_SESSION['_smw_regenerated_at'] = time();
        }
    }

    public function resetSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                (string) session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => (string) ($params['samesite'] ?: 'Lax'),
                ]
            );
        }
        session_destroy();
        session_start();
    }

    public function setFlash(string $key, mixed $value): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (!isset($_SESSION['_smw_flash']) || !is_array($_SESSION['_smw_flash'])) {
            $_SESSION['_smw_flash'] = [];
        }
        $_SESSION['_smw_flash'][$key] = $value;
    }

    public function pullFlash(string $key, mixed $default = null): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $default;
        }
        if (!isset($_SESSION['_smw_flash']) || !is_array($_SESSION['_smw_flash'])) {
            return $default;
        }
        if (!array_key_exists($key, $_SESSION['_smw_flash'])) {
            return $default;
        }
        $val = $_SESSION['_smw_flash'][$key];
        unset($_SESSION['_smw_flash'][$key]);
        return $val;
    }
}
