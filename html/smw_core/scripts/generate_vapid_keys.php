<?php
declare(strict_types=1);

/**
 * Generador CLI nativo de claves VAPID P-256 (ES256 / RFC 8292) para Super Marta World.
 * Sin Composer ni dependencias externas.
 *
 * Uso: php html/smw_core/scripts/generate_vapid_keys.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Este script solo puede ejecutarse desde CLI.');
}

$root = dirname(__DIR__);
require_once $root . '/app/Security/WebPushCrypto.php';

use SMW\Security\WebPushCrypto;

echo "==============================================================\n";
echo " Super Marta World — Generador de claves VAPID (Merengue Admin)\n";
echo "==============================================================\n\n";

$hasOpenSsl = extension_loaded('openssl');
$hasCurl = extension_loaded('curl');

echo "PHP Version : " . PHP_VERSION . "\n";
echo "OpenSSL     : " . ($hasOpenSsl ? 'OK' : 'NO DISPONIBLE') . "\n";
echo "cURL        : " . ($hasCurl ? 'OK' : 'NO DISPONIBLE') . "\n\n";

if (!$hasOpenSsl) {
    fwrite(STDERR, "ERROR: Se requiere la extensión PHP openssl para generar claves VAPID P-256.\n");
    exit(1);
}

if (!$hasCurl) {
    fwrite(STDERR, "AVISO: La extensión PHP curl no está cargada en este CLI. Verifica que sí esté activa en Arsys/Apache.\n\n");
}

try {
    $pair = WebPushCrypto::generateVapidKeyPair();
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR generando claves VAPID: " . $e->getMessage() . "\n");
    exit(1);
}

echo "Claves generadas correctamente (curva prime256v1 / P-256).\n";
echo "Pega este bloque dentro de html/smw_core/config/config.local.php:\n\n";
echo "'admin_push' => [\n";
echo "    'enabled' => true,\n";
echo "    'vapid_subject' => 'mailto:admin@super-marta-world.com',\n";
echo "    'vapid_public_key' => '" . $pair['public_key'] . "',\n";
echo "    'vapid_private_key' => '" . $pair['private_key'] . "',\n";
echo "    'timeout_seconds' => 3,\n";
echo "    'connect_timeout_seconds' => 2,\n";
echo "    'ttl_seconds' => 86400,\n";
echo "],\n\n";
echo "IMPORTANTE: Mantén 'vapid_private_key' estrictamente en config.local.php (nunca en Git ni en el navegador).\n";
