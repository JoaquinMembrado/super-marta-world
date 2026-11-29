<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Validators\BirthDateValidator;
use SMW\Validators\NicknameValidator;

final class ProfileService
{
    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return array<string, array{label: string, file: string}>
     */
    public function availableAvatars(): array
    {
        $avatars = $this->config->get('profile.avatars', []);
        return is_array($avatars) ? $avatars : [];
    }

    public function resolveAvatarUrl(string $avatarKey): string
    {
        $avatars = $this->availableAvatars();
        $fallbackKey = (string) $this->config->get('profile.default_avatar', 'marta_explorer');
        $entry = $avatars[$avatarKey] ?? $avatars[$fallbackKey] ?? ['file' => 'avatar-marta.svg'];
        $file = basename((string) ($entry['file'] ?? 'avatar-marta.svg'));
        return '/assets/images/avatars/' . $file;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnProfileSummary(int $userId): ?array
    {
        $pdo = $this->database->getConnection();

        $stmt = $pdo->prepare(
            'SELECT u.id, u.player_id, u.nickname, u.email, u.birth_date, u.avatar_key, u.account_status,
                    u.email_verified_at, u.created_at, u.last_login_at,
                    inv.nickname AS inviter_nickname, inv.player_id AS inviter_player_id
             FROM users u
             LEFT JOIN users inv ON inv.id = u.invited_by_user_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!is_array($profile)) {
            return null;
        }

        $friendCountStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM friendships WHERE user_a_id = :uid OR user_b_id = :uid2'
        );
        $friendCountStmt->execute(['uid' => $userId, 'uid2' => $userId]);
        $friendsCount = (int) $friendCountStmt->fetchColumn();
        $friendCountStmt->closeCursor();

        $invCountStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM invitations WHERE inviter_user_id = :uid'
        );
        $invCountStmt->execute(['uid' => $userId]);
        $invitationsCount = (int) $invCountStmt->fetchColumn();
        $invCountStmt->closeCursor();

        $invitedCountStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM invitation_uses WHERE inviter_user_id = :uid'
        );
        $invitedCountStmt->execute(['uid' => $userId]);
        $invitedFriendsCount = (int) $invitedCountStmt->fetchColumn();
        $invitedCountStmt->closeCursor();

        $timezone = (string) $this->config->get('app.timezone', BirthDateValidator::DEFAULT_TIMEZONE);
        $birthDate = is_string($profile['birth_date'] ?? null) && trim($profile['birth_date']) !== ''
            ? trim($profile['birth_date'])
            : null;

        $profile['birth_date'] = $birthDate;
        $profile['birth_date_formatted'] = BirthDateValidator::formatDisplay($birthDate);
        $profile['age'] = BirthDateValidator::calculateAge($birthDate, $timezone);
        $profile['avatar_url'] = $this->resolveAvatarUrl((string) $profile['avatar_key']);
        $profile['friends_count'] = $friendsCount;
        $profile['invitations_count'] = $invitationsCount;
        $profile['invited_friends_count'] = $invitedFriendsCount;

        $profile['future_modules'] = [
            'progress' => 'pending_phase',
            'missions' => 'pending_phase',
            'achievements' => 'pending_phase',
            'items' => 'pending_phase',
            'rewards' => 'pending_phase',
            'worlds' => 'pending_phase',
        ];

        return $profile;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPublicProfileByPlayerId(string $playerId): ?array
    {
        $cleanId = strtoupper(trim($playerId));
        if (preg_match('/^SMW-[A-Z0-9]{6}$/', $cleanId) !== 1) {
            return null;
        }

        $stmt = $this->database->getConnection()->prepare(
            "SELECT id, player_id, nickname, avatar_key, created_at
             FROM users
             WHERE player_id = :pid AND account_status = 'active' AND email_verified_at IS NOT NULL
             LIMIT 1"
        );
        $stmt->execute(['pid' => $cleanId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'player_id' => (string) $row['player_id'],
            'nickname' => (string) $row['nickname'],
            'avatar_key' => (string) $row['avatar_key'],
            'avatar_url' => $this->resolveAvatarUrl((string) $row['avatar_key']),
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<int, string>}
     */
    public function updateProfile(int $userId, array $input, ?string $ipAddress = null): array
    {
        $rawNick = is_string($input['nickname'] ?? null) ? (string) $input['nickname'] : '';
        $nickCheck = NicknameValidator::validate($rawNick);
        $cleanNick = $nickCheck['clean'];
        $nickNorm = $nickCheck['normalized'];

        $avatarKey = is_string($input['avatar_key'] ?? null) ? trim((string) $input['avatar_key']) : '';
        $avatars = $this->availableAvatars();

        $rawBirthDate = is_string($input['birth_date'] ?? null) ? (string) $input['birth_date'] : '';
        $timezone = (string) $this->config->get('app.timezone', BirthDateValidator::DEFAULT_TIMEZONE);
        $birthDateCheck = BirthDateValidator::validate($rawBirthDate, $timezone);
        $birthDateValue = $birthDateCheck['value'];
        $errors = $nickCheck['errors'];

        if ($avatarKey === '' || !array_key_exists($avatarKey, $avatars)) {
            $errors[] = 'Selecciona un avatar válido de Super Marta World.';
        }

        foreach ($birthDateCheck['errors'] as $birthErr) {
            $errors[] = $birthErr;
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $dupStmt = $pdo->prepare(
                'SELECT id FROM users WHERE nickname_normalized = :nick AND id <> :uid LIMIT 1'
            );
            $dupStmt->execute(['nick' => $nickNorm, 'uid' => $userId]);
            if ($dupStmt->fetchColumn() !== false) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Ese nickname ya está siendo utilizado por otro jugador.']];
            }

            $upd = $pdo->prepare(
                'UPDATE users
                 SET nickname = :nick,
                     nickname_normalized = :nick_norm,
                     avatar_key = :avatar,
                     birth_date = :birth_date,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid'
            );
            $upd->execute([
                'nick' => $cleanNick,
                'nick_norm' => $nickNorm,
                'avatar' => $avatarKey,
                'birth_date' => $birthDateValue,
                'uid' => $userId,
            ]);

            $pdo->commit();

            if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['_smw_user'])) {
                $_SESSION['_smw_user']['nickname'] = $cleanNick;
                $_SESSION['_smw_user']['avatar_key'] = $avatarKey;
            }

            $this->audit->log($userId, 'profile_updated', 'user', (string) $userId, [
                'avatar_key' => $avatarKey,
                'birth_date_set' => $birthDateValue !== null,
            ], $ipAddress);

            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
