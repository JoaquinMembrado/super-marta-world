<?php
declare(strict_types=1);

/**
 * Plantilla de configuración centralizada para Super Marta World (Fase 1).
 * Copia este archivo a config.local.php (en esta misma carpeta smw_core/config/)
 * y define los valores reales en el servidor.
 */

$coreRoot = dirname(__DIR__);

return [
    'app' => [
        'name' => 'Super Marta World',
        'phase' => 'Fase 1 — Infraestructura',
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

    'security' => [
        'force_https' => true,
        'session_name' => 'SMW_SESSID',
        'session_lifetime' => 7200,
        'session_cookie_httponly' => true,
        'session_cookie_samesite' => 'Lax',
        'csrf_token_key' => '_smw_csrf_token',
        'csp' => [
            'default-src' => "'self'",
            'script-src' => "'self'",
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data:",
            'font-src' => "'self'",
            'connect-src' => "'self'",
            'frame-ancestors' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
        ],
    ],

    'logging' => [
        'enabled' => true,
        'level' => 'error',
        'max_files' => 30,
    ],
];
