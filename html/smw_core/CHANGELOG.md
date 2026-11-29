# Changelog

## Compartir Invitaciones por Móvil / WhatsApp, Enlace Directo `/invite/{code}`, Tarjeta QR Local y Envío por E-mail
- Añadida ruta pública `GET /invite/{code}` en `html/index.php` y unificado el flujo de previsualización de invitaciones con `GET /register?invite=...` en `AuthController` (`showRegisterFromInvite()`, `InvitationService::buildInviteUrl()` y `previewForRegistration()`), con límite anti-enumeración (`invitation_preview`), degradación segura, cabeceras `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store...`, `Referrer-Policy: no-referrer` y metadatos Open Graph (`$ogMeta` en `views/layouts/main.php`).
- Actualizada la vista `views/auth/register.php` para mostrar la tarjeta de bienvenida con el avatar y nickname público del invitador cuando el código es válido, o un aviso claro para enlaces caducados, agotados, revocados o no válidos, manteniendo el campo siempre editable.
- Creado codificador QR puro en JavaScript Vanilla (`html/assets/js/smw-qr.js`, ISO/IEC 18004, Versiones 1–10, modo Byte UTF-8, nivel de corrección `H`, GF(256)/Reed-Solomon y evaluación de las 8 máscaras) sin dependencias ni APIs externas, 100% compatible con CSP `script-src 'self'`.
- Creado módulo de compartición y tarjeta QR (`html/assets/js/smw-invitations.js`): renderiza en `<canvas>` (`900 × 1140` px) la tarjeta 16-bit con emblema central `merengue-cap` (<= 20% del área), *quiet zone* >= 4 módulos y pie visible con `super-marta-world.com` y el código; añade Web Share API (enlace e imagen PNG), enlace directo de WhatsApp (`wa.me`), descarga PNG y modal `<dialog id="smw-qr-modal">` accesible.
- Añadido envío opcional de invitación por correo electrónico directamente en el formulario *«Generar nuevo código»* (`InvitationController::create()` + `Mailer::sendInvitationEmail()`), con validación anti-inyección SMTP, rate limiting dedicado (`invitation_email_cooldown` e `invitation_email_send`), degradación segura si falla SMTP y cero retención del correo destinatario en MySQL, `audit_logs`, logs y sesión.
- Actualizados `views/invitations/index.php`, `assets/css/smw-phase2.css`, `config/config.example.php`, `html/sw.js` (`smw-static-v5` precacheando `smw-qr.js` y `smw-invitations.js` y excluyendo `/invite/*`) y documentación (`docs/INVITATIONS.md`, `docs/SECURITY.md`, `README.md`).

## Sustitución de Edad Estática (`age`) por Fecha de Cumpleaños (`birth_date`)
- Añadida migración idempotente `008_replace_age_with_birth_date.sql` para MySQL 8 y phpMyAdmin: añade `users.birth_date` (`DATE NULL`), calcula retroactivamente la fecha de los registros previos a partir de `created_at` y `age` (`DATE_SUB(DATE(created_at), INTERVAL age YEAR)`), elimina la restricción `CHECK` `chk_users_age_range` y borra definitivamente la columna `users.age`.
- Actualizada la semilla `database/seeds/001_bootstrap_first_invite.sql` para insertar `birth_date` en lugar de `age`.
- Creado el validador centralizado `app/Validators/BirthDateValidator.php` (`validate()`, `calculateAge()`, `formatDisplay()` e `inputBounds()`) con comprobación de calendario real, rechazo de fechas futuras, rango lógico de 4–120 años en `Europe/Madrid` y límites sincronizados para `<input type="date">`.
- Actualizados `AuthService`, `AuthTokenService`, `ProfileService`, `ProfileController` y `AdminAnalyticsService` para eliminar cualquier referencia SQL a `users.age`, calcular la edad dinámicamente en servidor y registrar únicamente `birth_date_set` (booleano) en `audit_logs` sin almacenar el valor de la fecha.
- Actualizadas las vistas `views/profile/edit.php` (`<input type="date">` nativo sin JS inline), `views/profile/me.php`, `views/admin/users_index.php` y `views/admin/user_detail.php` para mostrar la fecha de cumpleaños formateada (`dd/mm/yyyy`) y la edad actual calculada, manteniendo la privacidad estricta en `/players/{player_id}`.
- Actualizada la documentación técnica (`docs/DATABASE.md`, `docs/USERS.md`, `docs/ADMIN.md`, `docs/SECURITY.md` y `README.md`) con el nuevo esquema y la guía de despliegue seguro de la migración `008`.

