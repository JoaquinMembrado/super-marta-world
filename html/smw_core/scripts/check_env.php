<?php
declare(strict_types=1);

/**
 * Script de comprobación de entorno para Fase 1 (CLI local).
 */

$root = dirname(__DIR__);
require_once $root . '/app/Core/Config.php';
require_once $root . '/app/Core/Logger.php';
require_once $root . '/app/Core/Database.php';

use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;

echo "PHP Version: " . PHP_VERSION . PHP_EOL;
echo "PDO MySQL available: " . (extension_loaded('pdo_mysql') ? 'YES' : 'NO') . PHP_EOL;
echo "Session available: " . (extension_loaded('session') ? 'YES' : 'NO') . PHP_EOL;

$config = Config::load($root . '/config');
$logger = new Logger($config);
$db = new Database($config, $logger);

echo "Env: " . $config->env() . PHP_EOL;
echo "Logs dir writable: " . (is_writable((string) $config->get('paths.logs')) ? 'YES' : 'NO') . PHP_EOL;

if ($db->ping()) {
    echo "MySQL PDO connection: OK" . PHP_EOL;
} else {
    echo "MySQL PDO connection: NOT CONNECTED (revisa smw_core/config/config.local.php y el servicio MySQL)" . PHP_EOL;
}
