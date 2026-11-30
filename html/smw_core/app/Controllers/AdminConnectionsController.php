<?php
declare(strict_types=1);

namespace SMW\Controllers;

use PDOException;
use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AdminAnalyticsService;
use SMW\Services\AdminAuthService;
use SMW\Services\AdminNotificationService;
use SMW\Services\AuditLogger;
use SMW\Services\ConnectionTelemetryService;
use SMW\Services\RateLimiter;
use SMW\Services\SuggestionService;

/**
 * Controlador administrativo del historial global de conexiones, dispositivos, SO,
 * resoluciones y política de retención de IPs en `/merengue/connections`.
 */
final class AdminConnectionsController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const RETENTION_RATE_LIMIT_FALLBACK = [
        'max_hits' => 20,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly AdminAnalyticsService $analytics,
        private readonly ConnectionTelemetryService $telemetry,
        private readonly AuditLogger $audit,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?SuggestionService $suggestions = null,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    /**
     * GET /merengue/connections
     */
    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminFlash = $this->sessionManager->pullFlash('admin_flash');

        // Retención oportunista sin Cron (máx. una vez cada 24 horas, lotes de 500 filas)
        try {
            $this->telemetry->runRetentionMaintenanceIfDue(false);
        } catch (\Throwable) {
        }

        try {
            $dashboard = $this->analytics->getGlobalConnectionsDashboard([
                'period' => $request->queryString('period', '30d'),
                'q' => $request->queryString('q', ''),
                'ip' => $request->queryString('ip', ''),
                'from' => $request->queryString('from', ''),
                'to' => $request->queryString('to', ''),
                'device_type' => $request->queryString('device_type', 'all'),
                'os_name' => $request->queryString('os_name', 'all'),
                'display_mode' => $request->queryString('display_mode', 'all'),
                'per_page' => $request->queryString('per_page', '25'),
                'page' => (int) $request->queryString('page', '1'),
            ]);
        } catch (PDOException) {
            $dashboard = [
                'migration_ready' => false,
                'kpis' => [],
                'charts' => [
                    'by_device_type' => [],
                    'by_os' => [],
                    'by_resolution' => [],
                    'by_display_mode' => [],
                ],
                'os_options' => [],
                'connections' => [],
                'filters' => [
                    'period' => '30d',
                    'q' => '',
                    'ip' => '',
                    'from' => '',
                    'to' => '',
                    'device_type' => 'all',
                    'os_name' => 'all',
                    'display_mode' => 'all',
                    'per_page' => '25',
                ],
                'pagination' => [
                    'page' => 1,
                    'per_page' => 25,
                    'total_items' => 0,
                    'total_pages' => 1,
                ],
            ];
        }

        $lastRetentionRunUtc = $this->telemetry->getLastRetentionRunAt();
        $retentionInfo = [
            'telemetry_enabled' => $this->telemetry->isEnabled(),
            'ip_retention_days' => $this->telemetry->ipRetentionDays(),
            'connection_retention_days' => $this->telemetry->connectionRetentionDays(),
            'idle_timeout_minutes' => (int) round($this->telemetry->idleTimeoutSeconds() / 60),
            'heartbeat_interval_seconds' => $this->telemetry->heartbeatIntervalSeconds(),
            'last_run_formatted' => $lastRetentionRunUtc !== null
                ? $this->analytics->formatDateTime($lastRetentionRunUtc)
                : 'Todavía sin ejecutar',
        ];

        return $this->renderAdmin($admin, 'admin/connections_index', 'Conexiones y dispositivos', [
            'dashboard' => $dashboard,
            'retention' => $retentionInfo,
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'connections',
            'loadGraphs' => false,
        ]);
    }

    /**
     * POST /merengue/connections/retention
     * Ejecución manual de retención/anonimización de IPs (CSRF + rate limit + PRG + flash + auditoría sin PII).
     */
    public function runRetention(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();

        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect('/merengue/connections');
        }

        $rateKey = $adminId . '|' . $ip;
        $rl = $this->rateLimiter->checkAndHit('admin_connections_action', $rateKey, self::RETENTION_RATE_LIMIT_FALLBACK);
        if (!$rl['allowed']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'warning',
                'title' => 'Límite temporal alcanzado',
                'message' => "Espera {$rl['retry_after']} segundos antes de volver a ejecutar el mantenimiento de retención.",
            ]);
            return $this->adminRedirect('/merengue/connections');
        }

        $outcome = $this->telemetry->runRetentionMaintenanceIfDue(true, $adminId, $ip);
        if (empty($outcome['schema_ready'])) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'warning',
                'title' => 'Migración pendiente',
                'message' => 'Importa primero html/smw_core/database/migrations/014_user_connections_and_devices.sql en phpMyAdmin.',
            ]);
            return $this->adminRedirect('/merengue/connections');
        }

        $anon = (int) ($outcome['anonymized_connections'] ?? 0);
        $clearedUsers = (int) ($outcome['cleared_user_ips'] ?? 0);
        $purged = (int) ($outcome['purged_connections'] ?? 0);
        $ipDays = (int) ($outcome['ip_retention_days'] ?? 0);
        $connDays = (int) ($outcome['connection_retention_days'] ?? 0);

        $details = [];
        $details[] = $anon . ' conexión(es) anonimizada(s)';
        $details[] = $clearedUsers . ' caché(s) de última IP limpiada(s)';
        if ($connDays > 0) {
            $details[] = $purged . ' registro(s) antiguo(s) purgado(s)';
        }

        $policyText = $ipDays > 0
            ? "Política activa: anonimizar IPs completas tras {$ipDays} días."
            : 'La anonimización automática de IPs está desactivada (ip_retention_days = 0).';

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Mantenimiento de retención completado',
            'message' => $policyText,
            'detail' => 'Resultado del lote: ' . implode(' · ', $details) . '.',
        ]);

        return $this->adminRedirect('/merengue/connections');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(
        array $admin,
        string $template,
        string $title,
        array $data = [],
        int $status = 200
    ): Response {
        $pendingSuggestions = $this->suggestions !== null ? $this->suggestions->countNewSuggestions() : 0;
        $unreadAdminNotifications = $this->adminNotifications !== null
            ? $this->adminNotifications->unreadCount((int) ($admin['id'] ?? 0))
            : 0;

        $html = $this->view->render($template, array_merge([
            'pageTitle' => $title . ' — Merengue Admin',
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => 'connections',
            'loadGraphs' => false,
            'adminFlash' => null,
            'pendingSuggestionsCount' => $pendingSuggestions,
            'unreadAdminNotificationsCount' => $unreadAdminNotifications,
        ], $data), 'layouts/admin');

        return Response::html($html, $status, self::ADMIN_HEADERS);
    }

    private function adminRedirect(string $location): Response
    {
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $location]));
    }
}
