<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AuthService;
use SMW\Services\NotificationService;
use SMW\Services\ProfileService;
use SMW\Services\SocialService;
use SMW\Services\WorldService;
use SMW\Validators\BirthDateValidator;

final class ProfileController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly ProfileService $profileService,
        private readonly SocialService $socialService,
        private readonly NotificationService $notifications,
        private readonly SessionManager $session,
        private readonly WorldService $worldService
    ) {
    }

    public function showOwnProfile(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $profile = $this->profileService->getOwnProfileSummary((int) $user['id']);
        if ($profile === null) {
            return Response::redirect('/login');
        }

        $savedNotice = (bool) $this->session->pullFlash('profile_saved', false);
        $passwordSavedNotice = (bool) $this->session->pullFlash('profile_password_saved', false);
        $adventureSummary = $this->worldService->getUserAdventureSummary((int) $user['id']);

        return $this->renderPage('profile/me', 'Mi perfil', [
            'currentUser' => $user,
            'profile' => $profile,
            'savedNotice' => $savedNotice,
            'passwordSavedNotice' => $passwordSavedNotice,
            'adventureSummary' => $adventureSummary,
        ]);
    }

    public function showEdit(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $profile = $this->profileService->getOwnProfileSummary((int) $user['id']);
        if ($profile === null) {
            return Response::redirect('/login');
        }

        $timezone = (string) $this->config->get('app.timezone', BirthDateValidator::DEFAULT_TIMEZONE);

        return $this->renderPage('profile/edit', 'Editar perfil', [
            'currentUser' => $user,
            'profile' => $profile,
            'avatars' => $this->profileService->availableAvatars(),
            'birthDateBounds' => BirthDateValidator::inputBounds($timezone),
            'errors' => [],
        ]);
    }

    public function update(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        $profile = $this->profileService->getOwnProfileSummary($userId) ?? [];
        $timezone = (string) $this->config->get('app.timezone', BirthDateValidator::DEFAULT_TIMEZONE);
        $birthDateBounds = BirthDateValidator::inputBounds($timezone);

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderPage('profile/edit', 'Editar perfil', [
                'currentUser' => $user,
                'profile' => $profile,
                'avatars' => $this->profileService->availableAvatars(),
                'birthDateBounds' => $birthDateBounds,
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
            ], 419);
        }

        $res = $this->profileService->updateProfile($userId, [
            'nickname' => $request->postString('nickname'),
            'avatar_key' => $request->postString('avatar_key'),
            'birth_date' => $request->postString('birth_date'),
        ], $request->ip());

        if (!$res['ok']) {
            $updatedProfile = $this->profileService->getOwnProfileSummary($userId) ?? $profile;
            $updatedProfile['nickname'] = $request->postString('nickname');
            $updatedProfile['avatar_key'] = $request->postString('avatar_key');
            $rawBirthDate = trim($request->postString('birth_date'));
            $updatedProfile['birth_date'] = $rawBirthDate === '' ? null : $rawBirthDate;

            return $this->renderPage('profile/edit', 'Editar perfil', [
                'currentUser' => $user,
                'profile' => $updatedProfile,
                'avatars' => $this->profileService->availableAvatars(),
                'birthDateBounds' => $birthDateBounds,
                'errors' => $res['errors'] ?? ['No se ha podido actualizar el perfil.'],
            ], 422);
        }

        $this->session->setFlash('profile_saved', true);
        return Response::redirect('/profile');
    }

    public function showChangePassword(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        return $this->renderPage('profile/password', 'Cambiar contraseña', [
            'currentUser' => $user,
            'errors' => [],
        ]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderPage('profile/password', 'Cambiar contraseña', [
                'currentUser' => $user,
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
            ], 419);
        }

        $res = $this->auth->changePassword(
            (int) $user['id'],
            $request->postString('current_password'),
            $request->postString('new_password'),
            $request->postString('new_password_confirmation'),
            $request->ip()
        );

        if (!$res['ok']) {
            return $this->renderPage('profile/password', 'Cambiar contraseña', [
                'currentUser' => $user,
                'errors' => $res['errors'] ?? ['No se ha podido actualizar la contraseña.'],
            ], 422);
        }

        $this->session->setFlash('profile_password_saved', true);
        return Response::redirect('/profile');
    }

    /**
     * @param array<string, string> $params
     */
    public function showPublic(array $params): Response
    {
        $playerId = (string) ($params['playerId'] ?? '');
        $publicProfile = $this->profileService->getPublicProfileByPlayerId($playerId);
        if ($publicProfile === null) {
            return $this->notFoundPlayerResponse();
        }

        $currentUser = $this->auth->currentUser();
        $relationState = $currentUser !== null
            ? $this->socialService->resolveRelationState((int) $currentUser['id'], (int) $publicProfile['id'])
            : 'guest';

        if ($relationState === 'unavailable') {
            return $this->notFoundPlayerResponse();
        }

        return $this->renderPage('profile/public', 'Jugador ' . (string) $publicProfile['player_id'], [
            'currentUser' => $currentUser,
            'publicProfile' => $publicProfile,
            'relationState' => $relationState,
        ]);
    }

    private function notFoundPlayerResponse(): Response
    {
        $currentUser = $this->auth->currentUser();
        $unreadCount = $currentUser !== null ? $this->notifications->unreadCount((int) $currentUser['id']) : 0;

        return Response::html(
            $this->view->render('pages/error', [
                'pageTitle' => 'Jugador no encontrado — ' . (string) $this->config->get('app.name', 'Super Marta World'),
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'publicMessage' => 'El perfil público solicitado no existe o no está disponible.',
                'debugDetails' => null,
                'currentUser' => $currentUser,
                'csrfField' => $this->csrf->field(),
                'unreadNotifications' => $unreadCount,
            ]),
            404
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderPage(string $template, string $title, array $data, int $status = 200): Response
    {
        $currentUser = $this->auth->currentUser();
        $unreadCount = $currentUser !== null ? $this->notifications->unreadCount((int) $currentUser['id']) : 0;

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'csrfField' => $this->csrf->field(),
            'unreadNotifications' => $unreadCount,
        ]));

        return Response::html($html, $status);
    }
}
