<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;

/**
 * Servicio integral del «Taller de Ideas» (`/ideas` y `/merengue/suggestions`).
 *
 * Principios de seguridad y privacidad de menores:
 * - Catálogos cerrados (listas blancas) para categorías, lugares, sublugares, emociones, pistas y estados.
 * - Aislamiento estricto por jugador en `/ideas`: ningún usuario puede consultar ideas de otro.
 * - Respuesta unidireccional del administrador (sin hilos de chat ni subida de archivos).
 * - Cero PII en logs de auditoría y cero exposición de correos en la bandeja de sugerencias.
 * - Metadatos técnicos estrictamente minimizados (`device_class`, `display_mode`, `source_path`).
 */
final class SuggestionService
{
    public const MAX_QUICK_TAGS = 3;
    public const MAX_PROMPT_LENGTH = 300;
    public const MIN_PROMPT_WITH_TAGS = 5;
    public const MIN_PROMPT_WITHOUT_TAGS = 10;
    public const MAX_PUBLIC_REPLY_LENGTH = 280;
    public const MAX_INTERNAL_NOTE_LENGTH = 500;
    public const MAX_SOURCE_PATH_LENGTH = 120;

    /** @var array<string, array{code: string, icon: string, label: string, short_label: string, subtitle: string}> */
    private const CATEGORIES = [
        'new_idea' => [
            'code' => 'new_idea',
            'icon' => '✨',
            'label' => 'Una idea nueva',
            'short_label' => 'Idea nueva',
            'subtitle' => 'Un juego, un mundo, un avatar o algo divertido',
        ],
        'bug' => [
            'code' => 'bug',
            'icon' => '🛠️',
            'label' => 'Algo no funciona',
            'short_label' => 'Fallo',
            'subtitle' => 'Un fallo, algo atascado o que se ve raro',
        ],
        'improvement' => [
            'code' => 'improvement',
            'icon' => '🎨',
            'label' => 'Mejorar algo que existe',
            'short_label' => 'Mejora',
            'subtitle' => 'Hacerlo más divertido, bonito o fácil',
        ],
        'confusion' => [
            'code' => 'confusion',
            'icon' => '❓',
            'label' => 'Algo me lió o costó',
            'short_label' => 'Confusión',
            'subtitle' => 'No supe dónde pulsar o qué había que hacer',
        ],
        'praise' => [
            'code' => 'praise',
            'icon' => '❤️',
            'label' => '¡Algo me encantó!',
            'short_label' => 'Me encantó',
            'subtitle' => 'Dinos qué te gusta más para hacer más cosas así',
        ],
    ];

    /** @var array<string, array<string, array{code: string, icon: string, label: string, subtitle: string, urgent: bool}>> */
    private const FEELING_GROUPS = [
        'problem' => [
            'blocker' => [
                'code' => 'blocker',
                'icon' => '🛑',
                'label' => 'No pude seguir jugando',
                'subtitle' => 'Me bloqueó del todo',
                'urgent' => true,
            ],
            'annoying' => [
                'code' => 'annoying',
                'icon' => '😕',
                'label' => 'Me molestó un poco',
                'subtitle' => 'Pude seguir, pero costó',
                'urgent' => false,
            ],
            'minor' => [
                'code' => 'minor',
                'icon' => '🤔',
                'label' => 'Solo era un detallito',
                'subtitle' => 'Algo pequeño que noté',
                'urgent' => false,
            ],
        ],
        'positive' => [
            'super_excited' => [
                'code' => 'super_excited',
                'icon' => '🤩',
                'label' => '¡Sería súper épico!',
                'subtitle' => '¡Me haría muchísima ilusión!',
                'urgent' => false,
            ],
            'nice_to_have' => [
                'code' => 'nice_to_have',
                'icon' => '😊',
                'label' => 'Estaría muy guay',
                'subtitle' => 'Me gustaría verlo algún día',
                'urgent' => false,
            ],
            'small_tweak' => [
                'code' => 'small_tweak',
                'icon' => '💡',
                'label' => 'Es un pequeño retoque',
                'subtitle' => 'Una mejora rápida',
                'urgent' => false,
            ],
        ],
    ];

    /** @var array<string, array<string, string>> */
    private const QUICK_TAGS = [
        'new_idea' => [
            'more_levels' => 'Más niveles',
            'new_minigame' => 'Nuevo minijuego',
            'new_avatars' => 'Nuevos avatares',
            'more_rewards' => 'Más premios y sellos',
            'new_world' => 'Nuevo mundo',
            'sounds_music' => 'Sonidos o música',
            'play_with_friends' => 'Jugar con amigos',
        ],
        'bug' => [
            'not_loading' => 'No carga',
            'button_broken' => 'Un botón no funciona',
            'frozen' => 'Se quedó congelado',
            'points_missing' => 'No sumó mis puntos',
            'screen_cutoff' => 'Se ve cortado en pantalla',
            'weird_movement' => 'Se mueve raro',
        ],
        'improvement' => [
            'too_hard' => 'Muy difícil',
            'too_easy' => 'Muy fácil',
            'more_instructions' => 'Más instrucciones',
            'more_colors_art' => 'Más colores y dibujos',
            'faster' => 'Más rápido',
            'better_mobile' => 'Mejor en móvil/tablet',
        ],
        'confusion' => [
            'where_to_click' => 'No sabía dónde pulsar',
            'rules_unclear' => 'No entendí las reglas',
            'too_much_text' => 'Hay mucho texto',
            'mission_not_found' => 'No encontraba mi misión',
        ],
        'praise' => [
            'art_drawings' => 'Los dibujos',
            'the_minigame' => 'El minijuego',
            'the_rewards' => 'Los premios',
            'the_map' => 'El mapa',
            'the_avatars' => 'Los avatares',
        ],
    ];

