# Arquitectura — Super Marta World (PHP 8.5, despliegue dentro de `html/`)

Dado que el hosting compartido ubica todo el proyecto web dentro de `html/` sin utilizar `/data/smw`, el núcleo privado se encapsula en `html/smw_core/`.

## Flujo de peticiones
1. `html/.htaccess` redirige las peticiones no estáticas al front-controller `html/index.php`.
2. `html/index.php` registra el autoloader `SMW\` -> `html/smw_core/app/`, carga `Config`, inicializa `Logger`, `ErrorHandler`, `SecurityHeaders` (HSTS, CSP, `X-Frame-Options: DENY`), `SessionManager`, `Csrf` y `Database` (PDO MySQL 8 en UTC).
3. El `Router` despacha la petición al controlador correspondiente (`HomeController`, `HealthController`, `AuthController`, `ProfileController`, `InvitationController`, `FriendshipController`, `NotificationController`, `PlaceholderController`).

## Protección frente a acceso HTTP directo
El acceso directo vía navegador a `html/smw_core/...` está bloqueado en tres niveles:
1. `RewriteRule ^smw_core(/|$) - [F,L]` en `html/.htaccess` (además de `RewriteRule (^|/)\. - [F,L]` y `<FilesMatch>`).
2. `Require all denied` / `Deny from all` en `html/smw_core/.htaccess` y en cada subcarpeta interna (`app/`, `config/`, `database/`, `docs/`, `games/`, `scripts/`, `storage/`, `views/`).
3. Archivo `index.php` con `http_response_code(403)` en `smw_core/` y en cada subcarpeta interna.

## Capa visual de mapas (Mundos y Etapas multi-fase)
- **Mapa del mundo (`views/world/map.php`):** Se renderiza en modo inmersivo *full-bleed* (`body.smw-page-world-map`, `100dvh`, sin marcos ni scroll, HUD flotante compacto, modal de sellos, pantalla completa y bloqueo/rotación horizontal en móvil/tablet).
- **Mapas inmersivos de etapas multi-fase (`views/missions/partials/*_map.php`):** Toda etapa/misión con más de una fase activa sigue el mismo patrón visual *full-bleed* (análogo al mapa del mundo y a pantalla completa), apoyado en una imagen de referencia en `referencias/`, con el resumen de retos y progreso integrado en el HUD flotante y una base CSS/JS reutilizable para todas las etapas multi-fase. Véase `GAME_INTEGRATION_PROTOCOL.md` (sección 6.1) y `0_fase.md` (secciones 12.3.1 y 26) para el protocolo de análisis previo obligatorio.
