<?php
declare(strict_types=1);

/**
 * Batería de pruebas automatizadas de Fase 2 (CLI PHP 8.5).
 * No debe ser accesible por HTTP (protegido por smw_core/.htaccess y scripts/.htaccess).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$coreRoot = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($coreRoot): void {
    $prefix = 'SMW\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $coreRoot . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Security\AuthTokenService;
use SMW\Security\Csrf;
use SMW\Security\PasswordHasher;
use SMW\Security\Sanitizer;
use SMW\Services\AdminInvitationService;
use SMW\Services\AuditLogger;
use SMW\Services\InvitationService;
use SMW\Validators\BirthDateValidator;
use SMW\Validators\NicknameValidator;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

// 1. NicknameValidator
$n1 = NicknameValidator::validate('  Marta   Estelar  ');
$assert($n1['ok'] === true && $n1['clean'] === 'Marta Estelar' && $n1['normalized'] === 'marta estelar', 'NicknameValidator normaliza espacios y minúsculas');
$n2 = NicknameValidator::validate('ab');
$assert($n2['ok'] === false, 'NicknameValidator rechaza longitud < 3');
$n3 = NicknameValidator::validate('<script>alert(1)</script>');
$assert($n3['ok'] === false, 'NicknameValidator rechaza caracteres HTML/XSS');

// 1b. BirthDateValidator
$refDate = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('Europe/Madrid'));
$bEmpty = BirthDateValidator::validate('   ', 'Europe/Madrid', $refDate);
$assert($bEmpty['ok'] === true && $bEmpty['value'] === null && $bEmpty['age'] === null, 'BirthDateValidator acepta vacío/espacios como null');
$bNull = BirthDateValidator::validate(null, 'Europe/Madrid', $refDate);
$assert($bNull['ok'] === true && $bNull['value'] === null, 'BirthDateValidator acepta null');
$bDayOf = BirthDateValidator::validate('2014-06-15', 'Europe/Madrid', $refDate);
$assert($bDayOf['ok'] === true && $bDayOf['value'] === '2014-06-15' && $bDayOf['age'] === 12, 'BirthDateValidator calcula edad exacta el día del cumpleaños');
$bBefore = BirthDateValidator::validate('2014-06-16', 'Europe/Madrid', $refDate);
$assert($bBefore['ok'] === true && $bBefore['age'] === 11, 'BirthDateValidator calcula edad exacta el día anterior al cumpleaños');
$bMinOk = BirthDateValidator::validate('2022-06-15', 'Europe/Madrid', $refDate);
$assert($bMinOk['ok'] === true && $bMinOk['age'] === 4, 'BirthDateValidator acepta exactamente 4 años');
$bUnder = BirthDateValidator::validate('2022-06-16', 'Europe/Madrid', $refDate);
$assert($bUnder['ok'] === false, 'BirthDateValidator rechaza menor de 4 años');
$bMaxOk = BirthDateValidator::validate('1906-06-15', 'Europe/Madrid', $refDate);
$assert($bMaxOk['ok'] === true && $bMaxOk['age'] === 120, 'BirthDateValidator acepta exactamente 120 años');
$bOver = BirthDateValidator::validate('1905-06-15', 'Europe/Madrid', $refDate);
$assert($bOver['ok'] === false, 'BirthDateValidator rechaza mayor de 120 años');
$bFuture = BirthDateValidator::validate('2026-06-16', 'Europe/Madrid', $refDate);
$assert($bFuture['ok'] === false, 'BirthDateValidator rechaza fechas futuras');
$bBadFmt = BirthDateValidator::validate('15/06/2014', 'Europe/Madrid', $refDate);
$assert($bBadFmt['ok'] === false, 'BirthDateValidator rechaza formato dd/mm/yyyy');
$bImpossible1 = BirthDateValidator::validate('2020-02-31', 'Europe/Madrid', $refDate);
$assert($bImpossible1['ok'] === false, 'BirthDateValidator rechaza fecha imposible 2020-02-31');
$bImpossible2 = BirthDateValidator::validate('2019-02-29', 'Europe/Madrid', $refDate);
$assert($bImpossible2['ok'] === false, 'BirthDateValidator rechaza 29 de febrero en año no bisiesto');
$assert(BirthDateValidator::formatDisplay('2014-06-15') === '15/06/2014', 'BirthDateValidator formatea a dd/mm/yyyy');
$assert(BirthDateValidator::calculateAge('2026-06-16', 'Europe/Madrid', $refDate) === null, 'BirthDateValidator::calculateAge devuelve null para fecha futura');
$bounds = BirthDateValidator::inputBounds('Europe/Madrid', $refDate);
$assert($bounds['min'] === '1906-06-15' && $bounds['max'] === '2022-06-15', 'BirthDateValidator::inputBounds calcula min/max sincronizados');

// 2. PasswordHasher
$hasher = new PasswordHasher();
$hash = $hasher->hash('Aventura2026');
$assert($hash !== 'Aventura2026' && $hasher->verify('Aventura2026', $hash), 'PasswordHasher verifica contraseña correcta');
$assert(!$hasher->verify('OtraClave123', $hash), 'PasswordHasher rechaza contraseña incorrecta');

// 3. Request & Response
$req = new Request('POST', '/friends/search?page=1', ['page' => '1'], ['player_id' => 'SMW-ABC123'], [], '203.0.113.10');
$assert($req->queryString('page') === '1' && $req->postString('player_id') === 'SMW-ABC123' && $req->ip() === '203.0.113.10', 'Request lee query, post e IP');
$redir = Response::redirect('/profile');
$assert($redir->statusCode() === 302 && $redir->header('Location') === '/profile', 'Response::redirect genera redirección interna segura');
$unsafeRedir = Response::redirect('https://evil.example/phish');
$assert($unsafeRedir->header('Location') === '/', 'Response::redirect bloquea redirecciones externas');

// 4. Sanitizer
$assert(Sanitizer::html('<img src=x onerror=alert(1)>') === '&lt;img src=x onerror=alert(1)&gt;', 'Sanitizer escapa etiquetas HTML');

// 5. Csrf (requiere sesión activa simulada en CLI si está disponible)
$config = Config::load($coreRoot . '/config');
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$csrf = new Csrf($config);
$tok = $csrf->token();
$assert($tok !== '' && $csrf->verify($tok) && !$csrf->verify('invalid'), 'Csrf genera y verifica tokens válidos');
$assert(str_contains($csrf->field(), 'type="hidden"'), 'Csrf::field genera input oculto');

// 6. AuthTokenService (Access Token de 1 día + verificación criptográfica)
$logger = new Logger($config);
$db = new Database($config, $logger);
$audit = new AuditLogger($db, $logger);
$tokenService = new AuthTokenService($db, $config, $audit, $logger);
$assert($tokenService->accessTokenTtl() === 86400, 'AuthTokenService configura Access Token con duración de 1 día (86400 s)');
$fixedNow = 1760000000;
$familyId = bin2hex(random_bytes(16));
$issued = $tokenService->createAccessToken(42, 3, $familyId, $fixedNow);
$assert($issued['expires_at'] === $fixedNow + 86400, 'Access Token fija caducidad exacta de +24 horas');
$claims = $tokenService->verifyAccessToken($issued['token'], $fixedNow + 3600);
$assert(
    is_array($claims) && $claims['sub'] === 42 && $claims['ver'] === 3 && $claims['fid'] === $familyId,
    'AuthTokenService valida firma HMAC-SHA256 y claims del Access Token'
);
$tampered = $issued['token'] . 'x';
$assert($tokenService->verifyAccessToken($tampered, $fixedNow + 3600) === null, 'AuthTokenService rechaza Access Token manipulado');
$assert($tokenService->verifyAccessToken($issued['token'], $fixedNow + 86401) === null, 'AuthTokenService rechaza Access Token caducado tras 1 día');
$expiredClaims = $tokenService->verifyAccessToken($issued['token'], $fixedNow + 86401, true);
$assert(is_array($expiredClaims) && $expiredClaims['fid'] === $familyId, 'AuthTokenService permite extraer family_id de token caducado para revocación');

// 6b. Constantes de invitaciones simplificadas y metadatos de estado en admin
$assert(
    InvitationService::USER_DEFAULT_MAX_USES === 5 && InvitationService::USER_DEFAULT_TTL_DAYS === 14,
    'InvitationService fija valores por defecto de jugador en 5 usos y 14 días'
);
$adminStatusMap = AdminInvitationService::statusMetaMap();
$assert(
    isset($adminStatusMap['active'], $adminStatusMap['exhausted'], $adminStatusMap['expired'], $adminStatusMap['revoked']),
    'AdminInvitationService define metadatos para los 4 estados de invitación'
);

// 7. Comprobación opcional de esquema en MySQL si la BD es alcanzable
if ($db->ping()) {
    $pdo = $db->getConnection();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $required = [
        'users', 'email_verification_tokens', 'password_reset_tokens',
        'auth_refresh_tokens', 'invitations', 'invitation_uses', 'friendship_requests',
        'friendships', 'user_blocks', 'notifications', 'rate_limits', 'audit_logs',
    ];
    $missing = array_diff($required, $tables);
    $assert($missing === [], 'Esquema MySQL completo (' . count($required) . ' tablas incluyendo auth_refresh_tokens)');
} else {
    echo "[SKIP] MySQL no alcanzable desde este entorno CLI; pruebas de BD omitidas.\n";
}

echo "\nResumen: {$passed} correctas, {$failed} fallidas.\n";
exit($failed > 0 ? 1 : 0);
