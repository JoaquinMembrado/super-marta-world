# Guía de desarrollo — Super Marta World (PHP 8.5)

## Convenciones técnicas
- PHP **8.5** con `declare(strict_types=1);` al inicio de cada archivo PHP.
- Tipado estricto y parámetros explícitamente nulables (`?Type $param = null`) compatibles con PHP 8.5.
- Namespace `SMW\` mapeado a `html/smw_core/app/` mediante el autoloader nativo en `html/index.php` (sin Composer).
- Consultas SQL preparadas con PDO (`ATTR_EMULATE_PREPARES => false`), `utf8mb4` y zona horaria `UTC` (`SET time_zone = '+00:00'`).
- Escape HTML obligatorio en vistas con `Sanitizer::html()` o el helper `$e(...)` (`ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`).
- Toda acción `POST` autenticada que modifique estado debe verificar CSRF y aplicar patrón PRG (Post/Redirect/Get) con mensajes flash de `SessionManager`.

## Despliegue y cambios de esquema
- Subida mediante SFTP conservando permisos `0755`/`0644` y sin modificar `html/.htaccess`.
- Cualquier cambio de esquema MySQL 8 se prepara como archivo `.sql` incremental en `html/smw_core/database/migrations/` para importar manualmente mediante phpMyAdmin (sin ejecutores SQL web ni rutas públicas de instalación).
