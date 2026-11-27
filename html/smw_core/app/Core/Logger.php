<?php
declare(strict_types=1);

namespace SMW\Core;

use Throwable;

final class Logger
{
    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3,
    ];

    private string $logDir;
    private bool $enabled;
    private int $minLevel;
    private int $maxFiles;

    public function __construct(Config $config)
    {
        $this->logDir = (string) $config->get('paths.logs', dirname(__DIR__, 2) . '/storage/logs');
        $this->enabled = (bool) $config->get('logging.enabled', true);
        $levelName = strtolower((string) $config->get('logging.level', 'error'));
        $this->minLevel = self::LEVELS[$levelName] ?? self::LEVELS['error'];
        $this->maxFiles = max(1, (int) $config->get('logging.max_files', 30));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        if (!$this->enabled) {
            return;
        }

        $normalizedLevel = strtolower($level);
        $numericLevel = self::LEVELS[$normalizedLevel] ?? self::LEVELS['error'];

        if ($numericLevel < $this->minLevel) {
            return;
        }

        if (!is_dir($this->logDir) && !@mkdir($this->logDir, 0750, true) && !is_dir($this->logDir)) {
            return;
        }

        $sanitizedMessage = $this->sanitizeString($message);
        $sanitizedContext = $this->sanitizeContext($context);

        $entry = [
            'timestamp' => gmdate('c'),
            'level' => strtoupper($normalizedLevel),
            'message' => $sanitizedMessage,
            'context' => $sanitizedContext,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($line)) {
            return;
        }

        $filePath = rtrim($this->logDir, '/') . '/smw-' . gmdate('Y-m-d') . '.log';
        @file_put_contents($filePath, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        $this->rotateOldLogs();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function exception(Throwable $e, array $context = []): void
    {
        $baseContext = [
            'exception' => $e::class,
            'code' => $e->getCode(),
            'file' => $this->sanitizeString($e->getFile()),
            'line' => $e->getLine(),
        ];

        $this->error($e->getMessage(), array_merge($baseContext, $context));
    }

    private function sanitizeString(string $value): string
    {
        $cleaned = preg_replace('/[\r\n]+/', ' ', $value) ?? $value;
        return mb_substr($cleaned, 0, 1000, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sensitiveKeys = [
            'password', 'pass', 'passwd', 'secret', 'token', 'csrf',
            'cookie', 'authorization', 'api_key', 'apikey', 'email',
        ];

        $result = [];
        foreach ($context as $k => $v) {
            $keyStr = (string) $k;
            $lowerKey = strtolower($keyStr);

            $isSensitive = false;
            foreach ($sensitiveKeys as $needle) {
                if (str_contains($lowerKey, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $result[$keyStr] = '[REDACTED]';
                continue;
            }

            if (is_array($v)) {
                $result[$keyStr] = $this->sanitizeContext($v);
            } elseif (is_scalar($v) || $v === null) {
                $result[$keyStr] = is_string($v) ? $this->sanitizeString($v) : $v;
            } else {
                $result[$keyStr] = get_debug_type($v);
            }
        }

        return $result;
    }

    private function rotateOldLogs(): void
    {
        $files = glob(rtrim($this->logDir, '/') . '/smw-*.log');
        if (!is_array($files) || count($files) <= $this->maxFiles) {
            return;
        }

        sort($files);
        $toRemove = array_slice($files, 0, count($files) - $this->maxFiles);
        foreach ($toRemove as $file) {
            @unlink($file);
        }
    }
}
