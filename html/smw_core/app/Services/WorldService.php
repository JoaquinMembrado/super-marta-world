<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;

final class WorldService
{
    public function __construct(
        private readonly Database $database,
        private readonly Config $config
    ) {
    }

    /**
     * Comprueba si un módulo de minijuego está instalado:
     * - Retrocompatible: existe missions/{module}/index.html
     * - Por fases separadas: existen missions/{module}/{phase_code}.html para todas las fases activas
     *
     * @param array<int, string> $phaseCodes
     */
    public function isModuleInstalled(?string $gameModule, array $phaseCodes = []): bool
    {
        if (!is_string($gameModule)) {
            return false;
        }
        $clean = strtolower(trim($gameModule));
        if ($clean === '' || preg_match('/^[a-z0-9-]+$/', $clean) !== 1) {
            return false;
        }
        $gamesRoot = rtrim((string) $this->config->get('paths.games', ''), '/');
        if ($gamesRoot === '') {
            return false;
        }

        $moduleDir = $gamesRoot . '/missions/' . $clean;
        if (is_file($moduleDir . '/index.html')) {
            return true;
        }

        if ($phaseCodes === []) {
            return false;
        }

        foreach ($phaseCodes as $phaseCode) {
            $cleanPhase = strtolower(trim($phaseCode));
            if ($cleanPhase === '' || preg_match('/^[a-z0-9-]+$/', $cleanPhase) !== 1) {
                return false;
            }
            if (!is_file($moduleDir . '/' . $cleanPhase . '.html')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listActiveWorlds(int $userId): array
    {
        $pdo = $this->database->getConnection();

        $stmt = $pdo->query(
            "SELECT id, slug, name, subtitle, description, map_theme, image_path, display_order
             FROM worlds
             WHERE status = 'active'
             ORDER BY display_order ASC, id ASC"
        );
        $worlds = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        foreach ($worlds as &$world) {
            $worldId = (int) $world['id'];

            $totStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM missions WHERE world_id = :wid AND status = 'published'"
            );
            $totStmt->execute(['wid' => $worldId]);
            $totalMissions = (int) $totStmt->fetchColumn();
            $totStmt->closeCursor();

            $compStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM user_mission_progress ump
                 INNER JOIN missions m ON m.id = ump.mission_id
                 WHERE ump.user_id = :uid AND ump.status = 'completed'
                   AND m.world_id = :wid AND m.status = 'published'"
            );
            $compStmt->execute(['uid' => $userId, 'wid' => $worldId]);
            $completedMissions = (int) $compStmt->fetchColumn();
            $compStmt->closeCursor();

            $world['total_missions'] = $totalMissions;
            $world['completed_missions'] = $completedMissions;
            $world['progress_percent'] = $totalMissions > 0
                ? (int) round(($completedMissions / $totalMissions) * 100)
                : 0;
        }
        unset($world);

        return $worlds;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getWorldMapData(string $worldSlug, int $userId): ?array
    {
        $cleanSlug = strtolower(trim($worldSlug));
        if ($cleanSlug === '' || preg_match('/^[a-z0-9-]+$/', $cleanSlug) !== 1) {
            return null;
        }

        $pdo = $this->database->getConnection();
        $wStmt = $pdo->prepare(
            "SELECT id, slug, name, subtitle, description, map_theme, image_path, display_order
             FROM worlds
             WHERE slug = :slug AND status = 'active'
             LIMIT 1"
        );
        $wStmt->execute(['slug' => $cleanSlug]);
        $world = $wStmt->fetch(PDO::FETCH_ASSOC);
        $wStmt->closeCursor();
        if (!is_array($world)) {
            return null;
        }

        $worldId = (int) $world['id'];

        $mStmt = $pdo->prepare(
            "SELECT id, world_id, slug, code, name, zone_label, short_description, description,
                    icon_key, image_path, game_module, map_x, map_y, is_final_stage,
                    is_repeatable, reward_first_time_only, display_order
             FROM missions
             WHERE world_id = :wid AND status = 'published'
             ORDER BY display_order ASC, id ASC"
        );
        $mStmt->execute(['wid' => $worldId]);
        $rawMissions = $mStmt->fetchAll(PDO::FETCH_ASSOC);
        $mStmt->closeCursor();

        if ($rawMissions === []) {
            return [
                'world' => $world,
                'missions' => [],
                'edges' => [],
                'rewards' => [],
                'stats' => [
                    'total_missions' => 0,
                    'completed_missions' => 0,
                    'available_missions' => 0,
                    'total_phases' => 0,
                    'completed_phases' => 0,
                    'rewards_earned' => 0,
                    'rewards_total' => 0,
                    'progress_percent' => 0,
                ],
            ];
        }

        $missionIds = array_map(static fn (array $m): int => (int) $m['id'], $rawMissions);
        $placeholders = implode(',', array_fill(0, count($missionIds), '?'));

        // Progreso de misiones del usuario
        $umpStmt = $pdo->prepare(
            "SELECT mission_id, status, attempts_count, best_score, started_at, completed_at
             FROM user_mission_progress
             WHERE user_id = ? AND mission_id IN ({$placeholders})"
        );
        $umpStmt->execute(array_merge([$userId], $missionIds));
        $missionProgressMap = [];
        foreach ($umpStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $missionProgressMap[(int) $row['mission_id']] = $row;
        }
        $umpStmt->closeCursor();

        // Requisitos de desbloqueo
        $reqStmt = $pdo->prepare(
            "SELECT mr.mission_id, mr.requirement_type, mr.required_mission_id, mr.required_count, mr.description,
                    rm.name AS required_mission_name, rm.slug AS required_mission_slug
             FROM mission_requirements mr
             LEFT JOIN missions rm ON rm.id = mr.required_mission_id
             WHERE mr.mission_id IN ({$placeholders})
             ORDER BY mr.id ASC"
        );
        $reqStmt->execute($missionIds);
        $requirementsByMission = [];
        foreach ($reqStmt->fetchAll(PDO::FETCH_ASSOC) as $req) {
            $requirementsByMission[(int) $req['mission_id']][] = $req;
        }
        $reqStmt->closeCursor();

        // Fases activas por misión
        $phStmt = $pdo->prepare(
            "SELECT id, mission_id, phase_code, name, description, display_order, phase_type,
                    validation_type, fragment_code, min_duration_seconds
             FROM mission_phases
             WHERE mission_id IN ({$placeholders}) AND status = 'active'
             ORDER BY mission_id ASC, display_order ASC, id ASC"
        );
        $phStmt->execute($missionIds);
        $phasesByMission = [];
        foreach ($phStmt->fetchAll(PDO::FETCH_ASSOC) as $ph) {
            $phasesByMission[(int) $ph['mission_id']][] = $ph;
        }
        $phStmt->closeCursor();

        // Progreso de fases del usuario
        $uppStmt = $pdo->prepare(
            "SELECT phase_id, mission_id, status, score, fragment_obtained, completed_at
             FROM user_phase_progress
             WHERE user_id = ? AND mission_id IN ({$placeholders})"
        );
        $uppStmt->execute(array_merge([$userId], $missionIds));
        $phaseProgressMap = [];
        foreach ($uppStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $phaseProgressMap[(int) $row['phase_id']] = $row;
        }
        $uppStmt->closeCursor();

        // Recompensas del mundo
        $rewStmt = $pdo->prepare(
            "SELECT gr.id, gr.mission_id, gr.reward_type, gr.reward_code, gr.title, gr.description, gr.icon_key,
                    ur.obtained_at
             FROM game_rewards gr
             LEFT JOIN user_rewards ur ON ur.reward_id = gr.id AND ur.user_id = ?
             WHERE gr.mission_id IN ({$placeholders}) AND gr.status = 'active'
             ORDER BY gr.id ASC"
        );
        $rewStmt->execute(array_merge([$userId], $missionIds));
        $rewards = $rewStmt->fetchAll(PDO::FETCH_ASSOC);
        $rewStmt->closeCursor();

        $rewardsByMission = [];
        $rewardsEarned = 0;
        foreach ($rewards as $rew) {
            $rew['obtained'] = $rew['obtained_at'] !== null;
            if ($rew['obtained']) {
                $rewardsEarned++;
            }
            $rewardsByMission[(int) $rew['mission_id']][] = $rew;
        }

        // Conjunto de misiones completadas por el usuario en este mundo
        $completedMissionIds = [];
        foreach ($missionProgressMap as $mid => $prog) {
            if ((string) $prog['status'] === 'completed') {
                $completedMissionIds[$mid] = true;
            }
        }
        $completedWorldCount = count($completedMissionIds);

        // Desbloqueos administrativos manuales (degradación segura si la migración 011 aún no está aplicada)
        $manualUnlocksMap = [];
        try {
            $umuStmt = $pdo->prepare(
                "SELECT mission_id, unlocked_by_admin_id, reason_code, created_at
                 FROM user_mission_unlocks
                 WHERE user_id = ? AND mission_id IN ({$placeholders})"
            );
            $umuStmt->execute(array_merge([$userId], $missionIds));
            foreach ($umuStmt->fetchAll(PDO::FETCH_ASSOC) as $umuRow) {
                $manualUnlocksMap[(int) $umuRow['mission_id']] = [
                    'unlocked_by_admin_id' => $umuRow['unlocked_by_admin_id'] !== null ? (int) $umuRow['unlocked_by_admin_id'] : null,
                    'reason_code' => (string) ($umuRow['reason_code'] ?? 'free_exploration'),
                    'created_at' => is_string($umuRow['created_at'] ?? null) ? $umuRow['created_at'] : null,
                ];
            }
            $umuStmt->closeCursor();
        } catch (PDOException) {
            $manualUnlocksMap = [];
        }

        // Construir misiones enriquecidas + coordenadas para aristas del mapa
        $missions = [];
        $missionCoordById = [];
        $totalPhases = 0;
        $completedPhases = 0;
        $availableMissions = 0;

        foreach ($rawMissions as $m) {
            $mid = (int) $m['id'];
            $reqs = $requirementsByMission[$mid] ?? [];
            $missingReqs = [];

            foreach ($reqs as $req) {
                $type = (string) $req['requirement_type'];
                if ($type === 'mission_completed' && $req['required_mission_id'] !== null) {
                    $reqMid = (int) $req['required_mission_id'];
                    if (!isset($completedMissionIds[$reqMid])) {
                        $missingReqs[] = (string) ($req['required_mission_name'] ?: ($req['description'] ?? 'Misión previa'));
                    }
                } elseif ($type === 'min_world_missions_completed' && $req['required_count'] !== null) {
                    $needed = (int) $req['required_count'];
                    if ($completedWorldCount < $needed) {
                        $missingReqs[] = "Completar al menos {$needed} misiones del mundo";
                    }
                }
            }

            $naturallyUnlocked = $missingReqs === [];
            $manuallyUnlocked = isset($manualUnlocksMap[$mid]);
            $unlocked = $naturallyUnlocked || $manuallyUnlocked;
            $prog = $missionProgressMap[$mid] ?? null;

            if ($prog !== null && (string) $prog['status'] === 'completed') {
                $state = 'completed';
            } elseif (!$unlocked) {
                $state = 'locked';
            } elseif ($prog !== null && (string) $prog['status'] === 'in_progress') {
                $state = 'in_progress';
                $availableMissions++;
            } else {
                $state = 'available';
                $availableMissions++;
            }

            $missionPhases = $phasesByMission[$mid] ?? [];
            $mTotalPhases = count($missionPhases);
            $mCompPhases = 0;
            $enrichedPhases = [];

            foreach ($missionPhases as $ph) {
                $pid = (int) $ph['id'];
                $pProg = $phaseProgressMap[$pid] ?? null;
                $pCompleted = $pProg !== null && (string) $pProg['status'] === 'completed';
                if ($pCompleted) {
                    $mCompPhases++;
                    $pState = 'completed';
                } elseif (!$unlocked) {
                    $pState = 'locked';
                } elseif ($pProg !== null) {
                    $pState = 'in_progress';
                } else {
                    $pState = 'available';
                }

                $enrichedPhases[] = array_merge($ph, [
                    'state' => $pState,
                    'score' => $pProg !== null && $pProg['score'] !== null ? (int) $pProg['score'] : null,
                    'fragment_obtained' => $pProg['fragment_obtained'] ?? null,
                    'completed_at' => $pProg['completed_at'] ?? null,
                ]);
            }

            $totalPhases += $mTotalPhases;
            $completedPhases += $mCompPhases;

            $phaseCodes = array_map(
                static fn (array $ph): string => (string) ($ph['phase_code'] ?? ''),
                $missionPhases
            );
            $playable = $this->isModuleInstalled(
                is_string($m['game_module']) ? $m['game_module'] : null,
                $phaseCodes
            );

            $missionEntry = array_merge($m, [
                'id' => $mid,
                'map_x' => (float) $m['map_x'],
                'map_y' => (float) $m['map_y'],
                'is_final_stage' => (bool) $m['is_final_stage'],
                'is_repeatable' => (bool) $m['is_repeatable'],
                'state' => $state,
                'unlocked' => $unlocked,
                'naturally_unlocked' => $naturallyUnlocked,
                'manually_unlocked' => $manuallyUnlocked,
                'manual_unlock' => $manualUnlocksMap[$mid] ?? null,
                'has_requirements' => $reqs !== [],
                'playable' => $playable,
                'missing_requirements' => $missingReqs,
                'phases' => $enrichedPhases,
                'total_phases' => $mTotalPhases,
                'completed_phases' => $mCompPhases,
                'best_score' => $prog !== null && $prog['best_score'] !== null ? (int) $prog['best_score'] : null,
                'completed_at' => $prog['completed_at'] ?? null,
                'rewards' => $rewardsByMission[$mid] ?? [],
            ]);

            $missions[] = $missionEntry;
            $missionCoordById[$mid] = $missionEntry;
        }

        // Construir rutas dinámicas del mapa a partir de mission_requirements
        $edges = [];
        foreach ($requirementsByMission as $targetMid => $reqs) {
            if (!isset($missionCoordById[$targetMid])) {
                continue;
            }
            $to = $missionCoordById[$targetMid];
            foreach ($reqs as $req) {
                if ((string) $req['requirement_type'] !== 'mission_completed' || $req['required_mission_id'] === null) {
                    continue;
                }
                $fromMid = (int) $req['required_mission_id'];
                if (!isset($missionCoordById[$fromMid])) {
                    continue;
                }
                $from = $missionCoordById[$fromMid];
                $edges[] = [
                    'from_id' => $fromMid,
                    'to_id' => $targetMid,
                    'x1' => $from['map_x'],
                    'y1' => $from['map_y'],
                    'x2' => $to['map_x'],
                    'y2' => $to['map_y'],
                    'active' => $from['state'] === 'completed' || !empty($to['manually_unlocked']),
                    'completed' => $from['state'] === 'completed' && $to['state'] === 'completed',
                ];
            }
        }

        $totalMissions = count($missions);

        return [
            'world' => $world,
            'missions' => $missions,
            'edges' => $edges,
            'rewards' => array_map(static function (array $r): array {
                $r['obtained'] = $r['obtained_at'] !== null;
                return $r;
            }, $rewards),
            'stats' => [
                'total_missions' => $totalMissions,
                'completed_missions' => $completedWorldCount,
                'available_missions' => $availableMissions,
                'total_phases' => $totalPhases,
                'completed_phases' => $completedPhases,
                'rewards_earned' => $rewardsEarned,
                'rewards_total' => count($rewards),
                'progress_percent' => $totalMissions > 0
                    ? (int) round(($completedWorldCount / $totalMissions) * 100)
                    : 0,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMissionDetail(string $worldSlug, string $missionSlug, int $userId): ?array
    {
        $mapData = $this->getWorldMapData($worldSlug, $userId);
        if ($mapData === null) {
            return null;
        }

        $cleanMissionSlug = strtolower(trim($missionSlug));
        foreach ($mapData['missions'] as $mission) {
            if ((string) $mission['slug'] === $cleanMissionSlug) {
                return [
                    'world' => $mapData['world'],
                    'mission' => $mission,
                    'world_stats' => $mapData['stats'],
                ];
            }
        }

        return null;
    }

    /**
     * Resumen de progreso global para mostrar en /profile sin romper si la migración 004 aún no se ha aplicado.
     *
     * @return array<string, mixed>
     */
    public function getUserAdventureSummary(int $userId): array
    {
        try {
            $pdo = $this->database->getConnection();

            $totStmt = $pdo->query("SELECT COUNT(*) FROM missions WHERE status = 'published'");
            $totalMissions = $totStmt !== false ? (int) $totStmt->fetchColumn() : 0;

            $compStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM user_mission_progress ump
                 INNER JOIN missions m ON m.id = ump.mission_id
                 WHERE ump.user_id = :uid AND ump.status = 'completed' AND m.status = 'published'"
            );
            $compStmt->execute(['uid' => $userId]);
            $completedMissions = (int) $compStmt->fetchColumn();
            $compStmt->closeCursor();

            $fragStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM user_phase_progress
                 WHERE user_id = :uid AND status = 'completed' AND fragment_obtained IS NOT NULL"
            );
            $fragStmt->execute(['uid' => $userId]);
            $fragmentsCount = (int) $fragStmt->fetchColumn();
            $fragStmt->closeCursor();

            $rewStmt = $pdo->prepare(
                "SELECT gr.title, gr.reward_type, gr.icon_key, ur.obtained_at
                 FROM user_rewards ur
                 INNER JOIN game_rewards gr ON gr.id = ur.reward_id
                 WHERE ur.user_id = :uid
                 ORDER BY ur.obtained_at DESC
                 LIMIT 12"
            );
            $rewStmt->execute(['uid' => $userId]);
            $rewards = $rewStmt->fetchAll(PDO::FETCH_ASSOC);
            $rewStmt->closeCursor();

            return [
                'ready' => true,
                'total_missions' => $totalMissions,
                'completed_missions' => $completedMissions,
                'fragments_count' => $fragmentsCount,
                'rewards' => $rewards,
                'progress_percent' => $totalMissions > 0
                    ? (int) round(($completedMissions / $totalMissions) * 100)
                    : 0,
            ];
        } catch (PDOException) {
            return [
                'ready' => false,
                'total_missions' => 0,
                'completed_missions' => 0,
                'fragments_count' => 0,
                'rewards' => [],
                'progress_percent' => 0,
            ];
        }
    }
}
