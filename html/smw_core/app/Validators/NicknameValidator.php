<?php
declare(strict_types=1);

namespace SMW\Validators;

final class NicknameValidator
{
    public const MIN_LENGTH = 3;
    public const MAX_LENGTH = 20;

    public static function clean(string $raw): string
    {
        return preg_replace('/\s+/u', ' ', trim($raw)) ?? '';
    }

    public static function normalize(string $raw): string
    {
        return mb_strtolower(self::clean($raw), 'UTF-8');
    }

    /**
     * @return array{ok: bool, clean: string, normalized: string, errors: array<int, string>}
     */
    public static function validate(string $raw): array
    {
        $clean = self::clean($raw);
        $normalized = self::normalize($clean);
        $errors = [];

        if ($clean === '') {
            $errors[] = 'El nickname es obligatorio.';
        } else {
            $len = mb_strlen($clean, 'UTF-8');
            if ($len < self::MIN_LENGTH || $len > self::MAX_LENGTH) {
                $errors[] = 'El nickname debe tener entre ' . self::MIN_LENGTH . ' y ' . self::MAX_LENGTH . ' caracteres.';
            } elseif (preg_match('/^[\p{L}\p{N}_-]+(?: [\p{L}\p{N}_-]+)*$/u', $clean) !== 1) {
                $errors[] = 'El nickname solo puede contener letras, números, espacios simples, guiones y guiones bajos.';
            }
        }

        return [
            'ok' => $errors === [],
            'clean' => $clean,
            'normalized' => $normalized,
            'errors' => $errors,
        ];
    }
}
