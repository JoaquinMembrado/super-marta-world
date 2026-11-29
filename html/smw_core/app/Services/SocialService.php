<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use SMW\Core\Database;

final class SocialService
{
    public function __construct(
        private readonly Database $database,
        private readonly ProfileService $profileService,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    /**
     * @return array{ok: bool, error?: string, result?: array<string, mixed>}
     */
    public function searchByPlayerId(int $viewerId, string $rawPlayerId): array
    {
        $cleanId = strtoupper(trim($rawPlayerId));
        if (preg_match('/^SMW-[A-Z0-9]{6}$/', $cleanId) !== 1) {
            return ['ok' => false, 'error' => 'Introduce un ID de jugador válido con formato SMW-XXXXXX.'];
        }

        $target = $this->profileService->getPublicProfileByPlayerId($cleanId);
        if ($target === null) {
            return ['ok' => false, 'error' => 'No se ha encontrado ningún jugador activo con ese ID.'];
        }

        $targetId = (int) $target['id'];
        $state = $this->resolveRelationState($viewerId, $targetId);
        if ($state === 'unavailable') {
            return ['ok' => false, 'error' => 'No se ha encontrado ningún jugador activo con ese ID.'];
        }

        return [
            'ok' => true,
            'result' => [
                'user_id' => $targetId,
                'player_id' => (string) $target['player_id'],
                'nickname' => (string) $target['nickname'],
                'avatar_url' => (string) $target['avatar_url'],
                'is_self' => $targetId === $viewerId,
                'relation_state' => $state,
            ],
        ];
    }

    public function resolveRelationState(int $viewerId, int $otherUserId): string
    {
        if ($viewerId === $otherUserId) {
            return 'self';
        }

        $pdo = $this->database->getConnection();

        $blkStmt = $pdo->prepare(
            'SELECT blocker_user_id, blocked_user_id FROM user_blocks
             WHERE (blocker_user_id = :a AND blocked_user_id = :b)
                OR (blocker_user_id = :c AND blocked_user_id = :d)
             LIMIT 1'
        );
        $blkStmt->execute(['a' => $viewerId, 'b' => $otherUserId, 'c' => $otherUserId, 'd' => $viewerId]);
        $block = $blkStmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($block)) {
            return (int) $block['blocker_user_id'] === $viewerId ? 'blocked_by_me' : 'unavailable';
        }

        [$minId, $maxId] = self::canonicalPair($viewerId, $otherUserId);
        $frStmt = $pdo->prepare('SELECT 1 FROM friendships WHERE user_a_id = :a AND user_b_id = :b LIMIT 1');
        $frStmt->execute(['a' => $minId, 'b' => $maxId]);
        if ($frStmt->fetchColumn() !== false) {
            return 'friends';
        }

        $reqStmt = $pdo->prepare(
            "SELECT requester_user_id, recipient_user_id FROM friendship_requests
             WHERE status = 'pending'
               AND ((requester_user_id = :u1 AND recipient_user_id = :u2)
                 OR (requester_user_id = :u3 AND recipient_user_id = :u4))
             LIMIT 1"
        );
        $reqStmt->execute(['u1' => $viewerId, 'u2' => $otherUserId, 'u3' => $otherUserId, 'u4' => $viewerId]);
        $pending = $reqStmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($pending)) {
            return (int) $pending['requester_user_id'] === $viewerId ? 'request_sent' : 'request_received';
        }

