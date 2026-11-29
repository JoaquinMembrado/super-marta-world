<?php
declare(strict_types=1);

namespace SMW\Controllers;

use JsonException;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AuthService;
use SMW\Services\NotificationService;
use SMW\Services\RateLimiter;
use SMW\Services\SuggestionService;

final class SuggestionController
{
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const COOLDOWN_RATE_LIMIT = [
        'max_hits' => 1,
        'window_seconds' => 60,
        'block_seconds' => 60,
    ];

    private const CREATE_RATE_LIMIT = [
        'max_hits' => 5,
        'window_seconds' => 3600,
        'block_seconds' => 1800,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly SuggestionService $suggestions,
        private readonly NotificationService $notifications,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $session
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->privateRedirect('/login');
        }

        $userId = (int) $user['id'];
        $nickname = (string) ($user['nickname'] ?? 'Aventurero');
        $rawFrom = $request->queryString('from', '');
        $sourceContext = $this->suggestions->resolveSourceContext($rawFrom !== '' ? $rawFrom : null, $userId);

        $successFlash = $this->session->pullFlash('ideas_success', null);
        $errorsFlash = $this->session->pullFlash('ideas_errors', []);
        $oldFlash = $this->session->pullFlash('ideas_old', null);
        $errorStepFlash = $this->session->pullFlash('ideas_error_step', null);

        $old = [
            'category' => '',
            'area_code' => $sourceContext['area_code'] ?? '',
            'sub_area_code' => $sourceContext['sub_area_code'] ?? '',
            'feeling_code' => '',
            'quick_tags' => [],
            'prompt_primary' => '',
            'prompt_secondary' => '',
            'source_path' => $sourceContext['source_path'] ?? '',
        ];

        if (is_array($oldFlash)) {
            $old['category'] = (string) ($oldFlash['category'] ?? '');
            $old['area_code'] = (string) ($oldFlash['area_code'] ?? $old['area_code']);
            $old['sub_area_code'] = (string) ($oldFlash['sub_area_code'] ?? '');
            $old['feeling_code'] = (string) ($oldFlash['feeling_code'] ?? '');
            $old['quick_tags'] = is_array($oldFlash['quick_tags'] ?? null) ? $oldFlash['quick_tags'] : [];
            $old['prompt_primary'] = (string) ($oldFlash['prompt_primary'] ?? '');
            $old['prompt_secondary'] = (string) ($oldFlash['prompt_secondary'] ?? '');
            $old['source_path'] = (string) ($oldFlash['source_path'] ?? $old['source_path']);
        }

        $schemaReady = true;
        $myIdeas = [];
        try {
            $myIdeas = $this->suggestions->listForPlayer($userId, 30);
        } catch (PDOException) {
            $schemaReady = false;
        }

        $wizardConfig = $this->suggestions->buildWizardClientConfig($nickname, $userId);
        try {
            $wizardConfigJson = json_encode($wizardConfig, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            $wizardConfigJson = '{}';
        }

        $html = $this->view->render('suggestions/index', [
            'pageTitle' => 'Taller de Ideas — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'unreadNotifications' => $this->notifications->unreadCount($userId),
            'extraStyles' => ['/assets/css/smw-suggestions.css'],
            'extraScripts' => ['/assets/js/smw-suggestions.js'],
            'categories' => SuggestionService::categories(),
            'areas' => $this->suggestions->getAreas($userId),
            'feelingGroups' => SuggestionService::feelingGroups(),
            'quickTagsByCategory' => SuggestionService::quickTagsByCategory(),
            'promptsByCategory' => SuggestionService::promptsByCategory(),
            'sourceContext' => $sourceContext,
            'old' => $old,
            'errors' => is_array($errorsFlash) ? $errorsFlash : [],
            'errorStep' => is_int($errorStepFlash) ? $errorStepFlash : null,
            'successFlash' => is_array($successFlash) ? $successFlash : null,
            'myIdeas' => $myIdeas,
            'schemaReady' => $schemaReady,
            'wizardConfigJson' => $wizardConfigJson,
        ]);

        return Response::html($html, 200, self::PRIVATE_HEADERS);
    }

    public function create(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->privateRedirect('/login');
        }

        $userId = (int) $user['id'];
        $nickname = (string) ($user['nickname'] ?? 'Aventurero');
        $rawTags = $request->post('quick_tags', []);
        if (!is_array($rawTags)) {
            $rawTags = [];
        }

