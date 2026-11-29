<?php
declare(strict_types=1);

namespace SMW\Services;

use JsonException;
use PDO;
use SMW\Core\Database;

final class NotificationService
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function notify(PDO $pdo, int $userId, string $type, array $payload = []): void
    {
        $json = '{}';
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            $json = '{}';
        }

        $dupStmt = $pdo->prepare(
            'SELECT 1 FROM notifications
             WHERE user_id = :uid AND type = :type AND payload_json = :payload
               AND created_at >= (UTC_TIMESTAMP() - INTERVAL 60 SECOND)
             LIMIT 1'
        );
        $dupStmt->execute([
            'uid' => $userId,
            'type' => $type,
            'payload' => $json,
        ]);

        if ($dupStmt->fetchColumn() !== false) {
            return;
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, type, payload_json, is_read, created_at)
             VALUES (:uid, :type, :payload, 0, UTC_TIMESTAMP())'
        );
        $insStmt->execute([
            'uid' => $userId,
            'type' => $type,
            'payload' => $json,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId, int $limit = 30): array
    {
        $stmt = $this->database->getConnection()->prepare(
            'SELECT id, type, payload_json, is_read, read_at, created_at
             FROM notifications
             WHERE user_id = :uid
             ORDER BY is_read ASC, created_at DESC, id DESC
             LIMIT :lim'
        );
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $payload = [];
            if (!empty($row['payload_json']) && is_string($row['payload_json'])) {
                $decoded = json_decode($row['payload_json'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            $row['payload'] = $payload;
            $row['message'] = $this->formatMessage((string) $row['type'], $payload);
            $result[] = $row;
        }

        return $result;
    }

    public function unreadCount(int $userId): int
    {
        $stmt = $this->database->getConnection()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
        );
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function markRead(int $userId, ?int $notificationId = null): int
    {
        $pdo = $this->database->getConnection();
        if ($notificationId !== null && $notificationId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE notifications
                 SET is_read = 1, read_at = COALESCE(read_at, UTC_TIMESTAMP())
                 WHERE id = :id AND user_id = :uid AND is_read = 0'
            );
            $stmt->execute(['id' => $notificationId, 'uid' => $userId]);
            return $stmt->rowCount();
        }

        $stmt = $pdo->prepare(
            'UPDATE notifications
             SET is_read = 1, read_at = COALESCE(read_at, UTC_TIMESTAMP())
             WHERE user_id = :uid AND is_read = 0'
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->rowCount();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function formatMessage(string $type, array $payload): string
    {
        $actorNick = isset($payload['actor_nickname']) && is_string($payload['actor_nickname'])
            ? $payload['actor_nickname']
            : 'Un jugador';
        $actorId = isset($payload['actor_player_id']) && is_string($payload['actor_player_id'])
            ? $payload['actor_player_id']
            : '';

        $codeDisplay = isset($payload['code_display']) && is_string($payload['code_display'])
            ? $payload['code_display']
            : '';
        $missionName = isset($payload['mission_name']) && is_string($payload['mission_name'])
            ? $payload['mission_name']
            : 'una misión';
        $phaseName = isset($payload['phase_name']) && is_string($payload['phase_name'])
            ? $payload['phase_name']
            : 'una fase';
        $fragmentCode = isset($payload['fragment_code']) && is_string($payload['fragment_code'])
            ? $payload['fragment_code']
            : '';

        if ($type === 'suggestion_status_updated') {
            $suggestionStatus = isset($payload['status']) && is_string($payload['status'])
                ? $payload['status']
                : '';
            $hasReply = !empty($payload['has_reply']);
            $replySuffix = $hasReply ? ' ¡El creador te ha dejado un mensaje en el Taller de Ideas!' : '';

            return match ($suggestionStatus) {
                'reviewing' => '👀 ¡Tu idea ya ha sido leída por el creador!' . ($hasReply ? $replySuffix : ' Gracias por ayudar a mejorar Super Marta World.'),
                'planned' => '🛠️ ¡Tu idea está en marcha! Nos encanta y vamos a prepararla.' . $replySuffix,
                'done' => '🎉 ¡Tu idea ya es realidad en Super Marta World!' . ($hasReply ? $replySuffix : ' ¡Entra a descubrirlo!'),
                'archived' => '💛 ¡Gracias por compartir tu idea! La guardamos en el cofre de ideas.' . $replySuffix,
                default => $hasReply
                    ? '💡 Tienes un mensaje nuevo del creador sobre tu idea en el Taller de Ideas.'
                    : '💡 Hay una novedad sobre tu idea en el Taller de Ideas.',
            };
        }

        return match ($type) {
            'friendship_received' => "{$actorNick}" . ($actorId !== '' ? " ({$actorId})" : '') . ' te ha enviado una solicitud de amistad.',
            'friendship_accepted' => "{$actorNick}" . ($actorId !== '' ? " ({$actorId})" : '') . ' ha aceptado tu solicitud de amistad.',
            'invitation_used' => "{$actorNick} se ha registrado utilizando tu código de invitación y ya sois amigos.",
            'invitation_revoked' => $codeDisplay !== ''
                ? "Se ha revocado el código de invitación {$codeDisplay}."
                : 'Se ha revocado un código de invitación.',
            'phase_completed' => "Has superado la fase «{$phaseName}» en {$missionName}" . ($fragmentCode !== '' ? " (fragmento {$fragmentCode})." : '.'),
            'mission_completed' => "¡Misión completada! Has terminado «{$missionName}» y ganado su sello de viaje.",
            'mission_unlocked' => "¡Nueva ruta abierta en el mapa! Ya puedes explorar «{$missionName}».",
            'mission_admin_unlocked' => "✨ ¡Sorpresa en el mapa! Se ha abierto para ti la misión «{$missionName}». ¡Ya puedes explorarla!",
            default => 'Tienes una actualización en tu cuenta de Super Marta World.',
        };
    }
}