## PWA a Pantalla Completa Sin Marcos (Edge-to-Edge)
- Añadido Web App Manifest (`html/manifest.webmanifest`) con `display: "fullscreen"`, `display_override: ["fullscreen", "standalone", "minimal-ui"]`, `orientation: "any"`, `start_url: "/?source=pwa"` e iconos `any` y `maskable`.
- Generados 5 iconos pixel-art estáticos en `html/assets/icons/` (`icon-192.png`, `icon-512.png`, `icon-maskable-192.png`, `icon-maskable-512.png`, `apple-touch-icon-180.png`) 100% originales desde `merengue-cap.svg` con escalado entero *nearest-neighbor* (script local `smw_core/scripts/generate_pwa_icons.mjs`).
- Actualizado `views/layouts/main.php` con `viewport-fit=cover`, manifest, `theme-color`, meta tags iOS/Android, `apple-touch-icon`, `smw-pwa.css` y `smw-pwa.js` (`defer`, cero scripts inline).
- Creado `assets/css/smw-pwa.css` con variables `--smw-safe-*` (`env(safe-area-inset-*)`), `100dvh`, `overscroll-behavior-y: none`, modo sin marcos (`fullscreen`/`standalone` + clase `smw-pwa-standalone` sin footer, cabecera compacta *sticky*, mapas y minijuegos *edge-to-edge*) manteniendo siempre seleccionables los IDs de jugador y códigos de invitación.
- Creado Service Worker seguro (`html/sw.js`, caché `smw-static-v1`) y página sin conexión 16-bit (`html/offline.html` + `assets/js/smw-offline.js`): precachea únicamente activos públicos y `offline.html`, aplica *Stale-While-Revalidate* solo bajo `/assets/`, navega siempre a red sin cachear HTML autenticado/CSRF y excluye `/api/*`, `/games/sandbox/*` y peticiones no-GET.
- Añadido flujo voluntario y discreto de instalación en `views/components/header.php` + `assets/js/smw-pwa.js` (`beforeinstallprompt` con memoria de 14 días en `localStorage`, guía amigable de 2 pasos en iOS Safari y ocultación automática al instalarse o ejecutarse en modo *standalone*).
- Mejorado `assets/js/smw-game-host.js` (manejo seguro de `webkitExitFullscreen` y retorno limpio al plano/selector o mapa al pulsar `✕ Salir` desde un minijuego inmersivo en modo PWA) y reforzada la navegación interna en vistas secundarias para uso *standalone* sin barra del navegador.
- Configurado `html/.htaccess` con `AddType application/manifest+json .webmanifest` y cabeceras `Cache-Control` (`no-cache` para `sw.js`, `max-age=3600` para `manifest.webmanifest`), y añadidos `worker-src 'self'` y `manifest-src 'self'` a la CSP en `smw_core/config/config.example.php`.

## Misión Hotel Hard Rock (Adeje) — Plano Interactivo 16-bit, Pin-Pon y Snorkel
- Añadida migración idempotente `006_mission_hard_rock_adeje.sql` activando el módulo `tenerife-hard-rock` con sus 2 fases (`ping-pong`, fragmento `HRK-3P1`; `snorkel`, fragmento `HRK-8S5`), sello `STAMP-TFN-HARDROCK` y desbloqueo automático de las 6 excursiones de Tenerife al completar ambas fases.
- Creado el plano interactivo SVG 16-bit del Hotel Hard Rock (`views/missions/partials/hard_rock_map.php` + `assets/js/smw-hard-rock-map.js`) como selector visual de fases con pantalla completa y puntos de interés del resort.
- Implementado el Minijuego 1: **Pin-Pon en la Terraza** (`games/missions/tenerife-hard-rock/ping-pong.html`) con perspectiva arcade 16-bit, 3 rivales (Fácil, Normal, Pro), duración a 5/7/11 puntos, controles táctiles y modo pantalla completa inmersivo (`integrated_fullscreen_ui: true`).
- Implementado el Minijuego 2: **Snorkel en la Laguna Atlántica** (`games/missions/tenerife-hard-rock/snorkel.html`), arcade submarino 2D 100% original en HTML5 Canvas con física de flotabilidad y brazada, 4 capas de paralaje volcánico de Costa Adeje, protagonista con gorro rojo de merengue y gafas/tubo de snorkel, 3 boyas de control, 12 tesoros marinos, corrientes de burbujas recargables, fauna marina (medusas, peces globo, rayas, erizos volcánicos), audio retro Web Audio API, controles táctiles y modo pantalla completa inmersivo (`integrated_fullscreen_ui: true`).
- Completada la generación y validación en servidor de ambas fases en `app/Services/GameChallengeRegistry.php` (`tenerife-hard-rock` -> `ping-pong` y `snorkel`).