    /**
     * @var array<string, array{
     *   primary_label: string,
     *   primary_placeholder: string,
     *   primary_starters: array<int, string>,
     *   secondary_label: string,
     *   secondary_placeholder: string,
     *   secondary_starters: array<int, string>
     * }>
     */
    private const PROMPTS = [
        'bug' => [
            'primary_label' => '¿Qué estabas haciendo?',
            'primary_placeholder' => 'Por ejemplo: Estaba jugando al pin-pon y al pulsar el botón...',
            'primary_starters' => ['Estaba jugando a...', 'Pulsé el botón de...', 'Al entrar en...'],
            'secondary_label' => '¿Qué pasó que no debería pasar?',
            'secondary_placeholder' => 'Por ejemplo: Se quedó parado y no podía mover la pala...',
            'secondary_starters' => ['Se quedó parado y...', 'No me dejó...', 'Desapareció...'],
        ],
        'new_idea' => [
            'primary_label' => '¿Cómo imaginas tu idea?',
            'primary_placeholder' => 'Por ejemplo: Me gustaría que hubiera un juego de buscar estrellas...',
            'primary_starters' => ['Me gustaría que hubiera...', 'Imaginad un juego donde...', 'Estaría genial poder...'],
            'secondary_label' => '¿Qué es lo más divertido de esta idea?',
            'secondary_placeholder' => 'Por ejemplo: Que podrías desbloquear un sello brillante...',
            'secondary_starters' => [],
        ],
        'improvement' => [
            'primary_label' => '¿Qué cambiarías para que sea mejor?',
            'primary_placeholder' => 'Por ejemplo: Haría más fácil esquivar a los peces en snorkel...',
            'primary_starters' => ['Cambiaría...', 'Haría más fácil...', 'Añadiría...'],
            'secondary_label' => '¿Cómo te gustaría que quedase?',
            'secondary_placeholder' => 'Por ejemplo: Con botones un poco más grandes o más tiempo...',
            'secondary_starters' => [],
        ],
        'confusion' => [
            'primary_label' => '¿Qué parte te costó entender?',
            'primary_placeholder' => 'Por ejemplo: No sabía cómo volver al mapa del hotel...',
            'primary_starters' => ['No sabía cómo...', 'Me lié cuando...'],
            'secondary_label' => '¿Qué pista te habría ayudado?',
            'secondary_placeholder' => 'Por ejemplo: Una flecha grande o un ejemplo rápido...',
            'secondary_starters' => [],
        ],
        'praise' => [
            'primary_label' => '¿Qué es lo que más te gustó?',
            'primary_placeholder' => 'Por ejemplo: Me encantó bucear y recoger tesoros en la laguna...',
            'primary_starters' => ['Me encantó cuando...', 'Lo mejor fue...'],
            'secondary_label' => '¿De qué te gustaría ver más?',
            'secondary_placeholder' => 'Por ejemplo: Más minijuegos en hoteles o más animales marinos...',
            'secondary_starters' => [],
        ],
    ];

    /**
     * @var array<string, array{
     *   code: string,
     *   icon: string,
     *   player_label: string,
     *   player_hint: string,
     *   admin_label: string,
     *   admin_badge: string,
     *   player_badge: string
     * }>
     */
    private const STATUSES = [
        'new' => [
            'code' => 'new',
            'icon' => '📮',
            'player_label' => 'Recibida',
            'player_hint' => 'Llegó al buzón del creador',
            'admin_label' => 'Sin leer',
            'admin_badge' => 'adm-badge-info',
            'player_badge' => 'smw-idea-status--new',
        ],
        'reviewing' => [
            'code' => 'reviewing',
            'icon' => '👀',
            'player_label' => 'Leída',
            'player_hint' => 'El creador la está leyendo',
            'admin_label' => 'Leída / En revisión',
            'admin_badge' => 'adm-badge-warning',
            'player_badge' => 'smw-idea-status--reviewing',
        ],
        'planned' => [
            'code' => 'planned',
            'icon' => '🛠️',
            'player_label' => '¡En marcha!',
            'player_hint' => '¡Nos gusta! Vamos a prepararla',
            'admin_label' => '¡En marcha!',
            'admin_badge' => 'adm-badge-gold',
            'player_badge' => 'smw-idea-status--planned',
        ],
        'done' => [
            'code' => 'done',
            'icon' => '🎉',
            'player_label' => '¡Hecha realidad!',
            'player_hint' => '¡Ya está en Super Marta World!',
            'admin_label' => '¡Hecha realidad!',
            'admin_badge' => 'adm-badge-success',
            'player_badge' => 'smw-idea-status--done',
        ],
        'archived' => [
            'code' => 'archived',
            'icon' => '💛',
            'player_label' => 'Guardada',
            'player_hint' => '¡Gracias! La guardamos en el cofre de ideas',
            'admin_label' => 'Archivada',
            'admin_badge' => 'adm-badge-neutral',
            'player_badge' => 'smw-idea-status--archived',
        ],
    ];

    /** @var array<int, array{id: string, label: string, text: string}> */
    private const REPLY_TEMPLATES = [
        [
            'id' => 'thanks_read',
            'label' => '💛 Gracias, la tendremos en cuenta',
            'text' => '¡Muchas gracias por tu idea! La hemos leído y la tendremos muy en cuenta para mejorar Super Marta World.',
        ],
        [
            'id' => 'fixing_bug',
            'label' => '🛠️ Estamos revisando el fallo',
            'text' => '¡Gracias por avisarnos! Ya estamos revisando este fallo para dejarlo solucionado.',
        ],
        [
            'id' => 'planned_soon',
            'label' => '✨ Apuntada para prepararla pronto',
            'text' => '¡Nos encanta tu idea! La hemos apuntado para prepararla pronto.',
        ],
        [
            'id' => 'done_live',
            'label' => '🎉 ¡Ya está lista para probar!',
            'text' => '¡Buenas noticias! Tu idea ya está lista en Super Marta World. ¡Entra a probarla!',
        ],
    ];

    /** @var array<string, array{code: string, icon: string, label: string}> */
    private const HARD_ROCK_SUB_AREAS = [
        'ping_pong' => ['code' => 'ping_pong', 'icon' => '🏓', 'label' => 'Ping-Pong'],
        'snorkel' => ['code' => 'snorkel', 'icon' => '🤿', 'label' => 'Snorkel'],
        'hotel_map' => ['code' => 'hotel_map', 'icon' => '🗺️', 'label' => 'Plano del hotel'],
        'whole_hotel' => ['code' => 'whole_hotel', 'icon' => '🏨', 'label' => 'Todo el hotel'],
    ];

    private const ALLOWED_DEVICE_CLASSES = ['mobile', 'tablet', 'desktop'];
    private const ALLOWED_DISPLAY_MODES = ['standalone', 'browser'];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $cachedAreas = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly WorldService $worldService,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    /**
     * @return array<string, array{code: string, icon: string, label: string, short_label: string, subtitle: string}>
     */
    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    /**
     * @return array<string, array{code: string, icon: string, label: string, subtitle: string, urgent: bool}>
     */
    public static function feelingsForCategory(string $category): array
    {
        $group = in_array($category, ['bug', 'confusion'], true) ? 'problem' : 'positive';
        return self::FEELING_GROUPS[$group];
    }

    /**
     * @return array<string, array<string, array{code: string, icon: string, label: string, subtitle: string, urgent: bool}>>
     */
    public static function feelingGroups(): array
    {
        return self::FEELING_GROUPS;
    }

