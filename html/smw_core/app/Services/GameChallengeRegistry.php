<?php
declare(strict_types=1);

namespace SMW\Services;

use RuntimeException;

/**
 * Registro central de generación y validación de retos en servidor por módulo de minijuego.
 * Ningún minijuego recibe las respuestas correctas ni valida su propia victoria.
 */
final class GameChallengeRegistry
{
    /**
     * Genera un reto nuevo en servidor para el módulo y fase indicados.
     *
     * @param array<string, mixed> $phaseConfig
     * @return array{client_payload: array<string, mixed>, server_secret: array<string, mixed>}
     */
    public function createChallenge(string $gameModule, string $phaseCode, array $phaseConfig = []): array
    {
        return match ($gameModule) {
            'tenerife-airport' => $this->createTenerifeAirportChallenge($phaseCode, $phaseConfig),
            default => throw new RuntimeException("No existe un generador de retos registrado para el módulo '{$gameModule}'."),
        };
    }

    /**
     * Valida en servidor la solución enviada por el jugador contra el reto almacenado en game_sessions.
     *
     * @param array<string, mixed> $serverSecret
     * @param array<string, mixed> $submission
     * @return array{ok: bool, score: int, feedback: string}
     */
    public function validateSubmission(
        string $gameModule,
        string $phaseCode,
        array $serverSecret,
        array $submission
    ): array {
        return match ($gameModule) {
            'tenerife-airport' => $this->validateTenerifeAirportSubmission($phaseCode, $serverSecret, $submission),
            default => ['ok' => false, 'score' => 0, 'feedback' => 'Módulo de validación no reconocido.'],
        };
    }

    /**
     * @param array<string, mixed> $phaseConfig
     * @return array{client_payload: array<string, mixed>, server_secret: array<string, mixed>}
     */
    private function createTenerifeAirportChallenge(string $phaseCode, array $phaseConfig): array
    {
        if ($phaseCode === 'salto-paracaidas') {
            $ringCount = max(3, min(5, (int) ($phaseConfig['ring_count'] ?? 4)));
            $minRings = max(1, min($ringCount, (int) ($phaseConfig['min_rings'] ?? 2)));

            $altitudes = [650, 520, 390, 280, 210];
            $rings = [];
            for ($i = 0; $i < $ringCount; $i++) {
                $spread = $i === $ringCount - 1 ? 65 : 115;
                $rings[] = [
                    'id' => 'sky-' . ($i + 1),
                    'alt' => $altitudes[$i],
                    'x' => random_int(-$spread, $spread),
                    'y' => random_int(-$spread, $spread),
                    'radius' => 44,
                ];
            }

            $wind = [
                'x' => random_int(-12, 12),
                'y' => random_int(-10, 10),
            ];

            $targetPad = [
                'x' => 0,
                'y' => 0,
                'outer_radius' => 105,
                'mid_radius' => 62,
                'bullseye_radius' => 28,
            ];

            return [
                'client_payload' => [
                    'mode' => 'salto-paracaidas',
                    'title' => 'Pilotwings · Salto en paracaídas sobre Tenerife',
                    'instructions' => "Atraviesa al menos {$minRings} de los {$ringCount} aros en caída libre, abre el paracaídas antes de 65 m y aterriza en la diana.",
                    'start_altitude' => 800,
                    'min_rings' => $minRings,
                    'min_chute_alt' => 65,
                    'rings' => $rings,
                    'wind' => $wind,
                    'target_pad' => $targetPad,
                ],
                'server_secret' => [
                    'min_rings' => $minRings,
                    'min_chute_alt' => 60,
                    'rings' => $rings,
                    'target_pad' => $targetPad,
                ],
            ];
        }

        throw new RuntimeException("Fase no soportada en tenerife-airport: {$phaseCode}");
    }

