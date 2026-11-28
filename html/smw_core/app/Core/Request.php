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

    private string $ipAddress;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    public function __construct(
        string $method,
        string $uri,
        array $query = [],
        array $post = [],
        array $headers = [],
        string $ipAddress = '0.0.0.0'
    ) {
        $this->method = strtoupper(trim($method));
        $this->path = self::normalizePath($uri);
        $this->query = $query;
        $this->post = $post;
        $this->headers = $headers;
        $this->ipAddress = filter_var($ipAddress, FILTER_VALIDATE_IP) !== false ? $ipAddress : '0.0.0.0';
    }

    public static function fromGlobals(): self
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
            $remoteAddr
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
}
