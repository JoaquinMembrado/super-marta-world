<?php
declare(strict_types=1);

/**
 * Plantilla de configuración centralizada para Super Marta World (Fase 2).
 * Copia este archivo a config.local.php (en esta misma carpeta smw_core/config/)
 * y define los valores reales en el servidor.
 */

$coreRoot = dirname(__DIR__);

return [
    'app' => [
        'name' => 'Super Marta World',
        'phase' => 'Fase 3 — Mundo Tenerife y Minijuegos',
        'env' => 'production', // 'development' | 'production'
        'debug' => false,
        'url' => 'https://www.super-marta-world.com',
        'timezone' => 'Europe/Madrid',
    ],

    'paths' => [
        'root' => $coreRoot,
        'config' => __DIR__,
        'app' => $coreRoot . '/app',
        'views' => $coreRoot . '/views',
        'storage' => $coreRoot . '/storage',
        'logs' => $coreRoot . '/storage/logs',
        'temporary' => $coreRoot . '/storage/temporary',
        'games' => $coreRoot . '/games',
    ],

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'CHANGE_ME_DB_NAME',
        'user' => 'CHANGE_ME_DB_USER',
        'password' => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],

    'mail' => [
        'configured' => false,
        'transport' => 'smtp', // 'smtp' | 'mail'
        'smtp_host' => 'smtp.buzondecorreo.com',
        'smtp_port' => 465,
        'smtp_encryption' => 'ssl', // 'ssl' | 'tls' | 'none'
        'smtp_username' => 'no-reply@super-marta-world.com',
        'smtp_password' => 'CHANGE_ME_SMTP_PASSWORD',
        'from_email' => 'no-reply@super-marta-world.com',
        'from_name' => 'Super Marta World',
        'verification_ttl_hours' => 24,
        'password_reset_ttl_minutes' => 60,
    ],

    'invitations' => [
        'max_active_per_user' => 10,
        'default_max_uses' => 5,
        'max_uses_per_code' => 5,
        'default_ttl_days' => 14,
        'max_ttl_days' => 90,
        'allow_no_expiration' => true,
        'allow_creator_revoke' => false,
    ],

    'profile' => [
        'avatars' => [
            'marta_explorer' => ['label' => 'Marta Exploradora', 'file' => 'avatar-marta.svg'],
            'star_guardian' => ['label' => 'Guardián Estelar', 'file' => 'avatar-star.svg'],
            'forest_ranger' => ['label' => 'Vigilante del Bosque', 'file' => 'avatar-forest.svg'],
            'cloud_jumper' => ['label' => 'Saltador de Nubes', 'file' => 'avatar-cloud.svg'],
            'crystal_mage' => ['label' => 'Sabio de Cristal', 'file' => 'avatar-crystal.svg'],
            'ember_fox' => ['label' => 'Zorro de Brasa', 'file' => 'avatar-fox.svg'],
        ],
        'default_avatar' => 'marta_explorer',
    ],

    'rate_limits' => [
        'login' => ['max_hits' => 5, 'window_seconds' => 900, 'block_seconds' => 900],
        'admin_login' => ['max_hits' => 5, 'window_seconds' => 900, 'block_seconds' => 900],
        'admin_setup' => ['max_hits' => 5, 'window_seconds' => 3600, 'block_seconds' => 1800],
        'admin_user_delete' => ['max_hits' => 10, 'window_seconds' => 600, 'block_seconds' => 900],
        'admin_user_moderation' => ['max_hits' => 30, 'window_seconds' => 600, 'block_seconds' => 300],
        'admin_level_unlock' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300],
        'admin_invitation_action' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300],
        'admin_suggestion_update' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300],
        'admin_notification_action' => ['max_hits' => 60, 'window_seconds' => 300, 'block_seconds' => 300],
        'admin_push_subscribe' => ['max_hits' => 20, 'window_seconds' => 600, 'block_seconds' => 300],
        'admin_push_test' => ['max_hits' => 5, 'window_seconds' => 300, 'block_seconds' => 300],
        'suggestion_cooldown' => ['max_hits' => 1, 'window_seconds' => 60, 'block_seconds' => 60],
        'suggestion_create' => ['max_hits' => 5, 'window_seconds' => 3600, 'block_seconds' => 1800],
        'register' => ['max_hits' => 6, 'window_seconds' => 3600, 'block_seconds' => 1800],
        'verify_resend' => ['max_hits' => 3, 'window_seconds' => 1800, 'block_seconds' => 1800],
        'verify_resend_cooldown' => ['max_hits' => 1, 'window_seconds' => 120, 'block_seconds' => 120],
        'password_forgot' => ['max_hits' => 4, 'window_seconds' => 3600, 'block_seconds' => 1800],
        'password_forgot_cooldown' => ['max_hits' => 1, 'window_seconds' => 120, 'block_seconds' => 120],
        'player_search' => ['max_hits' => 20, 'window_seconds' => 300, 'block_seconds' => 600],
        'invitation_create' => ['max_hits' => 10, 'window_seconds' => 3600, 'block_seconds' => 900],
        'invitation_preview' => ['max_hits' => 30, 'window_seconds' => 600, 'block_seconds' => 600],
        'invitation_email_cooldown' => ['max_hits' => 1, 'window_seconds' => 30, 'block_seconds' => 30],
        'invitation_email_send' => ['max_hits' => 5, 'window_seconds' => 3600, 'block_seconds' => 1800],
        'friendship_request' => ['max_hits' => 15, 'window_seconds' => 3600, 'block_seconds' => 900],
        'game_session_start' => ['max_hits' => 40, 'window_seconds' => 600, 'block_seconds' => 300],
        'game_session_heartbeat' => ['max_hits' => 120, 'window_seconds' => 600, 'block_seconds' => 120],
        'game_session_submit' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300],
        'auth_refresh' => ['max_hits' => 30, 'window_seconds' => 600, 'block_seconds' => 300],
        'telemetry_heartbeat' => ['max_hits' => 120, 'window_seconds' => 600, 'block_seconds' => 120],
        'admin_connections_action' => ['max_hits' => 20, 'window_seconds' => 600, 'block_seconds' => 300],
    ],

    'admin' => [
        // Secreto aleatorio largo para habilitar /merengue/setup SOLO cuando la tabla `admins` está vacía.
        // Déjalo vacío ('') una vez creado el primer administrador (también se cierra automáticamente en BD).
        'bootstrap_token' => '',
        // Opcional: restringe el correo autorizado en /merengue/setup (vacío = permite cualquier correo válido con el token).
        'bootstrap_email' => '',
        // Tiempo máximo de inactividad de la sesión de administrador en segundos (7200 = 2 horas).
        'session_idle_timeout' => 7200,
    ],

    'admin_push' => [
        // Actívalo a true en config.local.php tras generar el par VAPID P-256 con:
        // php html/smw_core/scripts/generate_vapid_keys.php
        'enabled' => false,
        // Identificador del emisor VAPID ('mailto:...' o 'https://...')
        'vapid_subject' => 'mailto:admin@super-marta-world.com',
        // Clave pública P-256 descomprimida (65 bytes -> 87 caracteres Base64URL sin padding)
        'vapid_public_key' => '',
        // Escalar privado P-256 (32 bytes -> 43 caracteres Base64URL sin padding) o clave privada PEM
        'vapid_private_key' => '',
        // Timeouts estrictos cURL (en segundos) para no ralentizar peticiones del juego
        'timeout_seconds' => 3,
        'connect_timeout_seconds' => 2,
        // Tiempo de vida del mensaje en el servicio Push del navegador (86400 = 24 horas)
        'ttl_seconds' => 86400,
    ],

    'security' => [
        'force_https' => true,
        'session_name' => 'SMW_SESSID',
        'session_lifetime' => 86400, // 1 día (alineado con el access token)
        'session_cookie_httponly' => true,
        'session_cookie_samesite' => 'Lax',
        'access_token_cookie' => 'SMW_ACCESS',
        'refresh_token_cookie' => 'SMW_REFRESH',
        'access_token_ttl' => 86400, // 1 día (24 horas)
        'refresh_token_ttl' => 2592000, // 30 días (deslizable en cada rotación)
        'refresh_grace_seconds' => 30, // Ventana de gracia para peticiones concurrentes durante la rotación
        'token_secret' => '', // Recomendado: cadena aleatoria larga en config.local.php (si está vacía, se deriva automáticamente)
        'csrf_token_key' => '_smw_csrf_token',
        // Lista de IPs o rangos CIDR de proxies confiables (dejar vacío en Arsys directo; rellenar solo si hay Cloudflare/reverse proxy).
        'trusted_proxies' => [],
        'csp' => [
            'default-src' => "'self'",
            'script-src' => "'self'",
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data:",
            'font-src' => "'self'",
            'connect-src' => "'self'",
            'worker-src' => "'self'",
            'manifest-src' => "'self'",
            'frame-src' => "'self'",
            'frame-ancestors' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
        ],
    ],

    'telemetry' => [
        'enabled' => true,
        'idle_timeout_minutes' => 30,
        'heartbeat_interval_seconds' => 60,
        'max_heartbeat_delta_seconds' => 75,
        // Días que se conserva la IP completa antes de anonimizarla automáticamente (0 = sin anonimización automática)
        'ip_retention_days' => 180,
        // Días tras los cuales purgar filas muy antiguas del historial (0 = conservar indefinidamente sin IP completa)
        'connection_retention_days' => 0,
    ],

    'logging' => [
        'enabled' => true,
        'level' => 'error',
        'max_files' => 30,
    ],
];
