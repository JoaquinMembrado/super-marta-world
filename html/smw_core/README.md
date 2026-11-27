# Super Marta World — Fase 1 (Estructura contenida en `html/`)

Adaptado a hostings compartidos (como Piensa Solutions) donde **no se permite crear directorios en la raíz** y solo es posible subir archivos dentro de `html/`.

## Estructura
- `html/index.php` — Único front-controller público.
- `html/.htaccess` — Redirección HTTPS, enrutamiento y bloqueo HTTP (`403`) de `smw_core/` y archivos sensibles.
- `html/assets/` — CSS y JS públicos.
- `html/smw_core/` — Núcleo privado de la aplicación (`app/`, `config/`, `database/`, `games/`, `storage/`, `views/`, `docs/`, `scripts/`), protegido con triple capa (`html/.htaccess`, `smw_core/.htaccess` y `index.php` con `403`).

## Documentación
- `smw_core/docs/ARCHITECTURE.md`
- `smw_core/docs/INSTALL.md`
- `smw_core/docs/SECURITY.md`
- `smw_core/docs/DEVELOPMENT.md`
