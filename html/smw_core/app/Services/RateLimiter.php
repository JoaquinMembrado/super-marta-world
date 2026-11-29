<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use SMW\Core\Config;
use SMW\Core\Database;

final class RateLimiter
{
    public function __construct(
        private readonly Database $database,
        private readonly Config $config
    ) {
    }

    /**
     * Comprueba sin incrementar el contador si el bucket ya está bloqueado.
     *
     * @return array{blocked: bool, retry_after: int}
     */
    public function checkBlocked(string $action, string $identifier): array
    {
        $bucketKey = hash('sha256', $action . '|' . mb_strtolower(trim($identifier), 'UTF-8'));
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);

        $stmt = $this->database->getConnection()->prepare(
            'SELECT blocked_until FROM rate_limits WHERE bucket_key = :bucket LIMIT 1'
        );
        $stmt->execute(['bucket' => $bucketKey]);
        $blockedUntilRaw = $stmt->fetchColumn();
        $stmt->closeCursor();

        if (!is_string($blockedUntilRaw) || trim($blockedUntilRaw) === '') {
            return ['blocked' => false, 'retry_after' => 0];
        }

        $blockedUntil = new DateTimeImmutable($blockedUntilRaw, $utc);
        if ($blockedUntil > $now) {
            return [
                'blocked' => true,
                'retry_after' => max(1, $blockedUntil->getTimestamp() - $now->getTimestamp()),
            ];
        }

        return ['blocked' => false, 'retry_after' => 0];
    }

    /**
     * @param array{max_hits?: int, window_seconds?: int, block_seconds?: int}|null $defaultRule
     * @return array{allowed: bool, retry_after: int}
     */
    public function checkAndHit(string $action, string $identifier, ?array $defaultRule = null): array
    {
        $fallback = is_array($defaultRule) ? $defaultRule : [
            'max_hits' => 10,
            'window_seconds' => 600,
            'block_seconds' => 600,
        ];

        $rule = (array) $this->config->get("rate_limits.{$action}", $fallback);

        $maxHits = max(1, (int) ($rule['max_hits'] ?? ($fallback['max_hits'] ?? 10)));
        $windowSeconds = max(10, (int) ($rule['window_seconds'] ?? ($fallback['window_seconds'] ?? 600)));
        $blockSeconds = max(10, (int) ($rule['block_seconds'] ?? ($fallback['block_seconds'] ?? 600)));

        $bucketKey = hash('sha256', $action . '|' . mb_strtolower(trim($identifier), 'UTF-8'));
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $nowStr = $now->format('Y-m-d H:i:s');
        $windowExpiresStr = $now->modify("+{$windowSeconds} seconds")->format('Y-m-d H:i:s');
        $blockUntilStr = $now->modify("+{$blockSeconds} seconds")->format('Y-m-d H:i:s');

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $cleanupStmt = $pdo->prepare(
                'DELETE FROM rate_limits WHERE window_expires_at < :now AND (blocked_until IS NULL OR blocked_until < :now2) LIMIT 50'
            );
            $cleanupStmt->execute(['now' => $nowStr, 'now2' => $nowStr]);

            $selectStmt = $pdo->prepare(
                'SELECT id, hits, window_expires_at, blocked_until FROM rate_limits WHERE bucket_key = :bucket FOR UPDATE'
            );
            $selectStmt->execute(['bucket' => $bucketKey]);
            $row = $selectStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO rate_limits (bucket_key, hits, window_expires_at, blocked_until, updated_at)
                     VALUES (:bucket, 1, :win_exp, NULL, :now)'
                );
                $insertStmt->execute([
                    'bucket' => $bucketKey,
                    'win_exp' => $windowExpiresStr,
                    'now' => $nowStr,
                ]);
                $pdo->commit();
                return ['allowed' => true, 'retry_after' => 0];
            }

            $blockedUntil = isset($row['blocked_until']) && is_string($row['blocked_until'])
                ? new DateTimeImmutable($row['blocked_until'], $utc)
                : null;

            if ($blockedUntil !== null && $blockedUntil > $now) {
                $pdo->commit();
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $blockedUntil->getTimestamp() - $now->getTimestamp()),
                ];
            }

            $windowExpires = new DateTimeImmutable((string) $row['window_expires_at'], $utc);
            if ($windowExpires <= $now) {
                $resetStmt = $pdo->prepare(
                    'UPDATE rate_limits
                     SET hits = 1, window_expires_at = :win_exp, blocked_until = NULL, updated_at = :now
                     WHERE id = :id'
                );
                $resetStmt->execute([
                    'win_exp' => $windowExpiresStr,
                    'now' => $nowStr,
                    'id' => (int) $row['id'],
                ]);
                $pdo->commit();
                return ['allowed' => true, 'retry_after' => 0];
            }

            $newHits = (int) $row['hits'] + 1;
            if ($newHits > $maxHits) {
                $blockStmt = $pdo->prepare(
                    'UPDATE rate_limits
                     SET hits = :hits, blocked_until = :block_until, updated_at = :now
                     WHERE id = :id'
                );
                $blockStmt->execute([
                    'hits' => $newHits,
                    'block_until' => $blockUntilStr,
                    'now' => $nowStr,
                    'id' => (int) $row['id'],
                ]);
                $pdo->commit();
                return ['allowed' => false, 'retry_after' => $blockSeconds];
            }

            $incStmt = $pdo->prepare(
                'UPDATE rate_limits SET hits = :hits, updated_at = :now WHERE id = :id'
            );
            $incStmt->execute([
                'hits' => $newHits,
                'now' => $nowStr,
                'id' => (int) $row['id'],
            ]);
            $pdo->commit();

            return ['allowed' => true, 'retry_after' => 0];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
