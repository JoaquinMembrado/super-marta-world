<?php
declare(strict_types=1);

namespace SMW\Core;

use ErrorException;
use Throwable;

final class ErrorHandler
{
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger
    ) {
    }

    public function register(): void
    {
        ini_set('display_errors', $this->config->isDebug() ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }

            $exception = new ErrorException($message, 0, $severity, $file, $line);
            $this->logger->exception($exception, ['handler' => 'error']);

            if ($this->config->isDebug()) {
                return false;
            }

            return true;
        });

        set_exception_handler(function (Throwable $e): void {
            $this->handleUncaughtException($e);
        });

        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $fatal = new ErrorException(
                    (string) ($error['message'] ?? 'Fatal error'),
                    0,
                    (int) $error['type'],
                    (string) ($error['file'] ?? 'unknown'),
                    (int) ($error['line'] ?? 0)
                );
                $this->handleUncaughtException($fatal);
            }
        });
    }

    public function handleUncaughtException(Throwable $e): void
    {
        $this->logger->exception($e, ['handler' => 'exception']);

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }

        $isDebug = $this->config->isDebug();
        $errorView = rtrim((string) $this->config->get('paths.views', ''), '/') . '/pages/error.php';

        if (is_file($errorView)) {
            $statusCode = 500;
            $title = 'Algo ha ocurrido en el camino';
            $publicMessage = 'No hemos podido completar tu petición en este momento. Vuelve a intentarlo más tarde.';
            $debugDetails = $isDebug
                ? $e::class . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine()
                : null;
            require $errorView;
            return;
        }

        echo '<h1>Error interno</h1><p>Vuelve a intentarlo más tarde.</p>';
    }
}
