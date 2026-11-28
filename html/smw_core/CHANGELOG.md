# Changelog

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
