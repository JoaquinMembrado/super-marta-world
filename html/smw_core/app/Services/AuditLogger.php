<?php
declare(strict_types=1);

namespace SMW\Services;

use JsonException;
use SMW\Core\Database;
use SMW\Core\Logger;
use Throwable;

final class AuditLogger
{
    public function __construct(
        private readonly Database $database,
        private readonly Logger $logger
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function log(
        ?int $actorUserId,
        string $action,
        ?string $targetType = null,
        ?string $targetId = null,
        array $metadata = [],
        ?string $ipAddress = null
    ): void {
        $sanitizedMeta = $this->sanitizeMetadata($metadata);
        $json = null;

        if ($sanitizedMeta !== []) {
            try {
                $json = json_encode($sanitizedMeta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            } catch (JsonException) {
                $json = null;
            }
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'INSERT INTO audit_logs (actor_user_id, action, target_type, target_id, metadata_json, ip_address)
                 VALUES (:actor_id, :action, :target_type, :target_id, :meta, :ip)'
            );
            $stmt->execute([
                'actor_id' => $actorUserId,
                'action' => mb_substr(trim($action), 0, 64),
                'target_type' => $targetType !== null ? mb_substr($targetType, 0, 32) : null,
                'target_id' => $targetId !== null ? mb_substr($targetId, 0, 64) : null,
                'meta' => $json,
                'ip' => $ipAddress !== null ? mb_substr(trim($ipAddress), 0, 45) : null,
            ]);
        } catch (Throwable $e) {
            $this->logger->error('No se pudo registrar evento en audit_logs.', ['action' => $action]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $data): array
    {
        $forbiddenKeys = ['password', 'password_hash', 'token', 'token_hash', 'secret', 'smtp_password'];
        $clean = [];

        foreach ($data as $key => $value) {
            $lowerKey = mb_strtolower((string) $key, 'UTF-8');
            if (in_array($lowerKey, $forbiddenKeys, true) || str_contains($lowerKey, 'token') || str_contains($lowerKey, 'password')) {
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->sanitizeMetadata($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