    /**
     * @return array<string, array{code: string, icon: string, label: string, subtitle: string, urgent: bool}>
     */
    public static function allFeelings(): array
    {
        return array_merge(self::FEELING_GROUPS['problem'], self::FEELING_GROUPS['positive']);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function quickTagsByCategory(): array
    {
        return self::QUICK_TAGS;
    }

    /**
     * @return array<string, string>
     */
    public static function allQuickTagLabels(): array
    {
        $all = [];
        foreach (self::QUICK_TAGS as $tags) {
            foreach ($tags as $code => $label) {
                $all[$code] = $label;
            }
        }
        return $all;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function promptsByCategory(): array
    {
        return self::PROMPTS;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function statuses(): array
    {
        return self::STATUSES;
    }

    /**
     * @return array<int, array{id: string, label: string, text: string}>
     */
    public static function replyTemplates(): array
    {
        return self::REPLY_TEMPLATES;
    }

    /**
     * Sanitiza una ruta interna para usarla en `?from=...` (enlaces del menú/footer).
     */
    public static function sanitizeInternalFromPath(?string $rawUri): string
    {
        if (!is_string($rawUri) || trim($rawUri) === '') {
            return '';
        }

        $parsedPath = parse_url($rawUri, PHP_URL_PATH);
        if (!is_string($parsedPath) || $parsedPath === '') {
            return '';
        }

        $clean = str_replace(["\r", "\n", "\0", '\\'], '', trim($parsedPath));
        $clean = '/' . ltrim($clean, '/');
        if ($clean !== '/') {
            $clean = rtrim($clean, '/');
        }

        if (str_starts_with($clean, '//') || str_contains($clean, '..')) {
            return '';
        }

        if (preg_match('#^/[a-zA-Z0-9/_-]{0,119}$#', $clean) !== 1) {
            return '';
        }

        // Nunca propagar rutas administrativas, APIs ni el propio /ideas
        if (
            $clean === '/ideas'
            || str_starts_with($clean, '/ideas/')
            || $clean === '/merengue'
            || str_starts_with($clean, '/merengue/')
            || str_starts_with($clean, '/api/')
            || str_starts_with($clean, '/games/sandbox/')
        ) {
            return '';
        }

        $allowedExact = ['/', '/worlds', '/profile', '/profile/edit', '/profile/password', '/friends', '/invitations', '/blocks', '/notifications'];
        $allowedPrefixes = ['/worlds/', '/players/'];

        if (in_array($clean, $allowedExact, true)) {
            return mb_substr($clean, 0, self::MAX_SOURCE_PATH_LENGTH, 'UTF-8');
        }

        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($clean, $prefix)) {
                return mb_substr($clean, 0, self::MAX_SOURCE_PATH_LENGTH, 'UTF-8');
            }
        }

        return '';
    }

    /**
     * Construye el catálogo cerrado de lugares del Paso 2 combinando mundos/misiones
     * activos en BD (`WorldService` / MySQL) con las secciones fijas de la plataforma.
     *
     * @return array<string, array{
     *   code: string,
     *   icon: string,
     *   label: string,
     *   subtitle: string,
     *   sub_areas: array<string, array{code: string, icon: string, label: string}>
     * }>
     */
    public function getAreas(?int $userId = null): array
    {
        if ($this->cachedAreas !== null) {
            return $this->cachedAreas;
        }

        $areas = [
            'world_tenerife' => [
                'code' => 'world_tenerife',
                'icon' => '🗺️',
                'label' => 'Mapa de Tenerife',
                'subtitle' => 'La isla, sus rutas y misiones',
                'sub_areas' => [],
            ],
            'mission_hard_rock' => [
                'code' => 'mission_hard_rock',
                'icon' => '🏨',
                'label' => 'Hotel Hard Rock',
                'subtitle' => 'Plano del hotel, Ping-Pong y Snorkel',
                'sub_areas' => self::HARD_ROCK_SUB_AREAS,
            ],
        ];

        // Descubrimiento dinámico de mundos activos y misiones jugables publicadas en BD
        try {
            $pdo = $this->database->getConnection();

            if ($userId !== null && $userId > 0) {
                $activeWorlds = $this->worldService->listActiveWorlds($userId);
            } else {
                $wStmt = $pdo->query(
                    "SELECT id, slug, name, subtitle FROM worlds WHERE status = 'active' ORDER BY display_order ASC, id ASC"
                );
                $activeWorlds = $wStmt !== false ? $wStmt->fetchAll(PDO::FETCH_ASSOC) : [];
            }

            foreach ($activeWorlds as $world) {
                $slug = strtolower(trim((string) ($world['slug'] ?? '')));
                if ($slug === '' || preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
                    continue;
                }
                if ($slug === 'tenerife') {
                    continue;
                }
                $code = 'world_' . str_replace('-', '_', $slug);
                if (strlen($code) <= 64 && !isset($areas[$code])) {
                    $areas[$code] = [
                        'code' => $code,
                        'icon' => '🗺️',
                        'label' => 'Mapa de ' . (string) ($world['name'] ?? $slug),
                        'subtitle' => (string) ($world['subtitle'] ?: 'Explorar este mundo y sus misiones'),
                        'sub_areas' => [],
                    ];
                }
            }

            $mStmt = $pdo->query(
                "SELECT id, slug, name, icon_key, game_module, short_description
                 FROM missions
                 WHERE status = 'published' AND game_module IS NOT NULL AND game_module <> ''
                 ORDER BY display_order ASC, id ASC"
            );
            $playableMissions = $mStmt !== false ? $mStmt->fetchAll(PDO::FETCH_ASSOC) : [];

            foreach ($playableMissions as $mission) {
                $mSlug = strtolower(trim((string) ($mission['slug'] ?? '')));
                if ($mSlug === '' || preg_match('/^[a-z0-9-]+$/', $mSlug) !== 1) {
                    continue;
                }
                if ($mSlug === 'tenerife-hard-rock-adeje' || $mSlug === 'hard-rock-adeje') {
                    continue;
                }

                $areaCode = 'mission_' . str_replace('-', '_', $mSlug);
                if (strlen($areaCode) > 64 || isset($areas[$areaCode])) {
                    continue;
                }

                $icon = match ((string) ($mission['icon_key'] ?? '')) {
                    'plane' => '✈️',
                    'hotel' => '🏨',
                    'wave' => '🌊',
                    'parasail' => '🪂',
                    'dolphin' => '🐬',
                    'forest' => '🌲',
                    default => '🎮',
                };

                $subAreas = [];
                $phStmt = $pdo->prepare(
                    "SELECT phase_code, name FROM mission_phases WHERE mission_id = :mid AND status = 'active' ORDER BY display_order ASC, id ASC"
                );
                $phStmt->execute(['mid' => (int) $mission['id']]);
                $phases = $phStmt->fetchAll(PDO::FETCH_ASSOC);
                $phStmt->closeCursor();

                if (count($phases) >= 2) {
                    foreach ($phases as $ph) {
                        $pCode = str_replace('-', '_', strtolower(trim((string) ($ph['phase_code'] ?? ''))));
                        if ($pCode !== '' && preg_match('/^[a-z0-9_]+$/', $pCode) === 1 && strlen($pCode) <= 64) {
                            $subAreas[$pCode] = [
                                'code' => $pCode,
                                'icon' => '⭐',
                                'label' => (string) ($ph['name'] ?? $pCode),
                            ];
                        }
                    }
                }

                $areas[$areaCode] = [
                    'code' => $areaCode,
                    'icon' => $icon,
                    'label' => (string) ($mission['name'] ?? $mSlug),
                    'subtitle' => mb_substr((string) ($mission['short_description'] ?? 'Minijuego de esta misión'), 0, 72, 'UTF-8'),
                    'sub_areas' => $subAreas,
                ];
            }
        } catch (PDOException) {
            // Si las tablas de mundos aún no existen, mantener el catálogo base sin romper.
        }

        $fixedAreas = [
            'profile_avatars' => [
                'code' => 'profile_avatars',
                'icon' => '👤',
                'label' => 'Mi perfil y avatares',
                'subtitle' => 'Tu ficha, avatares y colección de sellos',
                'sub_areas' => [],
            ],
            'friends_invitations' => [
                'code' => 'friends_invitations',
                'icon' => '🤝',
                'label' => 'Amigos e invitaciones',
                'subtitle' => 'Lista de amigos, códigos e invitaciones QR',
                'sub_areas' => [],
            ],
            'navigation_pwa' => [
                'code' => 'navigation_pwa',
                'icon' => '🔔',
                'label' => 'Avisos y menú / App móvil',
                'subtitle' => 'Menú, notificaciones o pantalla completa',
                'sub_areas' => [],
            ],
            'new_world_or_game' => [
                'code' => 'new_world_or_game',
                'icon' => '🌍',
                'label' => '¡Un mundo o juego nuevo!',
                'subtitle' => 'Proponer una aventura o minijuego nuevo',
                'sub_areas' => [],
            ],
            'general' => [
                'code' => 'general',
                'icon' => '⭐',
                'label' => 'En general / Toda la web',
                'subtitle' => 'Sobre todo Super Marta World',
                'sub_areas' => [],
            ],
        ];

        $this->cachedAreas = array_merge($areas, $fixedAreas);
        return $this->cachedAreas;
    }

    /**
     * Resuelve `?from=...` en ruta interna validada + preselección sugerida de lugar.
     *
     * @return array{source_path: ?string, area_code: ?string, sub_area_code: ?string, hint: ?string}
     */
    public function resolveSourceContext(?string $rawFrom, ?int $userId = null): array
    {
        $sourcePath = self::sanitizeInternalFromPath($rawFrom);
        if ($sourcePath === '') {
            return [
                'source_path' => null,
                'area_code' => null,
                'sub_area_code' => null,
                'hint' => null,
            ];
        }

        $areas = $this->getAreas($userId);
        $lower = strtolower($sourcePath);
        $areaCode = null;
        $subAreaCode = null;

        if (str_contains($lower, 'hard-rock')) {
            $areaCode = 'mission_hard_rock';
            if (is_string($rawFrom)) {
                $rawLower = strtolower($rawFrom);
                if (str_contains($rawLower, 'ping-pong') || str_contains($rawLower, 'ping_pong')) {
                    $subAreaCode = 'ping_pong';
                } elseif (str_contains($rawLower, 'snorkel')) {
                    $subAreaCode = 'snorkel';
                }
            }
        } elseif (preg_match('#^/worlds/[a-z0-9-]+/missions/([a-z0-9-]+)#', $lower, $m) === 1) {
            $candidate = 'mission_' . str_replace('-', '_', $m[1]);
            if (isset($areas[$candidate])) {
                $areaCode = $candidate;
            } elseif (str_starts_with($lower, '/worlds/tenerife')) {
                $areaCode = 'world_tenerife';
            }
        } elseif (str_starts_with($lower, '/worlds/tenerife') || $lower === '/worlds') {
            $areaCode = 'world_tenerife';
        } elseif (preg_match('#^/worlds/([a-z0-9-]+)#', $lower, $wm) === 1) {
            $candidateWorld = 'world_' . str_replace('-', '_', $wm[1]);
            $areaCode = isset($areas[$candidateWorld]) ? $candidateWorld : 'world_tenerife';
        } elseif (str_starts_with($lower, '/profile') || str_starts_with($lower, '/players/')) {
            $areaCode = 'profile_avatars';
        } elseif (str_starts_with($lower, '/friends') || str_starts_with($lower, '/invitations') || str_starts_with($lower, '/blocks')) {
            $areaCode = 'friends_invitations';
        } elseif (str_starts_with($lower, '/notifications')) {
            $areaCode = 'navigation_pwa';
        } elseif ($lower === '/') {
            $areaCode = 'general';
        }

        $hint = null;
        if ($areaCode !== null && isset($areas[$areaCode])) {
            $label = (string) $areas[$areaCode]['label'];
            $hint = match ($areaCode) {
                'mission_hard_rock' => 'Veo que vienes del Hotel Hard Rock, ¿tu idea es sobre ese lugar?',
                'world_tenerife' => 'Veo que vienes del Mapa de Tenerife, ¿tu idea es sobre ese lugar?',
                'profile_avatars' => 'Veo que vienes de tu perfil, ¿tu idea es sobre «Mi perfil y avatares»?',
                'friends_invitations' => 'Veo que vienes de Amigos o Invitaciones, ¿tu idea es sobre esa sección?',
                'navigation_pwa' => 'Veo que vienes de Avisos, ¿tu idea es sobre esa sección?',
                default => "Veo que vienes de «{$label}», ¿tu idea es sobre ese lugar?",
            };
        }

        return [
            'source_path' => $sourcePath,
            'area_code' => $areaCode,
            'sub_area_code' => $subAreaCode,
            'hint' => $hint,
        ];
    }

    /**
     * Genera la configuración JSON segura para hidratar `smw-suggestions.js` sin scripts inline.
     *
     * @return array<string, mixed>
     */
    public function buildWizardClientConfig(string $nickname, ?int $userId = null): array
    {
        return [
            'nickname' => $nickname,
            'max_quick_tags' => self::MAX_QUICK_TAGS,
            'max_prompt_length' => self::MAX_PROMPT_LENGTH,
            'min_prompt_with_tags' => self::MIN_PROMPT_WITH_TAGS,
            'min_prompt_without_tags' => self::MIN_PROMPT_WITHOUT_TAGS,
            'categories' => self::CATEGORIES,
            'areas' => $this->getAreas($userId),
            'feeling_groups' => self::FEELING_GROUPS,
            'quick_tags' => self::QUICK_TAGS,
            'prompts' => self::PROMPTS,
        ];
    }

    /**
     * Valida y crea una nueva sugerencia para el jugador autenticado.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, id?: int, errors?: array<int, string>, error_step?: int, sanitized?: array<string, mixed>}
     */
    public function createSuggestion(int $userId, array $input, string $ip): array
    {
        $areas = $this->getAreas($userId);

        $category = trim((string) ($input['category'] ?? ''));
        $areaCode = trim((string) ($input['area_code'] ?? ''));
        $subAreaCode = trim((string) ($input['sub_area_code'] ?? ''));
        $feelingCode = trim((string) ($input['feeling_code'] ?? ''));
        $rawTags = is_array($input['quick_tags'] ?? null) ? $input['quick_tags'] : [];

        $promptPrimary = $this->sanitizeMultilineText((string) ($input['prompt_primary'] ?? ''));
        $promptSecondary = $this->sanitizeMultilineText((string) ($input['prompt_secondary'] ?? ''));

        $deviceClass = trim(strtolower((string) ($input['device_class'] ?? '')));
        $displayMode = trim(strtolower((string) ($input['display_mode'] ?? '')));
        $sourcePath = self::sanitizeInternalFromPath(isset($input['source_path']) ? (string) $input['source_path'] : null);

        $errors = [];
        $errorStep = null;

        // 1. Validar categoría
        if (!array_key_exists($category, self::CATEGORIES)) {
            $errors[] = 'Elige primero qué tipo de idea o aviso quieres contarnos (Paso 1).';
            $errorStep ??= 1;
        }

        // 2. Validar lugar y sublugar
        if (!array_key_exists($areaCode, $areas)) {
            $errors[] = 'Elige en qué lugar de Super Marta World ocurre tu idea (Paso 2).';
            $errorStep ??= 2;
            $subAreaCode = '';
        } else {
            $allowedSubs = is_array($areas[$areaCode]['sub_areas'] ?? null) ? $areas[$areaCode]['sub_areas'] : [];
            if ($subAreaCode !== '') {
                if (!array_key_exists($subAreaCode, $allowedSubs)) {
                    $errors[] = 'La zona seleccionada dentro del lugar no es válida.';
                    $errorStep ??= 2;
                    $subAreaCode = '';
                }
            }
        }

        // 3. Validar emoción/importancia acorde a la categoría
        $allowedFeelings = array_key_exists($category, self::CATEGORIES)
            ? self::feelingsForCategory($category)
            : self::allFeelings();

        if (!array_key_exists($feelingCode, $allowedFeelings)) {
            $errors[] = 'Cuéntanos cómo te sentiste o cuánta ilusión te hace (Paso 3).';
            $errorStep ??= 3;
        }

        // 4. Validar pistas rápidas (lista blanca por categoría, máx. 3)
        $allowedTagsForCat = array_key_exists($category, self::QUICK_TAGS) ? self::QUICK_TAGS[$category] : [];
        $cleanTags = [];
        foreach ($rawTags as $tagItem) {
            if (!is_scalar($tagItem)) {
                continue;
            }
            $tagCode = trim((string) $tagItem);
            if ($tagCode === '') {
                continue;
            }
            if (!array_key_exists($tagCode, $allowedTagsForCat)) {
                $errors[] = 'Alguna de las pistas rápidas elegidas no es válida. Selecciona solo las opciones disponibles.';
                $errorStep ??= 4;
                break;
            }
            if (!in_array($tagCode, $cleanTags, true)) {
                $cleanTags[] = $tagCode;
            }
        }
        if (count($cleanTags) > self::MAX_QUICK_TAGS) {
            $cleanTags = array_slice($cleanTags, 0, self::MAX_QUICK_TAGS);
        }

        // 5. Validar textos guiados (amigable para niños)
        $minPrimaryLen = count($cleanTags) > 0 ? self::MIN_PROMPT_WITH_TAGS : self::MIN_PROMPT_WITHOUT_TAGS;
        $primaryLen = mb_strlen($promptPrimary, 'UTF-8');
        if ($primaryLen < $minPrimaryLen) {
            $errors[] = "Cuéntanos un poquito más para que podamos entender bien tu idea (escribe al menos {$minPrimaryLen} letras).";
            $errorStep ??= 4;
        } elseif ($primaryLen > self::MAX_PROMPT_LENGTH) {
            $errors[] = 'Tu mensaje principal es un poquito largo: intenta resumirlo en máximo ' . self::MAX_PROMPT_LENGTH . ' caracteres.';
            $errorStep ??= 4;
        }

        $secondaryLen = mb_strlen($promptSecondary, 'UTF-8');
        if ($secondaryLen > self::MAX_PROMPT_LENGTH) {
            $errors[] = 'Tu respuesta adicional supera el máximo de ' . self::MAX_PROMPT_LENGTH . ' caracteres.';
            $errorStep ??= 4;
        }

        // 6. Construir contexto técnico no personal (estrictamente validado)
        $context = [
            'device_class' => in_array($deviceClass, self::ALLOWED_DEVICE_CLASSES, true) ? $deviceClass : 'desktop',
            'display_mode' => in_array($displayMode, self::ALLOWED_DISPLAY_MODES, true) ? $displayMode : 'browser',
            'source_path' => $sourcePath !== '' ? $sourcePath : null,
        ];

        $sanitized = [
            'category' => array_key_exists($category, self::CATEGORIES) ? $category : '',
            'area_code' => array_key_exists($areaCode, $areas) ? $areaCode : '',
            'sub_area_code' => $subAreaCode !== '' ? $subAreaCode : null,
            'feeling_code' => array_key_exists($feelingCode, $allowedFeelings) ? $feelingCode : '',
            'quick_tags' => $cleanTags,
            'prompt_primary' => mb_substr($promptPrimary, 0, self::MAX_PROMPT_LENGTH, 'UTF-8'),
            'prompt_secondary' => $promptSecondary !== '' ? mb_substr($promptSecondary, 0, self::MAX_PROMPT_LENGTH, 'UTF-8') : '',
            'source_path' => $context['source_path'] ?? '',
        ];

        if ($errors !== []) {
            return [
                'ok' => false,
                'errors' => $errors,
                'error_step' => $errorStep ?? 1,
                'sanitized' => $sanitized,
            ];
        }

        try {
            $tagsJson = $cleanTags !== []
                ? json_encode($cleanTags, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : null;
            $contextJson = json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            $tagsJson = null;
            $contextJson = '{"device_class":"desktop","display_mode":"browser","source_path":null}';
        }

        $pdo = $this->database->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO user_suggestions (
                user_id, category, area_code, sub_area_code, feeling_code,
                quick_tags_json, prompt_primary, prompt_secondary, context_json,
                status, created_at, updated_at
             ) VALUES (
                :uid, :cat, :area, :sub_area, :feeling,
                :tags, :p1, :p2, :ctx,
                \'new\', UTC_TIMESTAMP(), UTC_TIMESTAMP()
             )'
        );
        $stmt->execute([
            'uid' => $userId,
            'cat' => $category,
            'area' => $areaCode,
            'sub_area' => $subAreaCode !== '' ? $subAreaCode : null,
            'feeling' => $feelingCode,
            'tags' => $tagsJson,
            'p1' => $promptPrimary,
            'p2' => $promptSecondary !== '' ? $promptSecondary : null,
            'ctx' => $contextJson,
        ]);

        $newId = (int) $pdo->lastInsertId();

        // Auditoría estrictamente sin texto libre ni PII
        $this->audit->log(
            $userId,
            'suggestion_created',
            'suggestion',
            (string) $newId,
            [
                'category' => $category,
                'area_code' => $areaCode,
                'feeling_code' => $feelingCode,
            ],
            $ip
        );

        // Notificación al super-admin (/merengue) — EXCLUSIVAMENTE metadatos estructurados, jamás texto libre
        if ($this->adminNotifications !== null) {
            try {
                $userStmt = $pdo->prepare('SELECT nickname, player_id FROM users WHERE id = :uid LIMIT 1');
                $userStmt->execute(['uid' => $userId]);
                $author = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $userStmt->closeCursor();

                $catMeta = self::CATEGORIES[$category] ?? ['short_label' => $category];
                $areaMeta = $areas[$areaCode] ?? ['label' => $areaCode, 'sub_areas' => []];
                $subAreaLabel = null;
                if ($subAreaCode !== '' && is_array($areaMeta['sub_areas'] ?? null) && isset($areaMeta['sub_areas'][$subAreaCode])) {
                    $subAreaLabel = (string) ($areaMeta['sub_areas'][$subAreaCode]['label'] ?? $subAreaCode);
                }
                $allFeelings = self::allFeelings();
                $feelingLabel = (string) ($allFeelings[$feelingCode]['label'] ?? $feelingCode);

                $this->adminNotifications->notifySuggestionCreated([
                    'suggestion_id' => $newId,
                    'category' => $category,
                    'category_label' => (string) ($catMeta['short_label'] ?? $catMeta['label'] ?? $category),
                    'area_code' => $areaCode,
                    'area_label' => (string) ($areaMeta['label'] ?? $areaCode),
                    'sub_area_code' => $subAreaCode !== '' ? $subAreaCode : null,
                    'sub_area_label' => $subAreaLabel,
                    'feeling_code' => $feelingCode,
                    'feeling_label' => $feelingLabel,
                    'nickname' => (string) ($author['nickname'] ?? 'Jugador'),
                    'player_id' => (string) ($author['player_id'] ?? ''),
                ]);
            } catch (\Throwable) {
                // Tolerancia absoluta a fallos: nunca interrumpir la creación de la idea del jugador.
            }
        }

        return [
            'ok' => true,
            'id' => $newId,
        ];
    }

    /**
     * Lista exclusivamente las ideas del jugador autenticado (máx. 30 más recientes).
     * Nunca devuelve `admin_internal_note` ni datos de otros usuarios.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForPlayer(int $userId, int $limit = 30): array
    {
        if ($userId <= 0) {
            return [];
        }

        $safeLimit = max(1, min(30, $limit));
        $areas = $this->getAreas($userId);

        $stmt = $this->database->getConnection()->prepare(
            'SELECT id, category, area_code, sub_area_code, feeling_code,
                    quick_tags_json, prompt_primary, prompt_secondary,
                    status, admin_public_reply, reviewed_at, created_at
             FROM user_suggestions
             WHERE user_id = :uid
             ORDER BY created_at DESC, id DESC
             LIMIT :lim'
        );
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('lim', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        $result = [];
        foreach ($rows as $row) {
            $result[] = $this->hydrateSuggestionRow($row, $areas, false);
        }

        return $result;
    }

    /**
     * Contador seguro de ideas sin leer para mostrar badge en `/merengue`.
     */
    public function countNewSuggestions(): int
    {
        try {
            $stmt = $this->database->getConnection()->query(
                "SELECT COUNT(*) FROM user_suggestions WHERE status = 'new'"
            );
            return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
        } catch (PDOException) {
            return 0;
        }
    }

    /**
     * Contador seguro de ideas enviadas por un jugador concreto (para `/merengue/users/{id}`).
     */
    public function countForUser(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT COUNT(*) FROM user_suggestions WHERE user_id = :uid'
            );
            $stmt->execute(['uid' => $userId]);
            $count = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return $count;
        } catch (PDOException) {
            return 0;
        }
    }

    /**
     * KPIs superiores de la bandeja `/merengue/suggestions`.
     *
     * @return array{total: int, new_count: int, urgent_bugs: int, planned_count: int, done_count: int, reviewing_count: int}
     */
    public function getAdminKpis(): array
    {
        $stmt = $this->database->getConnection()->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) AS new_count,
                SUM(CASE WHEN category = 'bug' AND feeling_code = 'blocker' AND status NOT IN ('done', 'archived') THEN 1 ELSE 0 END) AS urgent_bugs,
                SUM(CASE WHEN status = 'reviewing' THEN 1 ELSE 0 END) AS reviewing_count,
                SUM(CASE WHEN status = 'planned' THEN 1 ELSE 0 END) AS planned_count,
                SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done_count
             FROM user_suggestions"
        );
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

        if (!is_array($row)) {
            return [
                'total' => 0,
                'new_count' => 0,
                'urgent_bugs' => 0,
                'reviewing_count' => 0,
                'planned_count' => 0,
                'done_count' => 0,
            ];
        }

        return [
            'total' => (int) ($row['total'] ?? 0),
            'new_count' => (int) ($row['new_count'] ?? 0),
            'urgent_bugs' => (int) ($row['urgent_bugs'] ?? 0),
            'reviewing_count' => (int) ($row['reviewing_count'] ?? 0),
            'planned_count' => (int) ($row['planned_count'] ?? 0),
            'done_count' => (int) ($row['done_count'] ?? 0),
        ];
    }

    /**
     * Listado maestro filtrable y paginado para `/merengue/suggestions`.
     * No selecciona ni expone el correo electrónico del jugador.
     *
     * @param array<string, mixed> $rawFilters
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   filters: array<string, string>,
     *   pagination: array{page: int, per_page: int, total_items: int, total_pages: int}
     * }
     */
    public function listForAdmin(array $rawFilters): array
    {
        $areas = $this->getAreas(null);
        $allFeelings = self::allFeelings();

        $status = trim((string) ($rawFilters['status'] ?? 'all'));
        if ($status !== 'all' && !array_key_exists($status, self::STATUSES)) {
            $status = 'all';
        }

        $category = trim((string) ($rawFilters['category'] ?? 'all'));
        if ($category !== 'all' && !array_key_exists($category, self::CATEGORIES)) {
            $category = 'all';
        }

        $areaCode = trim((string) ($rawFilters['area_code'] ?? 'all'));
        if ($areaCode !== 'all' && !array_key_exists($areaCode, $areas)) {
            $areaCode = 'all';
        }

        $feelingCode = trim((string) ($rawFilters['feeling_code'] ?? 'all'));
        if ($feelingCode !== 'all' && !array_key_exists($feelingCode, $allFeelings)) {
            $feelingCode = 'all';
        }

        $q = trim((string) ($rawFilters['q'] ?? ''));
        $q = mb_substr($q, 0, 80, 'UTF-8');

        $perPageRaw = (int) ($rawFilters['per_page'] ?? 25);
        $perPage = in_array($perPageRaw, [20, 25, 50, 100], true) ? $perPageRaw : 25;
        $page = max(1, (int) ($rawFilters['page'] ?? 1));

        $where = [];
        $params = [];

        if ($status !== 'all') {
            $where[] = 's.status = :status';
            $params['status'] = $status;
        }
        if ($category !== 'all') {
            $where[] = 's.category = :category';
            $params['category'] = $category;
        }
        if ($areaCode !== 'all') {
            $where[] = 's.area_code = :area_code';
            $params['area_code'] = $areaCode;
        }
        if ($feelingCode !== 'all') {
            $where[] = 's.feeling_code = :feeling_code';
            $params['feeling_code'] = $feelingCode;
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(u.nickname LIKE :q1 OR u.player_id LIKE :q2 OR s.prompt_primary LIKE :q3 OR s.prompt_secondary LIKE :q4)';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $pdo = $this->database->getConnection();
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM user_suggestions s
             INNER JOIN users u ON u.id = s.user_id
             {$whereSql}"
        );
        $countStmt->execute($params);
        $totalItems = (int) $countStmt->fetchColumn();
        $countStmt->closeCursor();

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    s.id, s.user_id, s.category, s.area_code, s.sub_area_code, s.feeling_code,
                    s.quick_tags_json, s.prompt_primary, s.prompt_secondary, s.context_json,
                    s.status, s.admin_public_reply, s.admin_internal_note,
                    s.reviewed_by_admin_id, s.reviewed_at, s.created_at, s.updated_at,
                    u.nickname AS user_nickname, u.player_id AS user_player_id,
                    a.display_name AS reviewer_name
                FROM user_suggestions s
                INNER JOIN users u ON u.id = s.user_id
                LEFT JOIN admins a ON a.id = s.reviewed_by_admin_id
                {$whereSql}
                ORDER BY
                    CASE WHEN s.status = 'new' AND s.category = 'bug' AND s.feeling_code = 'blocker' THEN 0
                         WHEN s.status = 'new' THEN 1
                         ELSE 2 END ASC,
                    s.created_at DESC,
                    s.id DESC
                LIMIT :lim OFFSET :off";

        $listStmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $listStmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $listStmt->bindValue('lim', $perPage, PDO::PARAM_INT);
        $listStmt->bindValue('off', $offset, PDO::PARAM_INT);
        $listStmt->execute();
        $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
        $listStmt->closeCursor();

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateSuggestionRow($row, $areas, true);
        }

        return [
            'items' => $items,
            'filters' => [
                'status' => $status,
                'category' => $category,
                'area_code' => $areaCode,
                'feeling_code' => $feelingCode,
                'q' => $q,
                'per_page' => (string) $perPage,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Ficha detallada de una sugerencia para `/merengue/suggestions/{id}`.
     * No incluye correo electrónico del jugador.
     *
     * @return array<string, mixed>|null
     */
    public function getDetailForAdmin(int $suggestionId): ?array
    {
        if ($suggestionId <= 0) {
            return null;
        }

        $stmt = $this->database->getConnection()->prepare(
            'SELECT
                s.id, s.user_id, s.category, s.area_code, s.sub_area_code, s.feeling_code,
                s.quick_tags_json, s.prompt_primary, s.prompt_secondary, s.context_json,
                s.status, s.admin_public_reply, s.admin_internal_note,
                s.reviewed_by_admin_id, s.reviewed_at, s.created_at, s.updated_at,
                u.nickname AS user_nickname, u.player_id AS user_player_id,
                u.account_status AS user_account_status,
                a.display_name AS reviewer_name
             FROM user_suggestions s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN admins a ON a.id = s.reviewed_by_admin_id
             WHERE s.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $suggestionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!is_array($row)) {
            return null;
        }

        return $this->hydrateSuggestionRow($row, $this->getAreas(null), true);
    }

    /**
     * Actualiza estado, respuesta pública opcional y nota interna desde `/merengue/suggestions/{id}/update`.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function updateByAdmin(int $suggestionId, int $adminId, array $input, string $ip): array
    {
        if ($suggestionId <= 0) {
            return ['ok' => false, 'error_code' => 'NOT_FOUND', 'error' => 'Sugerencia no encontrada.'];
        }

        $newStatus = trim((string) ($input['status'] ?? ''));
        if (!array_key_exists($newStatus, self::STATUSES)) {
            return ['ok' => false, 'error_code' => 'INVALID_STATUS', 'error' => 'El estado seleccionado no es válido.'];
        }

        $publicReply = $this->sanitizeSingleLineOrShortText((string) ($input['admin_public_reply'] ?? ''), self::MAX_PUBLIC_REPLY_LENGTH);
        $internalNote = $this->sanitizeSingleLineOrShortText((string) ($input['admin_internal_note'] ?? ''), self::MAX_INTERNAL_NOTE_LENGTH);
        $notifyUser = !empty($input['notify_user']);

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $selStmt = $pdo->prepare(
                'SELECT id, user_id, category, status, admin_public_reply
                 FROM user_suggestions
                 WHERE id = :id
                 FOR UPDATE'
            );
            $selStmt->execute(['id' => $suggestionId]);
            $current = $selStmt->fetch(PDO::FETCH_ASSOC);
            $selStmt->closeCursor();

            if (!is_array($current)) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'NOT_FOUND', 'error' => 'La sugerencia ya no existe en la base de datos.'];
            }

            $previousStatus = (string) $current['status'];
            $targetUserId = (int) $current['user_id'];
            $category = (string) $current['category'];
            $hasPublicReply = $publicReply !== '';

            $updStmt = $pdo->prepare(
                'UPDATE user_suggestions
                 SET status = :status,
                     admin_public_reply = :reply,
                     admin_internal_note = :note,
                     reviewed_by_admin_id = :admin_id,
                     reviewed_at = UTC_TIMESTAMP(),
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            );
            $updStmt->execute([
                'status' => $newStatus,
                'reply' => $hasPublicReply ? $publicReply : null,
                'note' => $internalNote !== '' ? $internalNote : null,
                'admin_id' => $adminId,
                'id' => $suggestionId,
            ]);

            $notified = false;
            if ($notifyUser && $targetUserId > 0) {
                // Payload estrictamente libre de texto libre o datos personales
                $this->notifications->notify($pdo, $targetUserId, 'suggestion_status_updated', [
                    'suggestion_id' => $suggestionId,
                    'status' => $newStatus,
                    'category' => $category,
                    'has_reply' => $hasPublicReply,
                ]);
                $notified = true;
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error_code' => 'DB_ERROR', 'error' => 'No se pudieron guardar los cambios en la base de datos.'];
        }

        // Auditoría administrativa sin texto libre ni PII
        $this->audit->logAdmin(
            $adminId,
            'admin_suggestion_updated',
            'suggestion',
            (string) $suggestionId,
            [
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'notified_user' => $notified,
                'has_public_reply' => $hasPublicReply,
            ],
            $ip
        );

        return [
            'ok' => true,
            'result' => [
                'id' => $suggestionId,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'notified_user' => $notified,
                'has_public_reply' => $hasPublicReply,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $areas
     * @return array<string, mixed>
     */
    private function hydrateSuggestionRow(array $row, array $areas, bool $includeAdminFields): array
    {
        $catCode = (string) ($row['category'] ?? 'new_idea');
        $catMeta = self::CATEGORIES[$catCode] ?? self::CATEGORIES['new_idea'];

        $areaCode = (string) ($row['area_code'] ?? 'general');
        $areaMeta = $areas[$areaCode] ?? [
            'code' => $areaCode,
            'icon' => '📍',
            'label' => $areaCode,
            'subtitle' => '',
            'sub_areas' => [],
        ];

        $subAreaCode = isset($row['sub_area_code']) && is_string($row['sub_area_code']) && $row['sub_area_code'] !== ''
            ? $row['sub_area_code']
            : null;
        $subAreaMeta = null;
        if ($subAreaCode !== null) {
            $subMap = is_array($areaMeta['sub_areas'] ?? null) ? $areaMeta['sub_areas'] : [];
            $subAreaMeta = $subMap[$subAreaCode] ?? [
                'code' => $subAreaCode,
                'icon' => '📍',
                'label' => $subAreaCode,
            ];
        }

        $feelingCode = (string) ($row['feeling_code'] ?? '');
        $allFeelings = self::allFeelings();
        $feelingMeta = $allFeelings[$feelingCode] ?? [
            'code' => $feelingCode,
            'icon' => '💭',
            'label' => $feelingCode,
            'subtitle' => '',
            'urgent' => false,
        ];

        $statusCode = (string) ($row['status'] ?? 'new');
        $statusMeta = self::STATUSES[$statusCode] ?? self::STATUSES['new'];

        $rawTags = [];
        if (isset($row['quick_tags_json']) && is_string($row['quick_tags_json']) && $row['quick_tags_json'] !== '') {
            $decodedTags = json_decode($row['quick_tags_json'], true);
            if (is_array($decodedTags)) {
                $rawTags = $decodedTags;
            }
        }
        $tagMap = self::allQuickTagLabels();
        $quickTags = [];
        foreach ($rawTags as $tCode) {
            if (is_string($tCode) && $tCode !== '') {
                $quickTags[] = [
                    'code' => $tCode,
                    'label' => $tagMap[$tCode] ?? $tCode,
                ];
            }
        }

        $promptMeta = self::PROMPTS[$catCode] ?? self::PROMPTS['new_idea'];
        $promptPrimary = (string) ($row['prompt_primary'] ?? '');
        $promptSecondary = isset($row['prompt_secondary']) && is_string($row['prompt_secondary']) && trim($row['prompt_secondary']) !== ''
            ? $row['prompt_secondary']
            : null;

        $excerpt = mb_strlen($promptPrimary, 'UTF-8') > 110
            ? (mb_substr($promptPrimary, 0, 107, 'UTF-8') . '…')
            : $promptPrimary;

        $hydrated = [
            'id' => (int) ($row['id'] ?? 0),
            'category' => $catCode,
            'category_meta' => $catMeta,
            'area_code' => $areaCode,
            'area_meta' => [
                'code' => (string) $areaMeta['code'],
                'icon' => (string) $areaMeta['icon'],
                'label' => (string) $areaMeta['label'],
            ],
            'sub_area_code' => $subAreaCode,
            'sub_area_meta' => $subAreaMeta,
            'feeling_code' => $feelingCode,
            'feeling_meta' => $feelingMeta,
            'is_urgent_bug' => $catCode === 'bug' && $feelingCode === 'blocker',
            'quick_tags' => $quickTags,
            'prompt_primary_label' => (string) $promptMeta['primary_label'],
            'prompt_primary' => $promptPrimary,
            'prompt_secondary_label' => (string) $promptMeta['secondary_label'],
            'prompt_secondary' => $promptSecondary,
            'excerpt' => $excerpt,
            'status' => $statusCode,
            'status_meta' => $statusMeta,
            'admin_public_reply' => isset($row['admin_public_reply']) && is_string($row['admin_public_reply']) && trim($row['admin_public_reply']) !== ''
                ? $row['admin_public_reply']
                : null,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_at_formatted' => $this->formatDateTime(isset($row['created_at']) ? (string) $row['created_at'] : null),
            'reviewed_at_formatted' => $this->formatDateTime(isset($row['reviewed_at']) ? (string) $row['reviewed_at'] : null),
        ];

        if ($includeAdminFields) {
            $ctx = ['device_class' => null, 'display_mode' => null, 'source_path' => null];
            if (isset($row['context_json']) && is_string($row['context_json']) && $row['context_json'] !== '') {
                $decodedCtx = json_decode($row['context_json'], true);
                if (is_array($decodedCtx)) {
                    $ctx['device_class'] = is_string($decodedCtx['device_class'] ?? null) ? $decodedCtx['device_class'] : null;
                    $ctx['display_mode'] = is_string($decodedCtx['display_mode'] ?? null) ? $decodedCtx['display_mode'] : null;
                    $ctx['source_path'] = is_string($decodedCtx['source_path'] ?? null) ? $decodedCtx['source_path'] : null;
                }
            }

            $deviceLabel = match ($ctx['device_class']) {
                'mobile' => '📱 Móvil',
                'tablet' => '📲 Tablet',
                'desktop' => '💻 Escritorio',
                default => null,
            };
            $modeLabel = match ($ctx['display_mode']) {
                'standalone' => '🧩 App PWA',
                'browser' => '🌐 Navegador',
                default => null,
            };

            $hydrated['user_id'] = (int) ($row['user_id'] ?? 0);
            $hydrated['user_nickname'] = (string) ($row['user_nickname'] ?? 'Jugador');
            $hydrated['user_player_id'] = (string) ($row['user_player_id'] ?? '');
            $hydrated['user_account_status'] = (string) ($row['user_account_status'] ?? 'active');
            $hydrated['admin_internal_note'] = isset($row['admin_internal_note']) && is_string($row['admin_internal_note']) && trim($row['admin_internal_note']) !== ''
                ? $row['admin_internal_note']
                : null;
            $hydrated['reviewer_name'] = isset($row['reviewer_name']) && is_string($row['reviewer_name']) && trim($row['reviewer_name']) !== ''
                ? $row['reviewer_name']
                : null;
            $hydrated['updated_at_formatted'] = $this->formatDateTime(isset($row['updated_at']) ? (string) $row['updated_at'] : null);
            $hydrated['context'] = [
                'device_class' => $ctx['device_class'],
                'device_label' => $deviceLabel,
                'display_mode' => $ctx['display_mode'],
                'display_mode_label' => $modeLabel,
                'source_path' => $ctx['source_path'],
            ];
        }

        return $hydrated;
    }

    private function formatDateTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        $tzName = (string) $this->config->get('app.timezone', 'Europe/Madrid');
        if ($tzName === '') {
            $tzName = 'Europe/Madrid';
        }
        try {
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($tzName))->format('d/m/Y H:i');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    private function sanitizeMultilineText(string $text): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", $text);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $clean) ?? '';
        $clean = preg_replace("/\n{3,}/u", "\n\n", $clean) ?? '';
        return trim($clean);
    }

    private function sanitizeSingleLineOrShortText(string $text, int $maxLength): string
    {
        $clean = $this->sanitizeMultilineText($text);
        if ($clean === '') {
            return '';
        }
        return mb_substr($clean, 0, $maxLength, 'UTF-8');
    }
}
