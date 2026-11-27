<?php
declare(strict_types=1);

namespace SMW\Security;

final class Sanitizer
{
    public static function html(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $string = is_scalar($value) ? (string) $value : '';
        return htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function slug(string $value): string
    {
        $lower = mb_strtolower(trim($value), 'UTF-8');
        $clean = preg_replace('/[^a-z0-9_-]+/', '-', $lower) ?? '';
        return trim($clean, '-');
    }
}
