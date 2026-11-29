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
            'tenerife-hard-rock' => $this->createTenerifeHardRockChallenge($phaseCode, $phaseConfig),
            'tenerife-buggy-teide' => $this->createTenerifeBuggyTeideChallenge($phaseCode, $phaseConfig),
            'tenerife-kayak-los-gigantes' => $this->createTenerifeKayakLosGigantesChallenge($phaseCode, $phaseConfig),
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
            'tenerife-hard-rock' => $this->validateTenerifeHardRockSubmission($phaseCode, $serverSecret, $submission),
            'tenerife-buggy-teide' => $this->validateTenerifeBuggyTeideSubmission($phaseCode, $serverSecret, $submission),
            'tenerife-kayak-los-gigantes' => $this->validateTenerifeKayakLosGigantesSubmission($phaseCode, $serverSecret, $submission),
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

    /**
     * Generador de retos en servidor para la misión Hotel Hard Rock (Adeje):
     * - Fase 1 ('ping-pong'): Torneo de Pin-Pon en la Terraza
     * - Fase 2 ('snorkel'): Arcade submarino Snorkel en la Laguna Atlántica
     *
     * @param array<string, mixed> $phaseConfig
     * @return array{client_payload: array<string, mixed>, server_secret: array<string, mixed>}
     */
    private function createTenerifeHardRockChallenge(string $phaseCode, array $phaseConfig): array
    {
        if ($phaseCode === 'ping-pong') {
            $validDifficulties = ['easy', 'normal', 'pro'];
            $cfgDiffs = is_array($phaseConfig['difficulties'] ?? null)
                ? $phaseConfig['difficulties']
                : (is_array($phaseConfig['allowed_difficulties'] ?? null) ? $phaseConfig['allowed_difficulties'] : $validDifficulties);
            $allowedDifficulties = array_values(array_intersect(
                $validDifficulties,
                array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $cfgDiffs)
            ));
            if ($allowedDifficulties === []) {
                $allowedDifficulties = $validDifficulties;
            }

            $validTargetScores = [5, 7, 11];
            $cfgTargets = is_array($phaseConfig['target_scores'] ?? null)
                ? $phaseConfig['target_scores']
                : (is_array($phaseConfig['allowed_target_scores'] ?? null) ? $phaseConfig['allowed_target_scores'] : $validTargetScores);
            $allowedTargetScores = array_values(array_intersect(
                $validTargetScores,
                array_map(static fn (mixed $v): int => (int) $v, $cfgTargets)
            ));
            if ($allowedTargetScores === []) {
                $allowedTargetScores = $validTargetScores;
            }

            $deuceMaxExtra = max(1, min(5, (int) ($phaseConfig['deuce_max_extra'] ?? 3)));
            $matchSeed = random_int(100000, 999999999);

            return [
                'client_payload' => [
                    'mode' => 'ping-pong',
                    'title' => 'Pin-Pon en la Terraza',
                    'instructions' => 'Elige tu contrincante del resort (Fácil, Normal o Pro) y la duración del partido (5, 7 u 11 puntos). ¡Gana el encuentro para conseguir tu fragmento!',
                    'allowed_difficulties' => $allowedDifficulties,
                    'allowed_target_scores' => $allowedTargetScores,
                    'deuce_max_extra' => $deuceMaxExtra,
                    'match_seed' => $matchSeed,
                ],
                'server_secret' => [
                    'match_seed' => $matchSeed,
                    'allowed_difficulties' => $allowedDifficulties,
                    'allowed_target_scores' => $allowedTargetScores,
                    'deuce_max_extra' => $deuceMaxExtra,
                ],
            ];
        }

        if ($phaseCode === 'snorkel') {
            $courseLength = max(2400, min(6000, (int) ($phaseConfig['course_length'] ?? 3600)));
            $collectibleCount = max(6, min(20, (int) ($phaseConfig['collectible_count'] ?? 12)));
            $minCollectibles = max(3, min($collectibleCount, (int) ($phaseConfig['min_collectibles'] ?? 6)));
            $checkpointCount = max(2, min(5, (int) ($phaseConfig['checkpoint_count'] ?? 3)));
            $timeLimitSec = max(45, min(180, (int) ($phaseConfig['time_limit_sec'] ?? 95)));
            $maxHearts = max(2, min(5, (int) ($phaseConfig['max_hearts'] ?? 3)));
            $courseSeed = random_int(100000, 999999999);

            $checkpoints = [];
            for ($i = 0; $i < $checkpointCount; $i++) {
                $cx = (int) round(($courseLength * ($i + 1)) / ($checkpointCount + 1));
                $checkpoints[] = [
                    'id' => 'chk-' . ($i + 1),
                    'x' => $cx,
                    'y' => random_int(145, 275),
                    'radius' => 60,
                ];
            }

            $kinds = ['star', 'shell', 'merengue'];
            $collectibles = [];
            $colStartX = 320;
            $colEndX = $courseLength - 320;
            $colStepX = $collectibleCount > 1 ? (($colEndX - $colStartX) / ($collectibleCount - 1)) : 0.0;
            for ($c = 0; $c < $collectibleCount; $c++) {
                $baseX = (int) round($colStartX + ($c * $colStepX));
                $cx = max(260, min($courseLength - 240, $baseX + random_int(-36, 36)));
                $arcBand = ($c % 3 === 0) ? 132 : (($c % 3 === 1) ? 208 : 275);
                $cy = max(105, min(305, $arcBand + random_int(-24, 24)));

                $collectibles[] = [
                    'id' => 'col-' . ($c + 1),
                    'kind' => $kinds[$c % count($kinds)],
                    'x' => $cx,
                    'y' => $cy,
                    'radius' => 30,
                ];
            }

            $ventCount = 5;
            $bubbleVents = [];
            $ventStartX = 520;
            $ventEndX = $courseLength - 420;
            $ventStepX = ($ventEndX - $ventStartX) / ($ventCount - 1);
            for ($v = 0; $v < $ventCount; $v++) {
                $bubbleVents[] = [
                    'id' => 'vent-' . ($v + 1),
                    'x' => (int) round($ventStartX + ($v * $ventStepX) + random_int(-40, 40)),
                    'width' => 54,
                ];
            }

            $hazardTypes = ['jellyfish', 'puffer', 'urchin', 'ray'];
            $hazards = [];
            $hazardSlots = 10;
            $hazStartX = 480;
            $hazEndX = $courseLength - 310;
            $hazStepX = ($hazEndX - $hazStartX) / max(1, $hazardSlots - 1);
            for ($h = 0; $h < $hazardSlots; $h++) {
                $hx = (int) round($hazStartX + ($h * $hazStepX) + random_int(-28, 28));
                $hType = $hazardTypes[$h % count($hazardTypes)];
                // Evitar colocar obstáculos justo encima de una boya de control
                foreach ($checkpoints as $chk) {
                    if (abs($hx - (int) $chk['x']) < 115) {
                        $hx += ($hx < (int) $chk['x']) ? -120 : 120;
                    }
                }
                // Evitar colocar erizos volcánicos bloqueando columnas de burbujas de oxígeno
                if ($hType === 'urchin') {
                    foreach ($bubbleVents as $vent) {
                        if (abs($hx - (int) $vent['x']) < 80) {
                            $hx += ($hx < (int) $vent['x']) ? -85 : 85;
                        }
                    }
                }
                $hx = max(440, min($courseLength - 270, $hx));
                $hy = match ($hType) {
                    'urchin' => 352,
                    'jellyfish' => random_int(145, 255),
                    'ray' => random_int(135, 255),
                    default => random_int(135, 280),
                };

                $hazards[] = [
                    'id' => 'haz-' . ($h + 1),
                    'kind' => $hType,
                    'x' => $hx,
                    'y' => $hy,
                    'amp' => $hType === 'urchin' ? 0 : random_int(26, 48),
                    'speed' => $hType === 'urchin' ? 0 : round(random_int(12, 21) / 10.0, 1),
                    'radius' => $hType === 'urchin' ? 21 : 23,
                ];
            }

            $finishGate = [
                'x' => $courseLength - 80,
                'y' => 210,
                'radius' => 90,
            ];

            return [
                'client_payload' => [
                    'mode' => 'snorkel',
                    'title' => 'Snorkel en la Laguna Atlántica',
                    'instructions' => "Bucea desde la playa del hotel, pasa por las {$checkpointCount} boyas de control, recoge al menos {$minCollectibles} de los {$collectibleCount} tesoros marinos y llega a la boya final antes de {$timeLimitSec} s.",
                    'course_seed' => $courseSeed,
                    'course_length' => $courseLength,
                    'min_collectibles' => $minCollectibles,
                    'time_limit_sec' => $timeLimitSec,
                    'max_hearts' => $maxHearts,
                    'checkpoints' => $checkpoints,
                    'collectibles' => $collectibles,
                    'bubble_vents' => $bubbleVents,
                    'hazards' => $hazards,
                    'finish_gate' => $finishGate,
                ],
                'server_secret' => [
                    'course_seed' => $courseSeed,
                    'course_length' => $courseLength,
                    'min_collectibles' => $minCollectibles,
                    'time_limit_sec' => $timeLimitSec,
                    'max_hearts' => $maxHearts,
                    'checkpoints' => $checkpoints,
                    'collectibles' => $collectibles,
                    'finish_gate' => $finishGate,
                ],
            ];
        }

        throw new RuntimeException("Fase no soportada en tenerife-hard-rock: {$phaseCode}");
    }

    /**
     * Validación en servidor de los resultados enviados por las fases de Hotel Hard Rock (Adeje).
     *
     * Nota de transparencia (SMW-GAME-PROTOCOL-1.0): al tratarse de juegos arcade en tiempo real
     * ejecutados en navegador (Pin-Pon en la Terraza y Snorkel en la Laguna Atlántica), esta
     * validación comprueba la coherencia del reto emitido por el servidor, reglas de marcador/deuce,
     * historial cronológico de puntos o checkpoints, recuento de golpes/tesoros, token único de sesión
     * y tiempo mínimo, sin constituir un sistema antifraude infalible frente a manipulación manual del tráfico.
     *
     * @param array<string, mixed> $serverSecret
     * @param array<string, mixed> $submission
     * @return array{ok: bool, score: int, feedback: string}
     */
    private function validateTenerifeHardRockSubmission(
        string $phaseCode,
        array $serverSecret,
        array $submission
    ): array {
        if ($phaseCode === 'ping-pong') {
            $expectedSeed = (int) ($serverSecret['match_seed'] ?? 0);
            $submittedSeed = (int) ($submission['match_seed'] ?? -1);
            if ($expectedSeed <= 0 || $submittedSeed !== $expectedSeed) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'La sesión del partido no coincide con el reto actual. Reinicia el encuentro para intentarlo de nuevo.',
                ];
            }

            $allowedDifficulties = is_array($serverSecret['allowed_difficulties'] ?? null)
                ? $serverSecret['allowed_difficulties']
                : ['easy', 'normal', 'pro'];
            $allowedTargetScores = is_array($serverSecret['allowed_target_scores'] ?? null)
                ? $serverSecret['allowed_target_scores']
                : [5, 7, 11];
            $deuceMaxExtra = max(1, (int) ($serverSecret['deuce_max_extra'] ?? 3));

            $difficulty = strtolower(trim((string) ($submission['difficulty'] ?? '')));
            if (!in_array($difficulty, $allowedDifficulties, true)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El nivel de contrincante seleccionado no es válido.',
                ];
            }

            $targetScore = (int) ($submission['target_score'] ?? 0);
            if (!in_array($targetScore, $allowedTargetScores, true)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'La duración del partido debe ser de 5, 7 u 11 puntos.',
                ];
            }

            $playerScore = (int) ($submission['player_score'] ?? 0);
            $cpuScore = (int) ($submission['cpu_score'] ?? -1);
            if ($cpuScore < 0 || $playerScore < $targetScore || $playerScore <= $cpuScore) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Necesitas ganar el partido alcanzando la puntuación objetivo para superar la fase.',
                ];
            }

            $maxAllowedScore = $targetScore + $deuceMaxExtra;
            if ($cpuScore >= ($targetScore - 1)) {
                $wonByTwo = (($playerScore - $cpuScore) === 2) && ($playerScore <= $maxAllowedScore);
                $wonAtCap = ($playerScore === $maxAllowedScore) && ($cpuScore === ($maxAllowedScore - 1));
                if (!$wonByTwo && !$wonAtCap) {
                    return [
                        'ok' => false,
                        'score' => 0,
                        'feedback' => 'El marcador de empate/ventaja no cumple las reglas del torneo de pin-pon.',
                    ];
                }
            } elseif ($playerScore !== $targetScore) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El marcador final del partido no coincide con la puntuación objetivo elegida.',
                ];
            }

            $totalPoints = $playerScore + $cpuScore;
            $durationMs = (int) ($submission['duration_ms'] ?? 0);
            $minDurationMs = max(9000, $totalPoints * 1400);
            $maxDurationMs = 40 * 60 * 1000;
            if ($durationMs < $minDurationMs || $durationMs > $maxDurationMs) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'La duración registrada del partido no es coherente. Juega el encuentro completo en la mesa.',
                ];
            }

            $pointLog = is_array($submission['point_log'] ?? null) ? $submission['point_log'] : [];
            if (count($pointLog) !== $totalPoints) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El historial de puntos del partido está incompleto.',
                ];
            }

            $logPlayer = 0;
            $logCpu = 0;
            $sumHits = 0;
            $prevT = -1;
            $lastWinner = '';

            foreach ($pointLog as $entry) {
                if (!is_array($entry)) {
                    return [
                        'ok' => false,
                        'score' => 0,
                        'feedback' => 'Formato de historial de puntos no válido.',
                    ];
                }
                $winner = strtolower(trim((string) ($entry['winner'] ?? '')));
                if ($winner === 'player') {
                    $logPlayer++;
                } elseif ($winner === 'cpu') {
                    $logCpu++;
                } else {
                    return [
                        'ok' => false,
                        'score' => 0,
                        'feedback' => 'El historial contiene un punto con ganador no reconocido.',
                    ];
                }
                $lastWinner = $winner;

                $hits = (int) ($entry['hits'] ?? 0);
                if ($hits < 1 || $hits > 200) {
                    return [
                        'ok' => false,
                        'score' => 0,
                        'feedback' => 'El número de golpes registrado en un punto no es válido.',
                    ];
                }
                $sumHits += $hits;

                $tMs = (int) ($entry['t_ms'] ?? -1);
                if ($tMs <= $prevT || $tMs > ($durationMs + 2000)) {
                    return [
                        'ok' => false,
                        'score' => 0,
                        'feedback' => 'Los tiempos del historial de puntos no son coherentes con el partido.',
                    ];
                }
                $prevT = $tMs;
            }

            if ($logPlayer !== $playerScore || $logCpu !== $cpuScore || $lastWinner !== 'player') {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El marcador final no coincide con el historial del encuentro.',
                ];
            }

            $totalHits = (int) ($submission['total_hits'] ?? 0);
            if ($totalHits < $totalPoints || abs($totalHits - $sumHits) > max(4, $totalPoints)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El recuento total de golpes no coincide con los peloteos del partido.',
                ];
            }

            $longestRally = max(1, (int) ($submission['longest_rally'] ?? 1));

            $diffBonus = match ($difficulty) {
                'pro' => 24,
                'normal' => 16,
                default => 8,
            };
            $lengthBonus = match ($targetScore) {
                11 => 10,
                7 => 7,
                default => 4,
            };
            $marginPts = (int) round((($playerScore - $cpuScore) / max(1, $targetScore)) * 4);
            $rallyPts = $longestRally >= 7 ? 2 : ($longestRally >= 4 ? 1 : 0);
            $extraBonus = min(6, max(0, $marginPts + $rallyPts));
            $score = min(100, 60 + $diffBonus + $lengthBonus + $extraBonus);

            $rivalLabel = match ($difficulty) {
                'pro' => 'Rocío la Campeona (Pro)',
                'normal' => 'Lola la DJ (Normal)',
                default => 'Toby el Socorrista (Fácil)',
            };

            return [
                'ok' => true,
                'score' => $score,
                'feedback' => "¡VICTORIA EN LA TERRAZA! Ganaste {$playerScore} - {$cpuScore} frente a {$rivalLabel} (partido a {$targetScore} pts) · Puntuación: {$score}/100.",
            ];
        }

        if ($phaseCode === 'snorkel') {
            $expectedSeed = (int) ($serverSecret['course_seed'] ?? 0);
            $submittedSeed = (int) ($submission['course_seed'] ?? -1);
            if ($expectedSeed <= 0 || $submittedSeed !== $expectedSeed) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'La inmersión no coincide con el recorrido activo del servidor. Reinicia la fase para volver a bucear.',
                ];
            }

            $timeLimitSec = max(45, (int) ($serverSecret['time_limit_sec'] ?? 95));
            $maxHearts = max(1, (int) ($serverSecret['max_hearts'] ?? 3));
            $minCollectibles = max(1, (int) ($serverSecret['min_collectibles'] ?? 6));
            $expectedCheckpoints = is_array($serverSecret['checkpoints'] ?? null) ? $serverSecret['checkpoints'] : [];
            $expectedCols = is_array($serverSecret['collectibles'] ?? null) ? $serverSecret['collectibles'] : [];
            $finishGate = is_array($serverSecret['finish_gate'] ?? null) ? $serverSecret['finish_gate'] : [];

            $durationMs = (int) ($submission['duration_ms'] ?? 0);
            if ($durationMs < 12000 || $durationMs > ($timeLimitSec + 4) * 1000) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El tiempo de inmersión no está dentro de los límites permitidos. Completa el recorrido antes de que termine la cuenta atrás.',
                ];
            }

            $heartsLeft = (int) ($submission['hearts_left'] ?? 0);
            if ($heartsLeft < 1 || $heartsLeft > $maxHearts) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Debes llegar a la boya final con al menos 1 corazón disponible.',
                ];
            }

            // Validar todos los checkpoints obligatorios en orden creciente
            $chkMap = [];
            foreach ($expectedCheckpoints as $chk) {
                if (is_array($chk) && isset($chk['id'])) {
                    $chkMap[(string) $chk['id']] = $chk;
                }
            }

            $passedChkRaw = is_array($submission['checkpoints_passed'] ?? null) ? $submission['checkpoints_passed'] : [];
            $validChkIds = [];
            $lastChkX = -1.0;
            $lastChkT = -1;

            foreach ($passedChkRaw as $entry) {
                if (!is_array($entry) || !is_string($entry['id'] ?? null)) {
                    continue;
                }
                $cid = trim((string) $entry['id']);
                if (!isset($chkMap[$cid]) || isset($validChkIds[$cid])) {
                    continue;
                }
                $ref = $chkMap[$cid];
                $px = (float) ($entry['x'] ?? 99999);
                $py = (float) ($entry['y'] ?? 99999);
                $tMs = (int) ($entry['t_ms'] ?? -1);
                $refX = (float) ($ref['x'] ?? 0);
                $refY = (float) ($ref['y'] ?? 210);
                $tol = ((float) ($ref['radius'] ?? 60)) + 55.0;

                if (
                    hypot($px - $refX, $py - $refY) <= $tol
                    && $refX > $lastChkX
                    && $tMs > $lastChkT
                    && $tMs <= ($durationMs + 2000)
                ) {
                    $validChkIds[$cid] = true;
                    $lastChkX = $refX;
                    $lastChkT = $tMs;
                }
            }

            if (count($validChkIds) < count($chkMap)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Asegúrate de atravesar en orden todas las boyas de control de la laguna antes de cruzar la meta.',
                ];
            }

            // Validar coleccionables recogidos
            $colMap = [];
            foreach ($expectedCols as $col) {
                if (is_array($col) && isset($col['id'])) {
                    $colMap[(string) $col['id']] = $col;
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
                $px = (float) ($entry['x'] ?? 99999);
                $py = (float) ($entry['y'] ?? 99999);
                $tol = ((float) ($ref['radius'] ?? 30)) + 40.0;

                if (hypot($px - (float) $ref['x'], $py - (float) $ref['y']) <= $tol) {
                    $validColIds[$cid] = true;
                }
            }

            $colCount = count($validColIds);
            if ($colCount < $minCollectibles) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => "¡Llegaste a la boya final! Pero recogiste {$colCount} tesoros y necesitas al menos {$minCollectibles} para completar la inmersión.",
                ];
            }

            // Validar llegada a la boya / cofre final
            $goal = is_array($submission['goal'] ?? null) ? $submission['goal'] : [];
            $gx = (float) ($goal['x'] ?? 0);
            $gy = (float) ($goal['y'] ?? 99999);
            $finishX = (float) ($finishGate['x'] ?? 3520);
            $finishY = (float) ($finishGate['y'] ?? 210);
            $finishTol = ((float) ($finishGate['radius'] ?? 90)) + 65.0;

            if ($gx < ($finishX - 80.0) || hypot($gx - $finishX, $gy - $finishY) > $finishTol) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Aún no has alcanzado la Boya / Cofre Final de Costa Adeje. ¡Sigue nadando hasta la meta!',
                ];
            }

            $totalCols = max(1, count($expectedCols));
            $colBonus = (int) round(($colCount / $totalCols) * 25);
            $heartsBonus = (int) round(($heartsLeft / $maxHearts) * 12);
            $remainingSec = max(0.0, $timeLimitSec - ($durationMs / 1000.0));
            $timeBonus = (int) round(min(1.0, ($remainingSec / max(1.0, (float) $timeLimitSec)) * 1.6) * 8);
            $score = min(100, 55 + $colBonus + $heartsBonus + $timeBonus);

            return [
                'ok' => true,
                'score' => $score,
                'feedback' => "¡INMERSIÓN COMPLETADA! Tesoros: {$colCount}/{$totalCols} · Corazones: {$heartsLeft}/{$maxHearts} · Puntuación: {$score}/100.",
            ];
        }

        return ['ok' => false, 'score' => 0, 'feedback' => 'Fase desconocida en Hotel Hard Rock.'];
    }

    /**
     * Generador de retos en servidor para la misión Excursión en buggy por el Teide (TFN-08):
     * - Fase única ('rally-buggy-teide'): Rally arcade 3D 16-bit en Las Cañadas del Teide contra máquinas IA.
     *
     * @param array<string, mixed> $phaseConfig
     * @return array{client_payload: array<string, mixed>, server_secret: array<string, mixed>}
     */
    private function createTenerifeBuggyTeideChallenge(string $phaseCode, array $phaseConfig): array
    {
        if ($phaseCode !== 'rally-buggy-teide') {
            throw new RuntimeException("Fase no soportada en tenerife-buggy-teide: {$phaseCode}");
        }

        $validDifficulties = ['easy', 'normal', 'hard', 'arcade1993'];
        $cfgDiffs = is_array($phaseConfig['difficulties'] ?? null)
            ? $phaseConfig['difficulties']
            : (is_array($phaseConfig['allowed_difficulties'] ?? null) ? $phaseConfig['allowed_difficulties'] : $validDifficulties);
        $allowedDifficulties = array_values(array_intersect(
            $validDifficulties,
            array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $cfgDiffs)
        ));
        if ($allowedDifficulties === []) {
            $allowedDifficulties = $validDifficulties;
        }

        $validBuggies = ['merengue-gt', 'teide-4x4', 'lava-turbo', 'arena-drift'];
        $cfgBuggies = is_array($phaseConfig['buggies'] ?? null)
            ? $phaseConfig['buggies']
            : (is_array($phaseConfig['allowed_buggies'] ?? null) ? $phaseConfig['allowed_buggies'] : $validBuggies);
        $allowedBuggies = array_values(array_intersect(
            $validBuggies,
            array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $cfgBuggies)
        ));
        if ($allowedBuggies === []) {
            $allowedBuggies = $validBuggies;
        }

        $laps = max(1, min(3, (int) ($phaseConfig['laps'] ?? 2)));
        $checkpointCount = max(3, min(6, (int) ($phaseConfig['checkpoint_count'] ?? 4)));
        $rivalCount = max(2, min(5, (int) ($phaseConfig['rival_count'] ?? 3)));
        $mineralCount = max(6, min(14, (int) ($phaseConfig['mineral_count'] ?? 10)));
        $totalRacers = $rivalCount + 1;
        $trackSeed = random_int(1000, 999999);

        $difficultyRules = [
            'easy' => [
                'start_time_sec' => 42,
                'checkpoint_bonus_sec' => 28,
                'max_finish_position' => $totalRacers,
                'label' => 'Fácil · Explorador de Las Cañadas',
            ],
            'normal' => [
                'start_time_sec' => 34,
                'checkpoint_bonus_sec' => 22,
                'max_finish_position' => min(3, $totalRacers),
                'label' => 'Normal · Piloto del Teide',
            ],
            'hard' => [
                'start_time_sec' => 28,
                'checkpoint_bonus_sec' => 18,
                'max_finish_position' => min(2, $totalRacers),
                'label' => 'Difícil · Desafío Volcánico',
            ],
            'arcade1993' => [
                'start_time_sec' => 24,
                'checkpoint_bonus_sec' => 15,
                'max_finish_position' => min(2, $totalRacers),
                'label' => 'Arcade 1993 · Experto MAME',
            ],
        ];

        $checkpointIds = [];
        for ($lap = 1; $lap <= $laps; $lap++) {
            for ($cp = 1; $cp <= $checkpointCount; $cp++) {
                $checkpointIds[] = "l{$lap}-cp{$cp}";
            }
        }
        $checkpointIds[] = 'finish';

        $mineralIds = [];
        $minerals = [];
        for ($m = 1; $m <= $mineralCount; $m++) {
            $mid = 'min-' . $m;
            $mineralIds[] = $mid;
            $minerals[] = [
                'id' => $mid,
                'kind' => ($m % 3 === 0) ? 'merengue' : 'crystal',
            ];
        }

        $rivalCatalog = [
            ['id' => 'mk-01', 'code' => 'MK-01', 'name' => 'CRONOS', 'personality' => 'technical'],
            ['id' => 'mk-02', 'code' => 'MK-02', 'name' => 'VULCANO', 'personality' => 'aggressive'],
            ['id' => 'mk-03', 'code' => 'MK-03', 'name' => 'SIROCO', 'personality' => 'speedster'],
            ['id' => 'mk-04', 'code' => 'MK-04', 'name' => 'CALDERA', 'personality' => 'technical'],
            ['id' => 'mk-05', 'code' => 'MK-05', 'name' => 'OBSIDIANA', 'personality' => 'aggressive'],
        ];
        $rivals = array_slice($rivalCatalog, 0, $rivalCount);

        $minRealisticMs = max(20000, $laps * 10000);

        return [
            'client_payload' => [
                'mode' => 'rally-buggy-teide',
                'title' => 'Rally Volcánico en Buggy · Las Cañadas',
                'instructions' => 'Elige tu nivel de dificultad y tu buggy, compite contra las máquinas piloto por Las Cañadas del Teide, sigue los avisos del copiloto y cruza todos los checkpoints antes de que se agote el reloj.',
                'track_seed' => $trackSeed,
                'allowed_difficulties' => $allowedDifficulties,
                'allowed_buggies' => $allowedBuggies,
                'laps' => $laps,
                'checkpoint_count' => $checkpointCount,
                'checkpoint_ids' => $checkpointIds,
                'rival_count' => $rivalCount,
                'total_racers' => $totalRacers,
                'rivals' => $rivals,
                'mineral_count' => $mineralCount,
                'minerals' => $minerals,
                'difficulty_rules' => $difficultyRules,
            ],
            'server_secret' => [
                'track_seed' => $trackSeed,
                'allowed_difficulties' => $allowedDifficulties,
                'allowed_buggies' => $allowedBuggies,
                'laps' => $laps,
                'checkpoint_count' => $checkpointCount,
                'checkpoint_ids' => $checkpointIds,
                'rival_count' => $rivalCount,
                'total_racers' => $totalRacers,
                'minerals' => $mineralIds,
                'difficulty_rules' => $difficultyRules,
                'min_realistic_ms' => $minRealisticMs,
            ],
        ];
    }

    /**
     * Validación en servidor de los resultados enviados por el rally 3D de buggies por el Teide.
     *
     * @param array<string, mixed> $serverSecret
     * @param array<string, mixed> $submission
     * @return array{ok: bool, score: int, feedback: string}
     */
    private function validateTenerifeBuggyTeideSubmission(
        string $phaseCode,
        array $serverSecret,
        array $submission
    ): array {
        if ($phaseCode !== 'rally-buggy-teide') {
            return ['ok' => false, 'score' => 0, 'feedback' => 'Fase desconocida en Excursión en buggy por el Teide.'];
        }

        $expectedSeed = (int) ($serverSecret['track_seed'] ?? 0);
        if (array_key_exists('track_seed', $submission)) {
            $submittedSeed = (int) $submission['track_seed'];
            if ($expectedSeed <= 0 || $submittedSeed !== $expectedSeed) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'La carrera no coincide con la sesión activa del servidor. Reinicia el rally para volver a correr.',
                ];
            }
        }

        $allowedDifficulties = is_array($serverSecret['allowed_difficulties'] ?? null)
            ? $serverSecret['allowed_difficulties']
            : ['easy', 'normal', 'hard', 'arcade1993'];
        $allowedBuggies = is_array($serverSecret['allowed_buggies'] ?? null)
            ? $serverSecret['allowed_buggies']
            : ['merengue-gt', 'teide-4x4', 'lava-turbo', 'arena-drift'];

        $difficulty = strtolower(trim((string) ($submission['difficulty'] ?? '')));
        if (!in_array($difficulty, $allowedDifficulties, true)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El nivel de dificultad seleccionado no es válido para este rally.',
            ];
        }

        $buggyId = strtolower(trim((string) ($submission['buggy_id'] ?? '')));
        if (!in_array($buggyId, $allowedBuggies, true)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El buggy seleccionado no es válido.',
            ];
        }

        $completed = ($submission['completed'] ?? false) === true;
        $expectedLaps = max(1, (int) ($serverSecret['laps'] ?? 2));
        $lapsCompleted = (int) ($submission['laps_completed'] ?? 0);
        if (!$completed || $lapsCompleted !== $expectedLaps) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => "Debes completar las {$expectedLaps} vueltas del circuito de Las Cañadas para superar la misión.",
            ];
        }

        $expectedCheckpoints = is_array($serverSecret['checkpoint_ids'] ?? null)
            ? array_values(array_map('strval', $serverSecret['checkpoint_ids']))
            : [];
        $submittedCheckpointsRaw = is_array($submission['checkpoints_passed'] ?? null)
            ? $submission['checkpoints_passed']
            : [];
        $submittedCheckpoints = [];
        $seenCheckpoints = [];
        foreach ($submittedCheckpointsRaw as $cpVal) {
            if (!is_string($cpVal)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El registro de checkpoints no tiene un formato válido.',
                ];
            }
            $cleanCp = trim($cpVal);
            if ($cleanCp === '' || isset($seenCheckpoints[$cleanCp])) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se han detectado checkpoints duplicados o inválidos en el recorrido.',
                ];
            }
            $seenCheckpoints[$cleanCp] = true;
            $submittedCheckpoints[] = $cleanCp;
        }

        if ($expectedCheckpoints === [] || $submittedCheckpoints !== $expectedCheckpoints) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'Debes cruzar todos los arcos de checkpoint en orden antes de llegar a la línea de meta.',
            ];
        }

        $minRealisticMs = max(20000, (int) ($serverSecret['min_realistic_ms'] ?? 20000));
        $elapsedMs = (int) ($submission['elapsed_ms'] ?? 0);
        if ($elapsedMs < $minRealisticMs || $elapsedMs > (30 * 60 * 1000)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El tiempo total de la carrera no es coherente. Completa las vueltas en pista.',
            ];
        }

        $lapTimesRaw = is_array($submission['lap_times_ms'] ?? null) ? $submission['lap_times_ms'] : [];
        if (count($lapTimesRaw) !== $expectedLaps) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'Faltan tiempos parciales de vuelta para validar el rally.',
            ];
        }

        $sumLapMs = 0;
        $minLapMs = max(6000, (int) floor($minRealisticMs / $expectedLaps) - 3000);
        foreach ($lapTimesRaw as $lt) {
            $lapMs = (int) $lt;
            if ($lapMs < $minLapMs || $lapMs > (20 * 60 * 1000)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Uno de los tiempos de vuelta registrados no es coherente.',
                ];
            }
            $sumLapMs += $lapMs;
        }
        if (abs($sumLapMs - $elapsedMs) > 2500) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'La suma de los tiempos por vuelta no coincide con el cronómetro total.',
            ];
        }

        $timeRemainingMs = (int) ($submission['time_remaining_ms'] ?? 0);
        if ($timeRemainingMs <= 0) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El reloj de checkpoint llegó a cero antes de cruzar la meta. ¡Lanza el turbo y vuelve a intentarlo!',
            ];
        }

        $expectedTotalRacers = max(2, (int) ($serverSecret['total_racers'] ?? 4));
        $submittedTotalRacers = (int) ($submission['total_racers'] ?? $expectedTotalRacers);
        if ($submittedTotalRacers !== $expectedTotalRacers) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El número de corredores de la parrilla no coincide con el reto activo.',
            ];
        }

        $finishPosition = (int) ($submission['finish_position'] ?? 0);
        if ($finishPosition < 1 || $finishPosition > $expectedTotalRacers) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'La posición final registrada no es válida.',
            ];
        }

        $difficultyRules = is_array($serverSecret['difficulty_rules'] ?? null) ? $serverSecret['difficulty_rules'] : [];
        $rule = is_array($difficultyRules[$difficulty] ?? null) ? $difficultyRules[$difficulty] : [];
        $maxFinishPos = max(1, min($expectedTotalRacers, (int) ($rule['max_finish_position'] ?? match ($difficulty) {
            'easy' => $expectedTotalRacers,
            'normal' => min(3, $expectedTotalRacers),
            default => min(2, $expectedTotalRacers),
        })));

        if ($finishPosition > $maxFinishPos) {
            $targetText = $maxFinishPos === 1
                ? 'en 1ª posición'
                : "entre los {$maxFinishPos} primeros";
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => "¡Gran carrera por Las Cañadas! En este nivel necesitas terminar {$targetText} (terminaste {$finishPosition}º). Ajusta la dificultad o repite con más derrape y turbo.",
            ];
        }

        $expectedMinerals = is_array($serverSecret['minerals'] ?? null)
            ? array_values(array_map('strval', $serverSecret['minerals']))
            : [];
        $mineralSet = array_fill_keys($expectedMinerals, true);
        $submittedMineralsRaw = is_array($submission['minerals_collected'] ?? null)
            ? $submission['minerals_collected']
            : [];
        $seenMinerals = [];
        foreach ($submittedMineralsRaw as $mVal) {
            if (!is_string($mVal)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El listado de muestras minerales recogidas no es válido.',
                ];
            }
            $cleanMid = trim($mVal);
            if ($cleanMid === '' || !isset($mineralSet[$cleanMid]) || isset($seenMinerals[$cleanMid])) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se han detectado muestras minerales no válidas o duplicadas.',
                ];
            }
            $seenMinerals[$cleanMid] = true;
        }

        $mineralCount = count($seenMinerals);
        $totalMinerals = max(1, count($expectedMinerals));
        $driftSeconds = max(0.0, min(600.0, (float) ($submission['drift_seconds'] ?? 0.0)));

        $posBonus = match ($finishPosition) {
            1 => 18,
            2 => 12,
            3 => 6,
            default => 0,
        };
        $diffBonus = match ($difficulty) {
            'arcade1993' => 14,
            'hard' => 10,
            'normal' => 6,
            default => 0,
        };
        $mineralPts = (int) round(($mineralCount / $totalMinerals) * 5);
        $driftPts = $driftSeconds >= 8.0 ? 3 : ($driftSeconds >= 4.0 ? 2 : ($driftSeconds >= 1.5 ? 1 : 0));
        $extraBonus = min(8, $mineralPts + $driftPts);
        $score = min(100, 60 + $posBonus + $diffBonus + $extraBonus);

        $diffLabel = (string) ($rule['label'] ?? match ($difficulty) {
            'arcade1993' => 'Arcade 1993',
            'hard' => 'Difícil',
            'normal' => 'Normal',
            default => 'Fácil',
        });
        $totalSec = $elapsedMs / 1000.0;
        $mins = (int) floor($totalSec / 60.0);
        $secs = $totalSec - ($mins * 60.0);
        $timeStr = sprintf('%d:%04.1f', $mins, $secs);
        $medalLabel = $finishPosition === 1 ? '🏆 ¡CAMPEONA DEL TEIDE!' : '🏁 ¡RALLY VOLCÁNICO COMPLETADO!';

        return [
            'ok' => true,
            'score' => $score,
            'feedback' => "{$medalLabel} Puesto: {$finishPosition}º/{$expectedTotalRacers} · Nivel: {$diffLabel} · Tiempo: {$timeStr} · Muestras: {$mineralCount}/{$totalMinerals} · Puntuación: {$score}/100.",
        ];
    }

    /**
     * Generador de retos en servidor para la misión Kayak con delfines en Los Gigantes (TFN-05):
     * - Fase única ('kayak-cuevas-delfines'): Travesía 3D en primera persona con embarque en el kayak,
     *   trazado luminoso sobre el agua, 4 cuevas marinas navegables (entrar y salir) y delfines en libertad.
     *
     * @param array<string, mixed> $phaseConfig
     * @return array{client_payload: array<string, mixed>, server_secret: array<string, mixed>}
     */
    private function createTenerifeKayakLosGigantesChallenge(string $phaseCode, array $phaseConfig): array
    {
        if ($phaseCode !== 'kayak-cuevas-delfines') {
            throw new RuntimeException("Fase no soportada en tenerife-kayak-los-gigantes: {$phaseCode}");
        }

        $validModes = ['calm', 'explorer'];
        $cfgModes = is_array($phaseConfig['modes'] ?? null)
            ? $phaseConfig['modes']
            : (is_array($phaseConfig['allowed_modes'] ?? null) ? $phaseConfig['allowed_modes'] : $validModes);
        $allowedModes = array_values(array_intersect(
            $validModes,
            array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $cfgModes)
        ));
        if ($allowedModes === []) {
            $allowedModes = $validModes;
        }

        $validKayaks = ['merengue-coral', 'atlantico-azul', 'sol-canario', 'turquesa-wave'];
        $cfgKayaks = is_array($phaseConfig['kayaks'] ?? null)
            ? $phaseConfig['kayaks']
            : (is_array($phaseConfig['allowed_kayaks'] ?? null) ? $phaseConfig['allowed_kayaks'] : $validKayaks);
        $allowedKayaks = array_values(array_intersect(
            $validKayaks,
            array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $cfgKayaks)
        ));
        if ($allowedKayaks === []) {
            $allowedKayaks = $validKayaks;
        }

        $caveCount = 4;
        $dolphinPodCount = max(3, min(5, (int) ($phaseConfig['dolphin_pod_count'] ?? 4)));
        $shellCount = max(6, min(12, (int) ($phaseConfig['shell_count'] ?? 8)));
        $routeSeed = random_int(1000, 999999);

        $caves = [
            [
                'id' => 'cave-1',
                'order' => 1,
                'name' => 'Cueva del Eco Basáltico',
                'theme' => 'basalt',
            ],
            [
                'id' => 'cave-2',
                'order' => 2,
                'name' => 'Gruta de la Luz Turquesa',
                'theme' => 'turquoise',
            ],
            [
                'id' => 'cave-3',
                'order' => 3,
                'name' => 'Cueva de los Cristales Marinos',
                'theme' => 'crystal',
            ],
            [
                'id' => 'cave-4',
                'order' => 4,
                'name' => 'Cueva del Delfín Guardián',
                'theme' => 'guardian',
            ],
        ];
        $caveIds = array_map(static fn (array $c): string => (string) $c['id'], $caves);

        $dolphinPods = [];
        for ($p = 1; $p <= $dolphinPodCount; $p++) {
            $dolphinPods[] = 'pod-' . $p;
        }

        $shells = [];
        for ($s = 1; $s <= $shellCount; $s++) {
            $shells[] = 'shell-' . $s;
        }

        $minRealisticMs = 25000;

        return [
            'client_payload' => [
                'mode' => 'kayak-cuevas-delfines',
                'title' => 'Travesía 3D en Kayak · Los Gigantes',
                'instructions' => 'Sube al kayak desde el embarcadero, sigue el trazado luminoso sobre el agua y el minimapa, entra hasta el interior y vuelve a salir de las 4 cuevas marinas, avista delfines en libertad y cruza la boya final.',
                'route_seed' => $routeSeed,
                'allowed_modes' => $allowedModes,
                'allowed_kayaks' => $allowedKayaks,
                'cave_count' => $caveCount,
                'caves' => $caves,
                'dolphin_pod_count' => $dolphinPodCount,
                'dolphin_pods' => $dolphinPods,
                'shell_count' => $shellCount,
                'shells' => $shells,
                'min_realistic_ms' => $minRealisticMs,
            ],
            'server_secret' => [
                'route_seed' => $routeSeed,
                'allowed_modes' => $allowedModes,
                'allowed_kayaks' => $allowedKayaks,
                'caves' => $caveIds,
                'dolphin_pods' => $dolphinPods,
                'shells' => $shells,
                'min_realistic_ms' => $minRealisticMs,
            ],
        ];
    }

    /**
     * Validación en servidor de la travesía 3D en kayak por Los Gigantes.
     *
     * @param array<string, mixed> $serverSecret
     * @param array<string, mixed> $submission
     * @return array{ok: bool, score: int, feedback: string}
     */
    private function validateTenerifeKayakLosGigantesSubmission(
        string $phaseCode,
        array $serverSecret,
        array $submission
    ): array {
        if ($phaseCode !== 'kayak-cuevas-delfines') {
            return ['ok' => false, 'score' => 0, 'feedback' => 'Fase desconocida en Kayak con delfines en Los Gigantes.'];
        }

        $expectedSeed = (int) ($serverSecret['route_seed'] ?? 0);
        $submittedSeed = (int) ($submission['route_seed'] ?? -1);
        if ($expectedSeed <= 0 || $submittedSeed !== $expectedSeed) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'La travesía no coincide con la sesión activa del servidor. Reinicia la misión para volver a navegar.',
            ];
        }

        $allowedModes = is_array($serverSecret['allowed_modes'] ?? null)
            ? $serverSecret['allowed_modes']
            : ['calm', 'explorer'];
        $allowedKayaks = is_array($serverSecret['allowed_kayaks'] ?? null)
            ? $serverSecret['allowed_kayaks']
            : ['merengue-coral', 'atlantico-azul', 'sol-canario', 'turquesa-wave'];

        $mode = strtolower(trim((string) ($submission['mode'] ?? '')));
        if (!in_array($mode, $allowedModes, true)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El modo de navegación seleccionado no es válido.',
            ];
        }

        $kayakId = strtolower(trim((string) ($submission['kayak_id'] ?? '')));
        if (!in_array($kayakId, $allowedKayaks, true)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El diseño de kayak seleccionado no es válido.',
            ];
        }

        $boardedKayak = ($submission['boarded_kayak'] ?? false) === true;
        if (!$boardedKayak) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'Debes subir al kayak en el embarcadero antes de iniciar la travesía.',
            ];
        }

        $finishReached = ($submission['finish_reached'] ?? false) === true;
        if (!$finishReached) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'Cruza la Boya de Meta tras completar las 4 cuevas marinas para terminar la travesía.',
            ];
        }

        $minRealisticMs = max(25000, (int) ($serverSecret['min_realistic_ms'] ?? 25000));
        $elapsedMs = (int) ($submission['elapsed_ms'] ?? 0);
        if ($elapsedMs < $minRealisticMs || $elapsedMs > (45 * 60 * 1000)) {
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => 'El tiempo total de la travesía no es coherente. Navega con calma por las 4 cuevas hasta la meta.',
            ];
        }

        $expectedCaves = is_array($serverSecret['caves'] ?? null)
            ? array_values(array_map('strval', $serverSecret['caves']))
            : ['cave-1', 'cave-2', 'cave-3', 'cave-4'];
        $expectedCaveSet = array_fill_keys($expectedCaves, true);

        $cavesVisitedRaw = is_array($submission['caves_visited'] ?? null)
            ? $submission['caves_visited']
            : [];

        $validatedCaves = [];
        $intervals = [];
        foreach ($cavesVisitedRaw as $entry) {
            if (!is_array($entry) || !is_string($entry['id'] ?? null)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El registro de cuevas visitadas no tiene un formato válido.',
                ];
            }
            $cid = trim((string) $entry['id']);
            if ($cid === '' || !isset($expectedCaveSet[$cid]) || isset($validatedCaves[$cid])) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se han detectado cuevas duplicadas o no válidas en el registro.',
                ];
            }

            $enteredAt = (int) ($entry['entered_at_ms'] ?? -1);
            $deepReachedAt = (int) ($entry['deep_reached_at_ms'] ?? -1);
            $exitedAt = (int) ($entry['exited_at_ms'] ?? -1);

            if (
                $enteredAt < 2000
                || $deepReachedAt <= ($enteredAt + 800)
                || $exitedAt <= ($deepReachedAt + 800)
                || $exitedAt > ($elapsedMs + 1000)
            ) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'En cada cueva debes entrar hasta el interior luminoso y volver a salir al mar abierto.',
                ];
            }

            $validatedCaves[$cid] = true;
            $intervals[] = [
                'id' => $cid,
                'start' => $enteredAt,
                'end' => $exitedAt,
            ];
        }

        if (count($validatedCaves) !== count($expectedCaves)) {
            $missing = count($expectedCaves) - count($validatedCaves);
            return [
                'ok' => false,
                'score' => 0,
                'feedback' => "Todavía te faltan {$missing} cuevas marinas por explorar y cerrar (entrar y salir) antes de llegar a la meta.",
            ];
        }

        // Comprobar que no existen dos cuevas visitadas simultáneamente con intervalos imposibles solapados
        usort($intervals, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        $prevEnd = -1;
        foreach ($intervals as $iv) {
            if ($prevEnd > 0 && $iv['start'] < $prevEnd) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Los tiempos de entrada y salida de las cuevas se solapan de forma no válida.',
                ];
            }
            $prevEnd = $iv['end'];
        }

        $expectedPods = is_array($serverSecret['dolphin_pods'] ?? null)
            ? array_values(array_map('strval', $serverSecret['dolphin_pods']))
            : ['pod-1', 'pod-2', 'pod-3', 'pod-4'];
        $podSet = array_fill_keys($expectedPods, true);
        $podsRaw = is_array($submission['dolphins_spotted'] ?? null) ? $submission['dolphins_spotted'] : [];
        $seenPods = [];
        foreach ($podsRaw as $pVal) {
            if (!is_string($pVal)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El registro de manadas de delfines avistadas no es válido.',
                ];
            }
            $cleanPid = trim($pVal);
            if ($cleanPid === '' || !isset($podSet[$cleanPid]) || isset($seenPods[$cleanPid])) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se han detectado avistamientos de delfines no válidos o duplicados.',
                ];
            }
            $seenPods[$cleanPid] = true;
        }

        $expectedShells = is_array($serverSecret['shells'] ?? null)
            ? array_values(array_map('strval', $serverSecret['shells']))
            : ['shell-1', 'shell-2', 'shell-3', 'shell-4', 'shell-5', 'shell-6', 'shell-7', 'shell-8'];
        $shellSet = array_fill_keys($expectedShells, true);
        $shellsRaw = is_array($submission['shells_collected'] ?? null) ? $submission['shells_collected'] : [];
        $seenShells = [];
        foreach ($shellsRaw as $sVal) {
            if (!is_string($sVal)) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'El registro de conchas y merengues recogidos no es válido.',
                ];
            }
            $cleanSid = trim($sVal);
            if ($cleanSid === '' || !isset($shellSet[$cleanSid]) || isset($seenShells[$cleanSid])) {
                return [
                    'ok' => false,
                    'score' => 0,
                    'feedback' => 'Se han detectado conchas o merengues no válidos o duplicados.',
                ];
            }
            $seenShells[$cleanSid] = true;
        }

        $validDolphins = count($seenPods);
        $totalDolphins = max(1, count($expectedPods));
        $validShells = count($seenShells);
        $totalShells = max(1, count($expectedShells));

        $dolphinBonus = (int) round(($validDolphins / $totalDolphins) * 18);
        $shellBonus = (int) round(($validShells / $totalShells) * 10);
        if ($mode === 'explorer') {
            $modeBonus = 7;
        } else {
            $modeBonus = ($validDolphins >= $totalDolphins && $validShells >= (int) ceil($totalShells / 2))
                ? 4
                : ($elapsedMs <= 240000 ? 3 : 2);
        }

        $score = min(100, 65 + $dolphinBonus + $shellBonus + $modeBonus);

        $totalSec = $elapsedMs / 1000.0;
        $mins = (int) floor($totalSec / 60.0);
        $secs = $totalSec - ($mins * 60.0);
        $timeStr = sprintf('%d:%04.1f', $mins, $secs);
        $modeLabel = $mode === 'explorer' ? 'Explorador Atlántico' : 'Paseo Tranquilo';

        return [
            'ok' => true,
            'score' => $score,
            'feedback' => "🛶 ¡TRAVESÍA POR LOS GIGANTES COMPLETADA! Cuevas: 4/4 · Delfines: {$validDolphins}/{$totalDolphins} · Conchas: {$validShells}/{$totalShells} · Modo: {$modeLabel} · Tiempo: {$timeStr} · Puntuación: {$score}/100.",
        ];
    }
}