        return 'none';
    }

    /**
     * @return array{ok: bool, error?: string, info?: string}
     */
    public function sendRequest(int $requesterId, int $recipientId, ?string $ipAddress = null): array
    {
        if ($requesterId === $recipientId) {
            return ['ok' => false, 'error' => 'No puedes enviarte una solicitud de amistad a ti mismo.'];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $uStmt = $pdo->prepare(
                "SELECT id, nickname, player_id FROM users
                 WHERE id = :id AND account_status = 'active' AND email_verified_at IS NOT NULL"
            );
            $uStmt->execute(['id' => $recipientId]);
            $recipient = $uStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($recipient)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'El jugador destinatario no está disponible.'];
            }

            if ($this->hasAnyBlock($pdo, $requesterId, $recipientId)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No es posible enviar una solicitud a este jugador.'];
            }

            [$minId, $maxId] = self::canonicalPair($requesterId, $recipientId);
            $frCheck = $pdo->prepare('SELECT 1 FROM friendships WHERE user_a_id = :a AND user_b_id = :b LIMIT 1');
            $frCheck->execute(['a' => $minId, 'b' => $maxId]);
            if ($frCheck->fetchColumn() !== false) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Ya sois amigos en Super Marta World.'];
            }

            $pendStmt = $pdo->prepare(
                "SELECT id, requester_user_id, recipient_user_id FROM friendship_requests
                 WHERE status = 'pending'
                   AND ((requester_user_id = :u1 AND recipient_user_id = :u2)
                     OR (requester_user_id = :u3 AND recipient_user_id = :u4))
                 FOR UPDATE"
            );
            $pendStmt->execute(['u1' => $requesterId, 'u2' => $recipientId, 'u3' => $recipientId, 'u4' => $requesterId]);
            $existingPending = $pendStmt->fetch(PDO::FETCH_ASSOC);

            if (is_array($existingPending)) {
                if ((int) $existingPending['requester_user_id'] === $requesterId) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Ya tienes una solicitud pendiente enviada a este jugador.'];
                }

                $acceptResult = $this->acceptRequestInternal($pdo, (int) $existingPending['id'], $requesterId, $ipAddress);
                if (!$acceptResult['ok']) {
                    $pdo->rollBack();
                    return $acceptResult;
                }
                $pdo->commit();
                return ['ok' => true, 'info' => 'Este jugador ya te había enviado una solicitud; ¡ahora sois amigos!'];
            }

            $reqActor = $pdo->prepare('SELECT nickname, player_id FROM users WHERE id = :id LIMIT 1');
            $reqActor->execute(['id' => $requesterId]);
            $actor = $reqActor->fetch(PDO::FETCH_ASSOC) ?: ['nickname' => 'Jugador', 'player_id' => ''];

            $ins = $pdo->prepare(
                "INSERT INTO friendship_requests (requester_user_id, recipient_user_id, status, created_at, updated_at)
                 VALUES (:req_id, :rec_id, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())"
            );
            $ins->execute(['req_id' => $requesterId, 'rec_id' => $recipientId]);
            $reqId = (int) $pdo->lastInsertId();

            $this->notifications->notify($pdo, $recipientId, 'friendship_received', [
                'actor_nickname' => (string) $actor['nickname'],
                'actor_player_id' => (string) $actor['player_id'],
                'request_id' => $reqId,
            ]);

            $pdo->commit();
            $this->audit->log($requesterId, 'friendship_request_sent', 'friendship_request', (string) $reqId, [
                'recipient_user_id' => $recipientId,
            ], $ipAddress);

            return ['ok' => true];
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
    public function acceptRequest(int $recipientId, int $requestId, ?string $ipAddress = null): array
    {
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $res = $this->acceptRequestInternal($pdo, $requestId, $recipientId, $ipAddress);
            if (!$res['ok']) {
                $pdo->rollBack();
                return $res;
            }
            $pdo->commit();
            return ['ok' => true];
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
    public function rejectRequest(int $recipientId, int $requestId, ?string $ipAddress = null): array
    {
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, requester_user_id, recipient_user_id, status FROM friendship_requests WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $requestId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($req) || (int) $req['recipient_user_id'] !== $recipientId || (string) $req['status'] !== 'pending') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La solicitud no está disponible o ya fue gestionada.'];
            }

            $upd = $pdo->prepare(
                "UPDATE friendship_requests
                 SET status = 'rejected', responded_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $upd->execute(['id' => $requestId]);
            $pdo->commit();

            $this->audit->log($recipientId, 'friendship_request_rejected', 'friendship_request', (string) $requestId, [], $ipAddress);
            return ['ok' => true];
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
    public function cancelRequest(int $requesterId, int $requestId, ?string $ipAddress = null): array
    {
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, requester_user_id, status FROM friendship_requests WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $requestId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($req) || (int) $req['requester_user_id'] !== $requesterId || (string) $req['status'] !== 'pending') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La solicitud enviada no está pendiente.'];
            }

            $upd = $pdo->prepare(
                "UPDATE friendship_requests
                 SET status = 'cancelled', responded_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $upd->execute(['id' => $requestId]);
            $pdo->commit();

            $this->audit->log($requesterId, 'friendship_request_cancelled', 'friendship_request', (string) $requestId, [], $ipAddress);
            return ['ok' => true];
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
    public function removeFriend(int $userId, int $otherUserId, ?string $ipAddress = null): array
    {
        if ($userId === $otherUserId) {
            return ['ok' => false, 'error' => 'Operación no válida.'];
        }

        [$minId, $maxId] = self::canonicalPair($userId, $otherUserId);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $del = $pdo->prepare('DELETE FROM friendships WHERE user_a_id = :a AND user_b_id = :b');
            $del->execute(['a' => $minId, 'b' => $maxId]);

            if ($del->rowCount() === 0) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No existe amistad activa con este jugador.'];
            }

            $pdo->commit();
            $this->audit->log($userId, 'friendship_removed', 'user', (string) $otherUserId, [], $ipAddress);
            return ['ok' => true];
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
    public function blockUser(int $blockerId, int $targetUserId, ?string $ipAddress = null): array
    {
        if ($blockerId === $targetUserId) {
            return ['ok' => false, 'error' => 'No puedes bloquearte a ti mismo.'];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $uStmt = $pdo->prepare('SELECT id, nickname, player_id FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute(['id' => $targetUserId]);
            $targetUser = $uStmt->fetch(PDO::FETCH_ASSOC);
            $uStmt->closeCursor();
            if (!is_array($targetUser)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'El jugador indicado no existe.'];
            }

            $blockerStmt = $pdo->prepare('SELECT nickname FROM users WHERE id = :id LIMIT 1');
            $blockerStmt->execute(['id' => $blockerId]);
            $blockerNickname = (string) ($blockerStmt->fetchColumn() ?: 'Jugador');
            $blockerStmt->closeCursor();

            $insBlk = $pdo->prepare(
                'INSERT IGNORE INTO user_blocks (blocker_user_id, blocked_user_id, created_at)
                 VALUES (:blocker, :blocked, UTC_TIMESTAMP())'
            );
            $insBlk->execute(['blocker' => $blockerId, 'blocked' => $targetUserId]);
            $insertedBlock = $insBlk->rowCount() > 0;

            [$minId, $maxId] = self::canonicalPair($blockerId, $targetUserId);
            $delFr = $pdo->prepare('DELETE FROM friendships WHERE user_a_id = :a AND user_b_id = :b');
            $delFr->execute(['a' => $minId, 'b' => $maxId]);

            $cancelPend = $pdo->prepare(
                "UPDATE friendship_requests
                 SET status = 'cancelled', responded_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
                 WHERE status = 'pending'
                   AND ((requester_user_id = :u1 AND recipient_user_id = :u2)
                     OR (requester_user_id = :u3 AND recipient_user_id = :u4))"
            );
            $cancelPend->execute(['u1' => $blockerId, 'u2' => $targetUserId, 'u3' => $targetUserId, 'u4' => $blockerId]);

            $pdo->commit();
            $this->audit->log($blockerId, 'user_blocked', 'user', (string) $targetUserId, [], $ipAddress);

            if ($insertedBlock) {
                $this->adminNotifications?->notifySocialUserBlocked(
                    $blockerId,
                    $blockerNickname,
                    $targetUserId,
                    (string) ($targetUser['nickname'] ?? 'Jugador'),
                    (string) ($targetUser['player_id'] ?? '')
                );
            }

            return ['ok' => true];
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
    public function unblockUser(int $blockerId, int $targetUserId, ?string $ipAddress = null): array
    {
        $pdo = $this->database->getConnection();
        $del = $pdo->prepare(
            'DELETE FROM user_blocks WHERE blocker_user_id = :blocker AND blocked_user_id = :blocked'
        );
        $del->execute(['blocker' => $blockerId, 'blocked' => $targetUserId]);

        if ($del->rowCount() === 0) {
            return ['ok' => false, 'error' => 'Este jugador no figura en tu lista de bloqueos.'];
        }

        $this->audit->log($blockerId, 'user_unblocked', 'user', (string) $targetUserId, [], $ipAddress);
        return ['ok' => true];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFriends(int $userId): array
    {
        $stmt = $this->database->getConnection()->prepare(
            "SELECT f.created_at AS friends_since,
                    u.id, u.player_id, u.nickname, u.avatar_key
             FROM friendships f
             INNER JOIN users u
               ON u.id = CASE WHEN f.user_a_id = :uid THEN f.user_b_id ELSE f.user_a_id END
             WHERE (f.user_a_id = :uid2 OR f.user_b_id = :uid3)
               AND u.account_status = 'active'
             ORDER BY u.nickname ASC"
        );
        $stmt->execute(['uid' => $userId, 'uid2' => $userId, 'uid3' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['avatar_url'] = $this->profileService->resolveAvatarUrl((string) $r['avatar_key']);
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listIncomingRequests(int $userId): array
    {
        $stmt = $this->database->getConnection()->prepare(
            "SELECT fr.id, fr.created_at, u.id AS other_user_id, u.player_id, u.nickname, u.avatar_key
             FROM friendship_requests fr
             INNER JOIN users u ON u.id = fr.requester_user_id
             WHERE fr.recipient_user_id = :uid
               AND fr.status = 'pending'
               AND u.account_status = 'active'
             ORDER BY fr.created_at DESC"
        );
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['avatar_url'] = $this->profileService->resolveAvatarUrl((string) $r['avatar_key']);
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSentRequests(int $userId): array
    {
        $stmt = $this->database->getConnection()->prepare(
            "SELECT fr.id, fr.status, fr.created_at, fr.responded_at,
                    u.id AS other_user_id, u.player_id, u.nickname, u.avatar_key
             FROM friendship_requests fr
             INNER JOIN users u ON u.id = fr.recipient_user_id
             WHERE fr.requester_user_id = :uid
             ORDER BY fr.created_at DESC
             LIMIT 30"
        );
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['avatar_url'] = $this->profileService->resolveAvatarUrl((string) $r['avatar_key']);
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBlockedUsers(int $blockerId): array
    {
        $stmt = $this->database->getConnection()->prepare(
            'SELECT ub.blocked_user_id, ub.created_at, u.player_id, u.nickname, u.avatar_key
             FROM user_blocks ub
             INNER JOIN users u ON u.id = ub.blocked_user_id
             WHERE ub.blocker_user_id = :uid
             ORDER BY ub.created_at DESC'
        );
        $stmt->execute(['uid' => $blockerId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['avatar_url'] = $this->profileService->resolveAvatarUrl((string) $r['avatar_key']);
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private function acceptRequestInternal(PDO $pdo, int $requestId, int $recipientId, ?string $ipAddress): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, requester_user_id, recipient_user_id, status
             FROM friendship_requests WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($req) || (int) $req['recipient_user_id'] !== $recipientId || (string) $req['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'La solicitud no existe o ya no está pendiente.'];
        }

        $requesterId = (int) $req['requester_user_id'];
        $reqUserStmt = $pdo->prepare(
            "SELECT id FROM users
             WHERE id = :id AND account_status = 'active' AND email_verified_at IS NOT NULL
             LIMIT 1"
        );
        $reqUserStmt->execute(['id' => $requesterId]);
        if ($reqUserStmt->fetchColumn() === false) {
            return ['ok' => false, 'error' => 'Esta solicitud no se puede aceptar en este momento.'];
        }

        if ($this->hasAnyBlock($pdo, $requesterId, $recipientId)) {
            return ['ok' => false, 'error' => 'No es posible completar esta amistad debido a un bloqueo.'];
        }

        [$minId, $maxId] = self::canonicalPair($requesterId, $recipientId);
        $insFr = $pdo->prepare(
            'INSERT IGNORE INTO friendships (user_a_id, user_b_id, created_at)
             VALUES (:a, :b, UTC_TIMESTAMP())'
        );
        $insFr->execute(['a' => $minId, 'b' => $maxId]);

        $updReq = $pdo->prepare(
            "UPDATE friendship_requests
             SET status = 'accepted', responded_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
             WHERE id = :id"
        );
        $updReq->execute(['id' => $requestId]);

        $cancelOther = $pdo->prepare(
            "UPDATE friendship_requests
             SET status = 'cancelled', responded_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
             WHERE id <> :id AND status = 'pending'
               AND ((requester_user_id = :u1 AND recipient_user_id = :u2)
                 OR (requester_user_id = :u3 AND recipient_user_id = :u4))"
        );
        $cancelOther->execute([
            'id' => $requestId,
            'u1' => $requesterId,
            'u2' => $recipientId,
            'u3' => $recipientId,
            'u4' => $requesterId,
        ]);

        $recInfoStmt = $pdo->prepare('SELECT nickname, player_id FROM users WHERE id = :id LIMIT 1');
        $recInfoStmt->execute(['id' => $recipientId]);
        $recInfo = $recInfoStmt->fetch(PDO::FETCH_ASSOC) ?: ['nickname' => 'Jugador', 'player_id' => ''];

        $this->notifications->notify($pdo, $requesterId, 'friendship_accepted', [
            'actor_nickname' => (string) $recInfo['nickname'],
            'actor_player_id' => (string) $recInfo['player_id'],
            'friend_user_id' => $recipientId,
        ]);

        $this->audit->log($recipientId, 'friendship_accepted', 'friendship_request', (string) $requestId, [
            'requester_user_id' => $requesterId,
        ], $ipAddress);

        return ['ok' => true];
    }

    private function hasAnyBlock(PDO $pdo, int $userA, int $userB): bool
    {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM user_blocks
             WHERE (blocker_user_id = :a AND blocked_user_id = :b)
                OR (blocker_user_id = :c AND blocked_user_id = :d)
             LIMIT 1'
        );
        $stmt->execute(['a' => $userA, 'b' => $userB, 'c' => $userB, 'd' => $userA]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array{0: int, 1: int}
     */
    public static function canonicalPair(int $user1, int $user2): array
    {
        return $user1 < $user2 ? [$user1, $user2] : [$user2, $user1];
    }
}
