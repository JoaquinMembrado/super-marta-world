# Guía de desarrollo — Super Marta World

- `declare(strict_types=1);` en todos los archivos PHP.
- Namespace `SMW\` mapeado a `html/smw_core/app/`.
- Consultas SQL preparadas con PDO y `utf8mb4`.
- Escape HTML obligatorio con `Sanitizer::html()`.
