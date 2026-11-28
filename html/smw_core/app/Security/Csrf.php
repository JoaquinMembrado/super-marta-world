<?php
declare(strict_types=1);

namespace SMW\Security;

use SMW\Core\Config;

final class Csrf
{
    private string $key;

    public function __construct(Config $config)
    {
        $this->key = (string) $config->get('security.csrf_token_key', '_smw_csrf_token');
    }

    public function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }

        if (!isset($_SESSION[$this->key]) || !is_string($_SESSION[$this->key]) || strlen($_SESSION[$this->key]) < 32) {
            $_SESSION[$this->key] = bin2hex(random_bytes(32));
        }

        return $_SESSION[$this->key];
    }

    public function field(): string
    {
        $safeKey = htmlspecialchars($this->key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeToken = htmlspecialchars($this->token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<input type="hidden" name="' . $safeKey . '" value="' . $safeToken . '">';
    }

    public function validate(?string $submittedToken): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        $stored = $_SESSION[$this->key] ?? null;
        if (!is_string($stored) || $stored === '') {
            return false;
        }

        return hash_equals($stored, $submittedToken);
    }

    public function verify(?string $submittedToken): bool
    {
        return $this->validate($submittedToken);
    }
}
