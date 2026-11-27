<?php
declare(strict_types=1);

namespace SMW\Core;

use RuntimeException;

final class Config
{
    /** @var array<string, mixed> */
    private array $items;

    /**
     * @param array<string, mixed> $items
     */
    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public static function load(string $configDir): self
    {
        $examplePath = rtrim($configDir, '/') . '/config.example.php';
        if (!is_file($examplePath)) {
            throw new RuntimeException('No se encuentra el archivo de configuración base.');
        }

        /** @var array<string, mixed> $base */
        $base = require $examplePath;
        if (!is_array($base)) {
            throw new RuntimeException('El archivo de configuración base no devolvió un array válido.');
        }

        $localPath = rtrim($configDir, '/') . '/config.local.php';
        if (is_file($localPath)) {
            /** @var mixed $local */
            $local = require $localPath;
            if (is_array($local)) {
                $base = self::mergeRecursiveDistinct($base, $local);
            }
        }

        return new self($base);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $current = $this->items;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    public function env(): string
    {
        $env = (string) $this->get('app.env', 'production');
        return in_array($env, ['development', 'production'], true) ? $env : 'production';
    }

    public function isProduction(): bool
    {
        return $this->env() === 'production';
    }

    public function isDebug(): bool
    {
        return !$this->isProduction() && (bool) $this->get('app.debug', false);
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function mergeRecursiveDistinct(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (
                is_array($value)
                && array_key_exists($key, $base)
                && is_array($base[$key])
                && !array_is_list($value)
                && !array_is_list($base[$key])
            ) {
                $base[$key] = self::mergeRecursiveDistinct($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
