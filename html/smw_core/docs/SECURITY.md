# Seguridad — Super Marta World (Fase 1)

## Aislamiento dentro de `html/`
Al alojar `smw_core/` dentro de `html/`, es crítico verificar que el servidor web (Apache en Piensa Solutions) respeta los archivos `.htaccess`.
- `html/.htaccess` bloquea con `403` cualquier petición a `/smw_core` o archivos ocultos (`.htaccess`, `.gitignore`).
- `html/smw_core/.htaccess` y los `.htaccess` de `app/`, `config/`, `database/`, `games/`, `storage/`, `views/`, `docs/` y `scripts/` deniegan todo acceso HTTP directo.
- Cada subcarpeta incluye un `index.php` que devuelve `403 Forbidden` si se desactivara el listado o si alguien intentara acceder al índice del directorio.
