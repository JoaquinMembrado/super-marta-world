<?php
declare(strict_types=1);

namespace SMW\Validators;

use DateTimeImmutable;
use DateTimeZone;

final class BirthDateValidator
{
    public const MIN_AGE = 4;
    public const MAX_AGE = 120;
    public const DEFAULT_TIMEZONE = 'Europe/Madrid';

    /**
     * Valida una fecha de cumpleaños opcional en formato estricto YYYY-MM-DD.
     * - Cadena vacía o null: válida (devuelve value = null, permite borrar una fecha guardada).
     * - Fecha real de calendario, no futura y con edad calculada entre 4 y 120 años (ambos inclusive).
     *
     * @return array{ok: bool, value: ?string, age: ?int, errors: array<int, string>}
     */
    public static function validate(
        ?string $raw,
        string $timezone = self::DEFAULT_TIMEZONE,
        ?DateTimeImmutable $referenceDate = null
    ): array {
        $clean = $raw === null ? '' : trim($raw);
        if ($clean === '') {
            return [
                'ok' => true,
                'value' => null,
                'age' => null,
                'errors' => [],
            ];
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) !== 1) {
            return [
                'ok' => false,
                'value' => null,
                'age' => null,
                'errors' => ['La fecha de cumpleaños debe tener el formato AAAA-MM-DD (por ejemplo, 2014-06-15).'],
            ];
        }

        $birthDate = self::parseStrictDate($clean);
        if ($birthDate === null) {
            return [
                'ok' => false,
                'value' => null,
                'age' => null,
                'errors' => ['La fecha de cumpleaños introducida no corresponde a una fecha válida del calendario.'],
            ];
        }

        $today = self::resolveTodayCalendarDate($timezone, $referenceDate);
        if ($birthDate > $today) {
            return [
                'ok' => false,
                'value' => null,
                'age' => null,
                'errors' => ['La fecha de cumpleaños no puede ser posterior al día de hoy.'],
            ];
        }

        $age = $birthDate->diff($today)->y;
        if ($age < self::MIN_AGE) {
            return [
                'ok' => false,
                'value' => null,
                'age' => null,
                'errors' => ['La fecha de cumpleaños debe corresponder a una edad mínima de ' . self::MIN_AGE . ' años.'],
            ];
        }

        if ($age > self::MAX_AGE) {
            return [
                'ok' => false,
                'value' => null,
                'age' => null,
                'errors' => ['La fecha de cumpleaños debe corresponder a una edad máxima de ' . self::MAX_AGE . ' años.'],
            ];
        }

        return [
            'ok' => true,
            'value' => $clean,
            'age' => $age,
            'errors' => [],
        ];
    }

    /**
     * Calcula los años cumplidos exactos a partir de una fecha YYYY-MM-DD.
     * Devuelve null si la fecha es null, vacía, inválida o futura.
     */
    public static function calculateAge(
        ?string $birthDate,
        string $timezone = self::DEFAULT_TIMEZONE,
        ?DateTimeImmutable $referenceDate = null
    ): ?int {
        if ($birthDate === null) {
            return null;
        }

        $clean = trim($birthDate);
        if ($clean === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) !== 1) {
            return null;
        }

        $parsed = self::parseStrictDate($clean);
        if ($parsed === null) {
            return null;
        }

        $today = self::resolveTodayCalendarDate($timezone, $referenceDate);
        if ($parsed > $today) {
            return null;
        }

        return $parsed->diff($today)->y;
    }

    /**
     * Convierte una fecha YYYY-MM-DD al formato legible español dd/mm/yyyy.
     */
    public static function formatDisplay(?string $birthDate): ?string
    {
        if ($birthDate === null) {
            return null;
        }

        $clean = trim($birthDate);
        if ($clean === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) !== 1) {
            return null;
        }

        $parsed = self::parseStrictDate($clean);
        if ($parsed === null) {
            return null;
        }

        return $parsed->format('d/m/Y');
    }

    /**
     * Devuelve los límites dinámicos min (hace 120 años) y max (hace 4 años)
     * en formato YYYY-MM-DD para los atributos HTML de <input type="date">.
     *
     * @return array{min: string, max: string}
     */
    public static function inputBounds(
        string $timezone = self::DEFAULT_TIMEZONE,
        ?DateTimeImmutable $referenceDate = null
    ): array {
        $today = self::resolveTodayCalendarDate($timezone, $referenceDate);

        return [
            'min' => $today->modify('-' . self::MAX_AGE . ' years')->format('Y-m-d'),
            'max' => $today->modify('-' . self::MIN_AGE . ' years')->format('Y-m-d'),
        ];
    }

    private static function resolveTimezone(string $timezone): DateTimeZone
    {
        $clean = trim($timezone);
        if ($clean === '') {
            $clean = self::DEFAULT_TIMEZONE;
        }

        try {
            return new DateTimeZone($clean);
        } catch (\Throwable) {
            return new DateTimeZone(self::DEFAULT_TIMEZONE);
        }
    }

    private static function resolveTodayCalendarDate(string $timezone, ?DateTimeImmutable $referenceDate = null): DateTimeImmutable
    {
        $tz = self::resolveTimezone($timezone);
        $nowInTz = $referenceDate !== null
            ? $referenceDate->setTimezone($tz)
            : new DateTimeImmutable('now', $tz);

        $todayStr = $nowInTz->format('Y-m-d');
        $utc = new DateTimeZone('UTC');
        $today = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $utc);

        return $today !== false ? $today : new DateTimeImmutable('today', $utc);
    }

    private static function parseStrictDate(string $isoDate): ?DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate, $utc);
        if ($dt === false) {
            return null;
        }

        $lastErrors = DateTimeImmutable::getLastErrors();
        if (is_array($lastErrors) && (($lastErrors['warning_count'] ?? 0) > 0 || ($lastErrors['error_count'] ?? 0) > 0)) {
            return null;
        }

        if ($dt->format('Y-m-d') !== $isoDate) {
            return null;
        }

        return $dt;
    }
}
