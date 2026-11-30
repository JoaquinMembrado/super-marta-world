<?php
declare(strict_types=1);

namespace SMW\Security;

use SMW\Core\Config;

final class SecurityHeaders
{
    public function __construct(private readonly Config $config)
    {
    }

    public function apply(bool $isHttps): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header('Cross-Origin-Resource-Policy: same-origin');

        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            header('Accept-CH: Sec-CH-UA-Mobile, Sec-CH-UA-Platform, Sec-CH-UA-Platform-Version, Sec-CH-UA-Model');
        }

        /** @var array<string, string> $cspDirectives */
        $cspDirectives = (array) $this->config->get('security.csp', []);
        if ($cspDirectives !== []) {
            $parts = [];
            foreach ($cspDirectives as $directive => $value) {
                $parts[] = $directive . ' ' . $value;
            }
            header('Content-Security-Policy: ' . implode('; ', $parts));
        }
    }
}
