<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use RuntimeException;

final class PlayerIdGenerator
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const CODE_LENGTH = 6;
    private const MAX_ATTEMPTS = 25;

    public function generateUnique(PDO $pdo): string
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE player_id = :pid LIMIT 1');

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $suffix .= self::ALPHABET[random_int(0, $maxIndex)];
            }
            $candidate = 'SMW-' . $suffix;

            $stmt->execute(['pid' => $candidate]);
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
        }

        throw new RuntimeException('No se ha podido generar un identificador único de jugador.');
    }
}