## Fase 3 — Mundo "Isla de Tenerife", Misiones, Protocolo de Minijuegos y 1º Minijuego
- Añadida migración `004_phase3_worlds_missions_games.sql` (9 tablas InnoDB/UTF8MB4 compatibles con MySQL 8: `worlds`, `missions`, `mission_phases`, `mission_requirements`, `user_mission_progress`, `user_phase_progress`, `game_sessions`, `game_rewards`, `user_rewards`).
- Añadida semilla idempotente `002_seed_world_tenerife.sql` con el mundo **Isla de Tenerife**, sus **9 misiones** (Aeropuerto, Hotel Hard Rock Adeje, Siam Park, Parasailing en la playa, Kayak con delfines en Los Gigantes, El Norte de la isla, Piscinas naturales de Bajamar, Excursión en buggy por el Teide y Pico del Teide como etapa final), sus fases, requisitos de desbloqueo semi-abierto y sellos/trofeo.
- Implementado mapa dinámico SVG pixel-art 16-bit de Tenerife (`/worlds`, `/worlds/tenerife`) con rutas y nodos posicionados desde MySQL.
- Implementado protocolo aislado de integración de minijuegos `SMW-GAME-PROTOCOL-1.0` (`iframe sandbox="allow-scripts"` sin `allow-same-origin`, CSP `connect-src 'none'`, `SMWGameSDK`, puente `smw-game-host.js` y API v1 `/api/v1/game-sessions/start` y `/submit` con validación en servidor, fragmentos y desbloqueos).
- Creado el primer minijuego jugable en el **Aeropuerto de Tenerife** (`tenerife-airport`) en fase única estilo **Pilotwings SNES (Mode 7)** (*Salto en paracaídas hacia la diana*, `salto-paracaidas`, fragmento `AER-6P9`), con controles táctiles (cruceta ergonómica + arrastre táctil), modo pantalla completa para móvil/tablet y muñeco equipado con gorro rojo con merengue.
- Incorporado icono de marca gorro con merengue (`assets/images/merengue-cap.svg`), acceso directo a Tenerife al iniciar sesión, menú superior simplificado (sin pestaña Inicio, pestaña Mundos oculta manteniendo `/worlds`, y desplegable único `Perfil` con Mi perfil, Amigos, Invitaciones, Bloqueos y Cerrar sesión).
- Mejorado el reenvío de correo de verificación y recuperación de contraseña con confirmación clara de envío y bloqueo temporal (cooldown de 120s en servidor y cuenta atrás en cliente).
- Vinculación automática como amigos en `friendships` al registrarse con un código de invitación.
- Integrado el progreso real en `/profile`, navegación superior y notificaciones internas (`phase_completed`, `mission_completed`, `mission_unlocked`).
- Añadida documentación técnica `docs/GAME_INTEGRATION_PROTOCOL.md`.

## Fase 2 — Registro, autenticación, perfil, invitaciones, sistema social y estabilización PHP 8.5
- Añadida migración `002_phase2_users_social.sql` con 11 tablas InnoDB/UTF8MB4 (incluyendo `session_version` en `users`).
- Añadido script de arranque inicial `seeds/001_bootstrap_first_invite.sql` para phpMyAdmin.
- Completados `Request`, `Response::redirect()`, `Csrf::field()`/`verify()`, `SessionManager` (mensajes flash PRG) y `NicknameValidator`.
- Fijada zona horaria UTC en PDO (`SET time_zone = '+00:00'`), `InvitationService` y `RateLimiter`.
- Implementado registro transaccional exclusivo mediante código de invitación.
- Implementada verificación de correo electrónico y reenvío con limitación de peticiones.
- Implementado inicio/cierre de sesión seguro con regeneración de ID, recuperación de contraseña y cambio de contraseña autenticado (`GET/POST /profile/password`) con invalidación global de sesiones.
- Preconfigurado transporte SMTP SSL (`smtp.buzondecorreo.com:465`, `no-reply@super-marta-world.com`) en `config.example.php` y `config.local.php` (pendiente contraseña real).
- Implementado ID único de jugador (`SMW-XXXXXX`) con copiado al portapapeles.
- Implementado perfil propio, edición con selección de avatares SVG originales y perfil público privado por defecto (ocultando perfiles ante bloqueos).
- Implementado sistema completo de invitaciones (generación, historial, usos, caducidad, revocación y notificación).
- Implementada búsqueda por ID, solicitudes de amistad, amistades canónicas bidireccionales, bloqueos, notificaciones internas y navegación responsive 16-bit.
- Añadido script CLI `scripts/test_phase2.php` y actualizada toda la documentación a PHP 8.5.
