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
        if ($phaseCode === 'vuelo-avioneta') {
            $ringCount = max(4, min(8, (int) ($phaseConfig['ring_count'] ?? 6)));
            $minRings = max(2, min($ringCount, (int) ($phaseConfig['min_rings'] ?? 4)));
            $collectibleCount = max(3, min(8, (int) ($phaseConfig['collectible_count'] ?? 5)));
            $timeLimitSec = max(40, min(120, (int) ($phaseConfig['time_limit_sec'] ?? 65)));

            $runwayLength = 420;
            $goalZ = 4200;
            $firstRingZ = 840;
            $lastRingZ = 3540;
            $ringStepZ = $ringCount > 1 ? ($lastRingZ - $firstRingZ) / ($ringCount - 1) : 0;

            $rings = [];
            $prevX = 0;
            for ($i = 0; $i < $ringCount; $i++) {
                $progress = $ringCount > 1 ? ($i / ($ringCount - 1)) : 1.0;
                $z = (int) round($firstRingZ + $i * $ringStepZ);
                // Ruta panorámica ascendente desde 180 m hasta 680 m hacia la zona de salto (760 m)
                $baseAlt = 180 + (int) round($progress * 490);
                $altJitter = random_int(-30, 30);
                $alt = max(130, min(720, $baseAlt + $altJitter));

                $targetX = max(-145, min(145, $prevX + random_int(-95, 95)));
                if ($i === $ringCount - 1) {
                    $targetX = (int) round($targetX * 0.45);
                }
                $prevX = $targetX;

                $rings[] = [
                    'id' => 'flt-' . ($i + 1),
                    'z' => $z,
                    'x' => $targetX,
                    'alt' => $alt,
                    'radius' => 56,
                ];
            }

            // Coleccionables (insignias de merengue y estrellas) repartidos entre los aros
            $collectibles = [];
            $colStartZ = 660;
            $colEndZ = 3820;
            $colStepZ = $collectibleCount > 1 ? ($colEndZ - $colStartZ) / ($collectibleCount - 1) : 0;
            for ($c = 0; $c < $collectibleCount; $c++) {
                $z = (int) round($colStartZ + $c * $colStepZ);
                // Interpolar posición cercana al corredor aéreo para que resulten divertidos y alcanzables
                $refRing = $rings[min($ringCount - 1, (int) floor(($c / max(1, $collectibleCount)) * $ringCount))];
                $cx = max(-165, min(165, (int) $refRing['x'] + random_int(-55, 55)));
                $cAlt = max(120, min(750, (int) $refRing['alt'] + random_int(-35, 45)));

                $collectibles[] = [
                    'id' => 'col-' . ($c + 1),
                    'kind' => ($c % 2 === 0) ? 'merengue' : 'star',
                    'z' => $z,
                    'x' => $cx,
                    'alt' => $cAlt,
                    'radius' => 42,
                ];
            }

            $goalGate = [
                'z' => $goalZ,
                'x' => 0,
                'alt' => 760,
                'radius' => 135,
            ];

            $wind = [
                'x' => random_int(-7, 7),
            ];

            return [
                'client_payload' => [
                    'mode' => 'vuelo-avioneta',
                    'title' => 'Pilotwings · Vuelo en avioneta sobre Tenerife',
                    'instructions' => "Despega desde la pista, atraviesa al menos {$minRings} de los {$ringCount} aros dorados, recoge merengues y cruza la Zona de Salto antes de {$timeLimitSec} s.",
                    'runway_length' => $runwayLength,
                    'goal_gate' => $goalGate,
                    'min_rings' => $minRings,
                    'time_limit_sec' => $timeLimitSec,
                    'rings' => $rings,
                    'collectibles' => $collectibles,
                    'wind' => $wind,
                ],
                'server_secret' => [
                    'min_rings' => $minRings,
                    'time_limit_sec' => $timeLimitSec,
                    'rings' => $rings,
                    'collectibles' => $collectibles,
                    'goal_gate' => $goalGate,
                ],
            ];
        }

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
        if ($phaseCode === 'vuelo-avioneta') {
            $expectedRings = is_array($serverSecret['rings'] ?? null) ? $serverSecret['rings'] : [];
            $expectedCols = is_array($serverSecret['collectibles'] ?? null) ? $serverSecret['collectibles'] : [];
            $minRings = max(1, (int) ($serverSecret['min_rings'] ?? 4));
            $timeLimitSec = max(30, (int) ($serverSecret['time_limit_sec'] ?? 65));
            $goalGate = is_array($serverSecret['goal_gate'] ?? null) ? $serverSecret['goal_gate'] : [];

            $takeoffCompleted = (bool) ($submission['takeoff_completed'] ?? false);
            if (!$takeoffCompleted) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Acelera por la pista para despegar antes de iniciar la ruta aérea.',
                ];
            }

            $durationMs = (int) ($submission['duration_ms'] ?? 0);
            if ($durationMs <= 0 || $durationMs > ($timeLimitSec + 4) * 1000) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se acabó el tiempo de vuelo antes de llegar a la Zona de Salto. Usa ⚡ TURBO en los tramos rectos.',
                ];
            }

            $ringMap = [];
            foreach ($expectedRings as $r) {
                if (is_array($r) && isset($r['id'])) {
                    $ringMap[(string) $r['id']] = $r;
                }
            }

            $passedRaw = is_array($submission['rings_passed'] ?? null) ? $submission['rings_passed'] : [];
            $validRingIds = [];
            $lastZ = -1.0;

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
                $pAlt = (float) ($entry['alt'] ?? 9999);
                $rz = (float) ($ref['z'] ?? 0);
                $tol = ((float) ($ref['radius'] ?? 56)) + 22.0;

                $dist = hypot($px - (float) $ref['x'], $pAlt - (float) $ref['alt']);
                if ($dist <= $tol && $rz > $lastZ) {
                    $validRingIds[$rid] = true;
                    $lastZ = $rz;
                }
            }

            $colMap = [];
            foreach ($expectedCols as $c) {
                if (is_array($c) && isset($c['id'])) {
                    $colMap[(string) $c['id']] = $c;
                }
            }

            $colsRaw = is_array($submission['collectibles_grabbed'] ?? null) ? $submission['collectibles_grabbed'] : [];
            $validColIds = [];
            foreach ($colsRaw as $entry) {
                if (!is_array($entry) || !is_string($entry['id'] ?? null)) {
                    continue;
                }
                $cid = trim((string) $entry['id']);
                if (!isset($colMap[$cid]) || isset($validColIds[$cid])) {
                    continue;
                }
                $ref = $colMap[$cid];
                $px = (float) ($entry['x'] ?? 9999);
                $pAlt = (float) ($entry['alt'] ?? 9999);
                $tol = ((float) ($ref['radius'] ?? 42)) + 24.0;

                if (hypot($px - (float) $ref['x'], $pAlt - (float) $ref['alt']) <= $tol) {
                    $validColIds[$cid] = true;
                }
            }

            $goal = is_array($submission['goal'] ?? null) ? $submission['goal'] : [];
            $gx = (float) ($goal['x'] ?? 9999);
            $gAlt = (float) ($goal['alt'] ?? 9999);
            $gz = (float) ($goal['z'] ?? 0);

            $expGz = (float) ($goalGate['z'] ?? 4200);
            $expGx = (float) ($goalGate['x'] ?? 0);
            $expGAlt = (float) ($goalGate['alt'] ?? 760);
            $expGRadius = (float) ($goalGate['radius'] ?? 135) + 32.0;

            $goalDist = hypot($gx - $expGx, $gAlt - $expGAlt);
            if ($gz < ($expGz - 90.0) || $goalDist > $expGRadius) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Has pasado junto a la Zona de Salto sin entrar en el portal verde. Alinea la avioneta al final del recorrido.',
                ];
            }

            $ringsCount = count($validRingIds);
            if ($ringsCount < $minRings) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => "¡Llegaste a la Zona de Salto! Pero necesitas atravesar al menos {$minRings} aros dorados (conseguiste {$ringsCount}).",
                ];
            }

            $totalRings = max(1, count($expectedRings));
            $colCount = count($validColIds);
            $totalCols = count($expectedCols);

            $ringScore = (int) round(($ringsCount / $totalRings) * 25);
            $colScore = $totalCols > 0 ? (int) round(($colCount / $totalCols) * 15) : 15;
            $remainingSec = $timeLimitSec - ($durationMs / 1000.0);
            $timeBonus = $remainingSec >= 18.0 ? 10 : ($remainingSec >= 8.0 ? 6 : 3);
            $score = min(100, 50 + $ringScore + $colScore + $timeBonus);

            return [
                'ok' => true,
                'score' => $score,
                'feedback' => "¡ZONA DE SALTO ALCANZADA! Aros: {$ringsCount}/{$totalRings} · Merengues y estrellas: {$colCount}/{$totalCols} · Puntuación: {$score}/100.",
            ];
        }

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
