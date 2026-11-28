<?php
declare(strict_types=1);

namespace SMW\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Database
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger
    ) {
    }

    public function getConnection(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $host = trim((string) $this->config->get('db.host', ''));
        $port = (int) $this->config->get('db.port', 3306);
        $name = trim((string) $this->config->get('db.name', ''));
        $user = trim((string) $this->config->get('db.user', ''));
        $password = (string) $this->config->get('db.password', '');
        $charset = (string) $this->config->get('db.charset', 'utf8mb4');

        if ($host === '' || $name === '' || $user === '' || str_starts_with($name, 'CHANGE_ME_')) {
            $this->logger->error('Configuración de base de datos incompleta o sin establecer.');
            throw new RuntimeException('La configuración de base de datos no está lista.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            $this->pdo = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
            ]);
            $this->pdo->exec("SET NAMES {$charset}");
            $this->pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            $this->logger->error('Error de conexión con MySQL mediante PDO.', [
                'code' => $e->getCode(),
                'host' => $host,
                'database' => $name,
            ]);
            throw new RuntimeException('No se ha podido conectar con la base de datos.', 0, $e);
        }

        return $this->pdo;
    }

    public function ping(): bool
    {
        try {
            $stmt = $this->getConnection()->query('SELECT 1');
            return $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }
}
