<?php
declare(strict_types=1);

namespace SMW\Core;

final class Request
{
    private string $method;
    private string $path;

    /** @var array<string, mixed> */
    private array $query;

    /** @var array<string, mixed> */
    private array $post;

    /** @var array<string, string> */
    private array $headers;

    private string $remoteAddr;
    private string $ipAddress;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<int, string> $trustedProxies
     */
    public function __construct(
        string $method,
        string $uri,
        array $query = [],
        array $post = [],
        array $headers = [],
        string $ipAddress = '0.0.0.0',
        array $trustedProxies = []
    ) {
        $this->method = strtoupper(trim($method));
        $this->path = self::normalizePath($uri);
        $this->query = $query;
        $this->post = $post;

        $normalizedHeaders = [];
        foreach ($headers as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $normalizedHeaders[strtolower($k)] = (string) $v;
            }
        }
        $this->headers = $normalizedHeaders;

        $this->remoteAddr = self::normalizeIp($ipAddress) ?? '0.0.0.0';
        $this->ipAddress = self::resolveClientIpFromContext($this->remoteAddr, $this->headers, $trustedProxies);
    }

    /**
     * @param array<int, string> $trustedProxies
     */
    public static function fromGlobals(array $trustedProxies = []): self
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_scalar($value)) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = (string) $value;
            }
        }

        return new self(
            $method,
            $uri,
            is_array($_GET) ? $_GET : [],
            is_array($_POST) ? $_POST : [],
            $headers,
            $remoteAddr,
            $trustedProxies
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $val = $this->query[$key] ?? null;
        return is_scalar($val) ? (string) $val : $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function postString(string $key, string $default = ''): string
    {
        $val = $this->post[$key] ?? null;
        return is_scalar($val) ? (string) $val : $default;
    }

    public function ip(): string
    {
        return $this->ipAddress;
    }

    public function remoteAddr(): string
    {
        return $this->remoteAddr;
    }

    /**
     * Resuelve la IP del cliente aplicando una lista explícita de proxies confiables.
     * Si $trustedProxies está vacía o REMOTE_ADDR no pertenece a ella, devuelve siempre REMOTE_ADDR.
     *
     * @param array<int, string> $trustedProxies
     */
    public function resolveClientIp(array $trustedProxies = []): string
    {
        return self::resolveClientIpFromContext($this->remoteAddr, $this->headers, $trustedProxies);
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        $forwardedProto = strtolower($this->headers['x-forwarded-proto'] ?? '');
        return $forwardedProto === 'https';
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $lower = strtolower($name);
        return $this->headers[$lower] ?? $default;
    }

    /**
     * Decodifica el cuerpo JSON de una petición API si es válido.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function normalizePath(string $uri): string
    {
        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $path = is_string($parsedPath) ? $parsedPath : '/';

        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $scriptDir = str_replace('\\', '/', dirname($scriptName));
        if ($scriptDir !== '/' && $scriptDir !== '.' && $scriptDir !== '' && str_starts_with($path, $scriptDir)) {
            $path = substr($path, strlen($scriptDir));
        }

        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * Valida y normaliza una dirección IPv4 o IPv6 mediante inet_pton/inet_ntop.
     */
    public static function normalizeIp(?string $ip): ?string
    {
        if ($ip === null) {
            return null;
        }
        $trimmed = trim($ip);
        if ($trimmed === '' || strlen($trimmed) > 45) {
            return null;
        }
        if (filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = @inet_pton($trimmed);
        if ($packed === false) {
            return null;
        }
        $normalized = @inet_ntop($packed);
        return is_string($normalized) && $normalized !== '' ? $normalized : $trimmed;
    }

    /**
     * Anonimiza una dirección IP respetando su familia:
     * - IPv4: enmascara a /24 poniendo el último octeto a 0 (a.b.c.0).
     * - IPv6: conserva los primeros 48 bits y pone a cero los 80 bits restantes (/48).
     */
    public static function anonymizeIp(?string $ip): ?string
    {
        $normalized = self::normalizeIp($ip);
        if ($normalized === null) {
            return null;
        }

        $packed = @inet_pton($normalized);
        if ($packed === false) {
            return null;
        }

        $len = strlen($packed);
        if ($len === 4) {
            // IPv4 /24
            $packed[3] = "\x00";
            $result = @inet_ntop($packed);
            return is_string($result) ? $result : null;
        }

        if ($len === 16) {
            // IPv6 /48: conservar 6 primeros bytes (48 bits) y poner a 0 los 10 restantes
            $masked = substr($packed, 0, 6) . str_repeat("\x00", 10);
            $result = @inet_ntop($masked);
            return is_string($result) ? $result : null;
        }

        return null;
    }

    /**
     * Comprueba si una IP pertenece a una lista de IPs exactas o rangos CIDR (IPv4 e IPv6).
     *
     * @param array<int, string> $trustedProxies
     */
    public static function isTrustedProxy(string $ip, array $trustedProxies): bool
    {
        if ($trustedProxies === []) {
            return false;
        }

        $cleanIp = self::normalizeIp($ip);
        if ($cleanIp === null) {
            return false;
        }

        $ipBin = @inet_pton($cleanIp);
        if ($ipBin === false) {
            return false;
        }

        foreach ($trustedProxies as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $rule = trim($entry);
            if ($rule === '') {
                continue;
            }

            if (!str_contains($rule, '/')) {
                $normRule = self::normalizeIp($rule);
                if ($normRule !== null && $normRule === $cleanIp) {
                    return true;
                }
                continue;
            }

            [$subnet, $prefixStr] = explode('/', $rule, 2);
            $normSubnet = self::normalizeIp($subnet);
            if ($normSubnet === null || !ctype_digit($prefixStr)) {
                continue;
            }

            $subnetBin = @inet_pton($normSubnet);
            if ($subnetBin === false || strlen($subnetBin) !== strlen($ipBin)) {
                continue;
            }

            $maxBits = strlen($ipBin) * 8;
            $prefixLen = (int) $prefixStr;
            if ($prefixLen < 0 || $prefixLen > $maxBits) {
                continue;
            }

            if (self::binaryIpInCidr($ipBin, $subnetBin, $prefixLen)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $headers
     * @param array<int, string> $trustedProxies
     */
    private static function resolveClientIpFromContext(string $remoteAddr, array $headers, array $trustedProxies): string
    {
        if ($trustedProxies === [] || !self::isTrustedProxy($remoteAddr, $trustedProxies)) {
            return $remoteAddr;
        }

        // 1. Cloudflare CF-Connecting-IP cuando REMOTE_ADDR es un proxy confiable
        $cfIp = self::normalizeIp($headers['cf-connecting-ip'] ?? null);
        if ($cfIp !== null) {
            return $cfIp;
        }

        // 2. X-Forwarded-For: recorrer de derecha a izquierda para obtener el cliente más externo no confiable
        $xffRaw = $headers['x-forwarded-for'] ?? '';
        if (trim($xffRaw) !== '') {
            $parts = array_map('trim', explode(',', $xffRaw));
            $validIps = [];
            foreach ($parts as $part) {
                $norm = self::normalizeIp($part);
                if ($norm !== null) {
                    $validIps[] = $norm;
                }
            }

            if ($validIps !== []) {
                for ($i = count($validIps) - 1; $i >= 0; $i--) {
                    if (!self::isTrustedProxy($validIps[$i], $trustedProxies)) {
                        return $validIps[$i];
                    }
                }
                return $validIps[0];
            }
        }

        return $remoteAddr;
    }

    private static function binaryIpInCidr(string $ipBin, string $subnetBin, int $prefixLen): bool
    {
        $fullBytes = intdiv($prefixLen, 8);
        $remainingBits = $prefixLen % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }
}