    /**
     * @param array<string, mixed> $serverSecret
     * @param array<string, mixed> $submission
     * @return array{ok: bool, score: int, feedback: string}
     */
    private function validateTenerifeAirportSubmission(
        string $phaseCode,
        array $serverSecret,
        array $submission
    ): array {
        if ($phaseCode === 'salto-paracaidas') {
            $expectedRings = is_array($serverSecret['rings'] ?? null) ? $serverSecret['rings'] : [];
            $minRings = max(1, (int) ($serverSecret['min_rings'] ?? 2));
            $minChuteAlt = (float) ($serverSecret['min_chute_alt'] ?? 60);
            $pad = is_array($serverSecret['target_pad'] ?? null) ? $serverSecret['target_pad'] : [];

            $ringMap = [];
            foreach ($expectedRings as $r) {
                if (is_array($r) && isset($r['id'])) {
                    $ringMap[(string) $r['id']] = $r;
                }
            }

            $passedRaw = is_array($submission['rings_passed'] ?? null) ? $submission['rings_passed'] : [];
            $validRingIds = [];
            $lastAlt = 99999.0;

            foreach ($passedRaw as $entry) {
                if (!is_array($entry) || !is_string($entry['id'] ?? null)) {
                    continue;
                }
                $rid = trim((string) $entry['id']);
                if (!isset($ringMap[$rid]) || isset($validRingIds[$rid])) {
                    continue;
                }
                $ref = $ringMap[$rid];
                $px = (float) ($entry['x'] ?? 9999);
                $py = (float) ($entry['y'] ?? 9999);
                $alt = (float) ($ref['alt'] ?? 0);
                $tol = ((float) ($ref['radius'] ?? 44)) + 16.0;

                $dist = hypot($px - (float) $ref['x'], $py - (float) $ref['y']);
                if ($dist <= $tol && $alt < $lastAlt) {
                    $validRingIds[$rid] = true;
                    $lastAlt = $alt;
                }
            }

            $chuteOpened = (bool) ($submission['chute_opened'] ?? false);
            $chuteOpenAlt = (float) ($submission['chute_open_alt'] ?? 0);
            if (!$chuteOpened || $chuteOpenAlt < $minChuteAlt || $chuteOpenAlt > 795) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Recuerda abrir el paracaídas antes de bajar de 65 metros para aterrizar con suavidad.',
                ];
            }

            $landing = is_array($submission['landing'] ?? null) ? $submission['landing'] : [];
            $lx = (float) ($landing['x'] ?? 9999);
            $ly = (float) ($landing['y'] ?? 9999);
            $padX = (float) ($pad['x'] ?? 0);
            $padY = (float) ($pad['y'] ?? 0);
            $outerRadius = (float) ($pad['outer_radius'] ?? 105) + 8.0;
            $midRadius = (float) ($pad['mid_radius'] ?? 62);
            $bullseyeRadius = (float) ($pad['bullseye_radius'] ?? 28);

            $padDist = hypot($lx - $padX, $ly - $padY);
            if ($padDist > $outerRadius) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Has caído fuera de la diana de la playa. Usa los controles con el paracaídas abierto para centrar tu aterrizaje.',
                ];
            }

            $ringsCount = count($validRingIds);
            if ($ringsCount < $minRings) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => "¡Buen aterrizaje en la diana! Pero necesitas atravesar al menos {$minRings} aros en caída libre (conseguiste {$ringsCount}).",
                ];
            }

            $padBonus = $padDist <= $bullseyeRadius ? 40 : ($padDist <= $midRadius ? 30 : 20);
            $score = min(100, 40 + $padBonus + ($ringsCount * 5));
            $zoneText = $padDist <= $bullseyeRadius ? '¡DIANA CENTRAL DORADA!' : ($padDist <= $midRadius ? '¡Anillo interior!' : '¡Dentro de la diana!');

            return [
                'ok' => true,
                'score' => $score,
                'feedback' => "{$zoneText} Aros en el aire: {$ringsCount}/" . count($expectedRings) . " · Puntuación: {$score}/100.",
            ];
        }

        return ['ok' => false, 'score' => 0, 'feedback' => 'Fase desconocida.'];
    }
}
