<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use SMW\Core\Config;
use SMW\Core\Database;

final class InvitationService
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit
    ) {
    }

    public static function normalizeCode(string $rawCode): string
    {
        $upper = strtoupper(trim($rawCode));
        return preg_replace('/[^A-Z0-9-]/', '', $upper) ?? '';
    }

    public static function hashCode(string $normalizedCode): string
    {
        return hash('sha256', $normalizedCode);
    }

    /**
     * @return array{ok: bool, error?: string, code_display?: string}
     */
    public function createInvitation(int $userId, int $maxUses, ?int $ttlDays, ?string $ipAddress = null): array
    {
        $maxActive = max(1, (int) $this->config->get('invitations.max_active_per_user', 10));
        $maxTotal = max($maxActive, (int) $this->config->get('invitations.max_total_per_user', 25));
        $maxUsesLimit = max(1, (int) $this->config->get('invitations.max_uses_per_code', 5));
        $allowNoExp = (bool) $this->config->get('invitations.allow_no_expiration', true);
        $maxTtlDays = max(1, (int) $this->config->get('invitations.max_ttl_days', 90));

        if ($maxUses < 1 || $maxUses > $maxUsesLimit) {
            return ['ok' => false, 'error' => "El número de usos debe estar entre 1 y {$maxUsesLimit}."];
        }

        $expiresAtStr = null;
        if ($ttlDays === null) {
            if (!$allowNoExp) {
                return ['ok' => false, 'error' => 'La invitación requiere una fecha de caducidad.'];
            }
        } else {
            if ($ttlDays < 1 || $ttlDays > $maxTtlDays) {
                return ['ok' => false, 'error' => "La caducidad debe estar entre 1 y {$maxTtlDays} días."];
            }
            $expiresAtStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify("+{$ttlDays} days")
                ->format('Y-m-d H:i:s');
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $activeStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM invitations
                 WHERE inviter_user_id = :uid AND status = 'active'
                   AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())"
            );
            $activeStmt->execute(['uid' => $userId]);
            if ((int) $activeStmt->fetchColumn() >= $maxActive) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "Has alcanzado el máximo de {$maxActive} invitaciones activas."];
            }

            $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM invitations WHERE inviter_user_id = :uid');
            $totalStmt->execute(['uid' => $userId]);
            if ((int) $totalStmt->fetchColumn() >= $maxTotal) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "Has alcanzado el límite total de {$maxTotal} invitaciones generadas."];
            }

            $codeDisplay = $this->generateUniqueCode($pdo);
            $codeHash = self::hashCode($codeDisplay);

            $insStmt = $pdo->prepare(
                "INSERT INTO invitations (code_hash, code_display, inviter_user_id, max_uses, usage_count, expires_at, status, created_at)
                 VALUES (:hash, :display, :uid, :max_uses, 0, :expires_at, 'active', UTC_TIMESTAMP())"
            );
            $insStmt->execute([
                'hash' => $codeHash,
                'display' => $codeDisplay,
                'uid' => $userId,
                'max_uses' => $maxUses,
                'expires_at' => $expiresAtStr,
            ]);

            $invId = (int) $pdo->lastInsertId();
            $pdo->commit();

            $this->audit->log($userId, 'invitation_created', 'invitation', (string) $invId, [
                'max_uses' => $maxUses,
                'has_expiration' => $expiresAtStr !== null,
            ], $ipAddress);

            return ['ok' => true, 'code_display' => $codeDisplay];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function revokeInvitation(int $userId, int $invitationId, ?string $ipAddress = null): array
    {
        if (!(bool) $this->config->get('invitations.allow_creator_revoke', true)) {
            return ['ok' => false, 'error' => 'La revocación de invitaciones no está habilitada.'];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, inviter_user_id, code_display, status FROM invitations WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $invitationId]);
            $inv = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($inv) || (int) $inv['inviter_user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No se ha encontrado la invitación indicada.'];
            }

            if ((string) $inv['status'] === 'revoked') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Esta invitación ya estaba revocada.'];
            }

            $upd = $pdo->prepare(
                "UPDATE invitations
                 SET status = 'revoked', revoked_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $upd->execute(['id' => $invitationId]);

            $this->notifications->notify($pdo, $userId, 'invitation_revoked', [
                'code_display' => (string) $inv['code_display'],
                'invitation_id' => $invitationId,
            ]);

            $pdo->commit();

            $this->audit->log($userId, 'invitation_revoked', 'invitation', (string) $invitationId, [], $ipAddress);
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string, invitation?: array<string, mixed>}
     */
    public function lockAndValidateForRegistration(PDO $pdo, string $rawCode): array
    {
        $normalized = self::normalizeCode($rawCode);
        if ($normalized === '' || strlen($normalized) < 6) {
            return ['ok' => false, 'error' => 'El código de invitación no es válido.'];
        }

        $codeHash = self::hashCode($normalized);
        $stmt = $pdo->prepare(
            'SELECT i.*, u.account_status AS inviter_status
             FROM invitations i
             INNER JOIN users u ON u.id = i.inviter_user_id
             WHERE i.code_hash = :hash
             FOR UPDATE'
        );
        $stmt->execute(['hash' => $codeHash]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($inv)) {
            return ['ok' => false, 'error' => 'El código de invitación no existe o no es válido.'];
        }

        if ((string) $inv['inviter_status'] === 'suspended') {
            return ['ok' => false, 'error' => 'Este código de invitación no está disponible actualmente.'];
        }

        $status = (string) $inv['status'];
        if ($status === 'revoked') {
            return ['ok' => false, 'error' => 'Este código de invitación ha sido revocado.'];
        }

        if ($status === 'exhausted' || (int) $inv['usage_count'] >= (int) $inv['max_uses']) {
            return ['ok' => false, 'error' => 'Este código de invitación ya ha agotado sus usos disponibles.'];
        }

        if ($inv['expires_at'] !== null) {
            $nowUtc = (new DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            if ((string) $inv['expires_at'] <= $nowUtc) {
                $updExp = $pdo->prepare("UPDATE invitations SET status = 'expired' WHERE id = :id AND status = 'active'");
                $updExp->execute(['id' => (int) $inv['id']]);
                return ['ok' => false, 'error' => 'Este código de invitación ha caducado.'];
            }
        }

        if ($status !== 'active') {
            return ['ok' => false, 'error' => 'Este código de invitación no está activo.'];
        }

        return ['ok' => true, 'invitation' => $inv];
    }

    public function consumeInvitation(
        PDO $pdo,
        int $invitationId,
        int $inviterUserId,
        int $invitedUserId,
        string $invitedNickname
    ): void {
        $insUse = $pdo->prepare(
            'INSERT INTO invitation_uses (invitation_id, invited_user_id, inviter_user_id, used_at)
             VALUES (:inv_id, :invited_id, :inviter_id, UTC_TIMESTAMP())'
        );
        $insUse->execute([
            'inv_id' => $invitationId,
            'invited_id' => $invitedUserId,
            'inviter_id' => $inviterUserId,
        ]);

        $updInv = $pdo->prepare(
            "UPDATE invitations
             SET usage_count = usage_count + 1,
                 status = CASE WHEN usage_count + 1 >= max_uses THEN 'exhausted' ELSE status END
             WHERE id = :id"
        );
        $updInv->execute(['id' => $invitationId]);

        // Vincular automáticamente como amigos al invitador y al nuevo jugador (orden canónico)
        if ($inviterUserId !== $invitedUserId) {
            $minId = min($inviterUserId, $invitedUserId);
            $maxId = max($inviterUserId, $invitedUserId);
            $insFriend = $pdo->prepare(
                'INSERT IGNORE INTO friendships (user_a_id, user_b_id, created_at)
                 VALUES (:user_a, :user_b, UTC_TIMESTAMP())'
            );
            $insFriend->execute(['user_a' => $minId, 'user_b' => $maxId]);
        }

        $this->notifications->notify($pdo, $inviterUserId, 'invitation_used', [
            'actor_nickname' => $invitedNickname,
            'invitation_id' => $invitationId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByCreator(int $userId): array
    {
        $nowUtc = (new DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $syncExp = $this->database->getConnection()->prepare(
            "UPDATE invitations
             SET status = 'expired'
             WHERE inviter_user_id = :uid AND status = 'active' AND expires_at IS NOT NULL AND expires_at <= :now_utc"
        );
        $syncExp->execute(['uid' => $userId, 'now_utc' => $nowUtc]);

        $stmt = $this->database->getConnection()->prepare(
            'SELECT id, code_display, max_uses, usage_count, expires_at, status, created_at, revoked_at
             FROM invitations
             WHERE inviter_user_id = :uid
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['uid' => $userId]);
        $invitations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $usesStmt = $this->database->getConnection()->prepare(
            'SELECT iu.invitation_id, iu.used_at, u.nickname, u.player_id
             FROM invitation_uses iu
             INNER JOIN users u ON u.id = iu.invited_user_id
             WHERE iu.inviter_user_id = :uid
             ORDER BY iu.used_at DESC'
        );
        $usesStmt->execute(['uid' => $userId]);
        $allUses = $usesStmt->fetchAll(PDO::FETCH_ASSOC);

        $usesByInvitation = [];
        foreach ($allUses as $use) {
            $invId = (int) $use['invitation_id'];
            $usesByInvitation[$invId][] = [
                'nickname' => (string) $use['nickname'],
                'player_id' => (string) $use['player_id'],
                'used_at' => (string) $use['used_at'],
            ];
        }

        foreach ($invitations as &$inv) {
            $inv['uses'] = $usesByInvitation[(int) $inv['id']] ?? [];
        }
        unset($inv);

        return $invitations;
    }

    private function generateUniqueCode(PDO $pdo): string
    {
        $maxIdx = strlen(self::ALPHABET) - 1;
        $check = $pdo->prepare('SELECT 1 FROM invitations WHERE code_hash = :hash LIMIT 1');

        for ($i = 0; $i < 25; $i++) {
            $part1 = '';
            $part2 = '';
            for ($k = 0; $k < 4; $k++) {
                $part1 .= self::ALPHABET[random_int(0, $maxIdx)];
                $part2 .= self::ALPHABET[random_int(0, $maxIdx)];
            }
            $code = "SMW-{$part1}-{$part2}";
            $check->execute(['hash' => self::hashCode($code)]);
            if ($check->fetchColumn() === false) {
                return $code;
            }
        }

        throw new RuntimeException('No se ha podido generar un código de invitación único.');
    }
}