        $input = [
            'category' => $request->postString('category', ''),
            'area_code' => $request->postString('area_code', ''),
            'sub_area_code' => $request->postString('sub_area_code', ''),
            'feeling_code' => $request->postString('feeling_code', ''),
            'quick_tags' => $rawTags,
            'prompt_primary' => $request->postString('prompt_primary', ''),
            'prompt_secondary' => $request->postString('prompt_secondary', ''),
            'device_class' => $request->postString('device_class', ''),
            'display_mode' => $request->postString('display_mode', ''),
            'source_path' => $request->postString('source_path', ''),
        ];

        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->session->setFlash('ideas_old', $this->safeOldFlash($input));
            $this->session->setFlash('ideas_errors', ['La sesión del formulario caducó un momento. ¡Pulsa de nuevo en enviar!']);
            $this->session->setFlash('ideas_error_step', 5);
            return $this->privateRedirect('/ideas');
        }

        $rateKey = 'user:' . $userId;

        // Comprobar límite por hora antes de procesar
        $createRl = $this->rateLimiter->checkAndHit('suggestion_create', $rateKey, self::CREATE_RATE_LIMIT);
        if (!$createRl['allowed']) {
            $waitMinutes = max(1, (int) ceil($createRl['retry_after'] / 60));
            $this->session->setFlash('ideas_old', $this->safeOldFlash($input));
            $this->session->setFlash('ideas_errors', [
                "¡Vaya lluvia de ideas, {$nickname}! Ya has enviado varias seguidas. Descansa unos {$waitMinutes} minuto(s) antes de mandarnos otra.",
            ]);
            $this->session->setFlash('ideas_error_step', 5);
            return $this->privateRedirect('/ideas');
        }

        // Comprobar cooldown rápido entre ideas (1 cada 60 s)
        $cooldownRl = $this->rateLimiter->checkAndHit('suggestion_cooldown', $rateKey, self::COOLDOWN_RATE_LIMIT);
        if (!$cooldownRl['allowed']) {
            $secs = max(1, (int) $cooldownRl['retry_after']);
            $this->session->setFlash('ideas_old', $this->safeOldFlash($input));
            $this->session->setFlash('ideas_errors', [
                "¡Qué rapidez! Espera {$secs} segundos antes de enviar otra idea nueva.",
            ]);
            $this->session->setFlash('ideas_error_step', 5);
            return $this->privateRedirect('/ideas');
        }

        try {
            $outcome = $this->suggestions->createSuggestion($userId, $input, $request->ip());
        } catch (PDOException) {
            $this->session->setFlash('ideas_old', $this->safeOldFlash($input));
            $this->session->setFlash('ideas_errors', [
                'El Taller de Ideas está terminando de prepararse. Inténtalo de nuevo en unos minutos.',
            ]);
            $this->session->setFlash('ideas_error_step', 5);
            return $this->privateRedirect('/ideas');
        }

        if (!$outcome['ok']) {
            $this->session->setFlash('ideas_old', is_array($outcome['sanitized'] ?? null) ? $outcome['sanitized'] : $this->safeOldFlash($input));
            $this->session->setFlash('ideas_errors', is_array($outcome['errors'] ?? null) ? $outcome['errors'] : ['Revisa tu idea antes de enviarla.']);
            $this->session->setFlash('ideas_error_step', (int) ($outcome['error_step'] ?? 1));
            return $this->privateRedirect('/ideas');
        }

        $this->session->setFlash('ideas_success', [
            'id' => (int) ($outcome['id'] ?? 0),
            'nickname' => $nickname,
        ]);

        return $this->privateRedirect('/ideas');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function safeOldFlash(array $input): array
    {
        $tags = [];
        if (is_array($input['quick_tags'] ?? null)) {
            foreach ($input['quick_tags'] as $t) {
                if (is_scalar($t)) {
                    $tags[] = mb_substr(trim((string) $t), 0, 48, 'UTF-8');
                }
            }
        }

        return [
            'category' => mb_substr(trim((string) ($input['category'] ?? '')), 0, 32, 'UTF-8'),
            'area_code' => mb_substr(trim((string) ($input['area_code'] ?? '')), 0, 64, 'UTF-8'),
            'sub_area_code' => mb_substr(trim((string) ($input['sub_area_code'] ?? '')), 0, 64, 'UTF-8'),
            'feeling_code' => mb_substr(trim((string) ($input['feeling_code'] ?? '')), 0, 32, 'UTF-8'),
            'quick_tags' => array_slice($tags, 0, SuggestionService::MAX_QUICK_TAGS),
            'prompt_primary' => mb_substr(trim((string) ($input['prompt_primary'] ?? '')), 0, SuggestionService::MAX_PROMPT_LENGTH, 'UTF-8'),
            'prompt_secondary' => mb_substr(trim((string) ($input['prompt_secondary'] ?? '')), 0, SuggestionService::MAX_PROMPT_LENGTH, 'UTF-8'),
            'source_path' => SuggestionService::sanitizeInternalFromPath((string) ($input['source_path'] ?? '')),
        ];
    }

    private function privateRedirect(string $location): Response
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($location));
        if ($clean === '' || !str_starts_with($clean, '/') || str_starts_with($clean, '//')) {
            $clean = '/ideas';
        }
        return new Response('', 302, array_merge(self::PRIVATE_HEADERS, ['Location' => $clean]));
    }
}
