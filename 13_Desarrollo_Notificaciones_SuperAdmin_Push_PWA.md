# SUPER MARTA WORLD — PROMPT DE DESARROLLO · NOTIFICACIONES AL SUPER-ADMIN, WEB PUSH NATIVO Y PWA INDEPENDIENTE `/merengue`

## Bandeja interna de alertas en `/merengue` (cuentas, seguridad, moderación y «Taller de Ideas»), Web Push nativo (VAPID + RFC 8291 en PHP puro), respaldo por Email SMTP, PWA propia «Merengue Admin» y privacidad estricta de menores

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8, especialista en PWA/Web Push (RFC 8291 / RFC 8292) y experto en seguridad web y privacidad de menores**.

Vamos a implementar en **Super Marta World** un sistema completo de **notificaciones para el super-admin en el panel `/merengue`** que cubra cuentas, seguridad, moderación y las nuevas sugerencias enviadas por los jugadores desde el **«Taller de Ideas» (`/ideas`)** definido en `12_Desarrollo_Taller_Ideas_Sugerencias_Infantil.md`, combinando:

1. **Bandeja interna en `/merengue`** (campana/pestaña de alertas con contador de no leídas en la barra superior, vista de historial con filtros por categoría/estado y marcado de lectura).
2. **PWA independiente para `/merengue` («Merengue Admin»)** instalable en escritorio, Android e iOS/iPadOS (16.4+), completamente separada de la PWA de jugadores (`Super Marta World`) y sin cachear jamás datos administrativos.
3. **Web Push nativo 100% propio** (VAPID `ES256` + cifrado `aes128gcm` en PHP 8.4/8.5 nativo sin Composer ni servicios de terceros), compatible con Chrome, Edge, Firefox y Safari/iOS PWA.
4. **Respaldo por Email SMTP** reutilizando `Mailer.php` para alertas críticas (incluyendo fallos bloqueantes `bug` + `blocker` del Taller de Ideas) y/o fallback cuando no haya dispositivos Push activos o falle la entrega.
5. **Privacidad reforzada de menores en pantalla bloqueada y correo**: notificaciones Push en **modo discreto por defecto**, con opción configurable por administrador en `/merengue` para alternar entre modo discreto y modo resumen (mostrando solo metadatos estructurados y **nunca** el texto libre escrito por un menor, email ni fecha de nacimiento).

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Propósito humano y bienestar emocional).
- `12_Desarrollo_Taller_Ideas_Sugerencias_Infantil.md` (modelo `user_suggestions`, categorías `new_idea`/`bug`/`improvement`/`confusion`/`praise`, emociones como `blocker`, `SuggestionService` y rutas `/merengue/suggestions/{id}`).
- `html/.htaccess` y `html/index.php` (atención a `RewriteCond %{REQUEST_FILENAME} !-d` y al registro de rutas y dependencias).
- `html/sw.js` y `html/manifest.webmanifest` (para no interferir con la PWA de jugadores).
- `html/smw_core/config/config.example.php` (bloques `admin`, `mail`, `rate_limits` y `security.csp`).
- `html/smw_core/app/Security/SecurityHeaders.php`, `SessionManager.php` y `Csrf.php`.
- `html/smw_core/app/Services/AdminAuthService.php`, `AdminAccountModerationService.php`, `AdminUserManagementService.php`, `AuthService.php`, `SocialService.php`, `RateLimiter.php`, `AuditLogger.php`, `Mailer.php` y `SuggestionService.php` (si el prompt `12` ya está implementado).
- `html/smw_core/app/Controllers/AdminAuthController.php`, `AdminUsersController.php`, `AuthController.php`, `FriendshipController.php` y `SuggestionController.php` / `AdminSuggestionsController.php` (si existen).
- `html/smw_core/views/layouts/admin.php`, `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- `html/smw_core/database/migrations/` (en especial `007_admin_panel_and_user_analytics.sql`, `008_replace_age_with_birth_date.sql` y cualquier migración posterior como `009_user_suggestions.sql` para confirmar el número correlativo siguiente).
- `html/smw_core/docs/ADMIN.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js, sin WebSockets ni librerías externas de terceros (nada de `minishlink/web-push` vía Composer ni servicios externos como Firebase/OneSignal).
- **CSP estricta (`script-src 'self'`, `worker-src 'self'`, `manifest-src 'self'`, `connect-src 'self'`):** prohibido usar `<script>` inline, `onclick="..."` o CDNs. Toda la lógica de UI y registro de Push debe vivir en archivos externos bajo `html/assets/js/` (p. ej. `html/assets/js/smw-admin-push.js` y `html/assets/js/smw-admin.js`).
- **NO crear carpeta física `html/merengue/`:** `html/.htaccess` usa `RewriteCond %{REQUEST_FILENAME} !-d`. Crear un directorio físico `html/merengue/` rompería el enrutamiento de `/merengue` en Apache. Tanto `/merengue/manifest.webmanifest` como `/merengue/sw.js` deben servirse a través del front-controller `html/index.php`.
- **Migración SQL compatible con phpMyAdmin y MySQL 8:** comprobar el último número correlativo en `html/smw_core/database/migrations/` y crear la siguiente migración idempotente (p. ej., `010_admin_notifications_and_push.sql` si ya existe `009_user_suggestions.sql`, o el siguiente número libre), usando InnoDB, `utf8mb4_unicode_ci`, `CREATE TABLE IF NOT EXISTS` y sin mezclar `CHECK` con columnas que tengan FK `CASCADE`.
- **Compatibilidad bidireccional con el prompt `12` (`Taller de Ideas`):**
  - Si `SuggestionService` ya existe en el proyecto, inyectar `AdminNotificationService` de forma opcional (`?AdminNotificationService $adminNotifications = null`) en `SuggestionService` (y cablearlo en `html/index.php`) para disparar la notificación al crearse una sugerencia.
  - Si el prompt `12` todavía no se ha ejecutado en el código, dejar implementado igualmente todo el soporte de categoría `ideas` y los métodos/plantillas de `suggestion_created` y `suggestion_urgent_bug` en `AdminNotificationService` (p. ej. `notifySuggestionCreated(...)`), documentando en `ADMIN.md` la llamada de 1 línea para conectarlo al aplicar `12`.
- **Tolerancia absoluta a fallos y baja latencia:** el envío de notificaciones (BD, Web Push o SMTP) **nunca** puede lanzar una excepción no capturada ni ralentizar o romper un registro, login, bloqueo o envío de una idea por un jugador. Todo disparo debe ir protegido con `try/catch (Throwable)`, logging controlado (sin PII ni texto libre) y timeouts estrictos en `cURL` (≤ 3 s).
- **Aislamiento total:** ningún visitante ni jugador autenticado puede ver, suscribirse ni consultar endpoints de notificaciones de `/merengue`. Todas las vistas y APIs protegidas deben devolver `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`.

---

### 3. MODELO DE DATOS (`010_admin_notifications_and_push.sql` o correlativo siguiente)

Crea la migración idempotente en `html/smw_core/database/migrations/` con estas 3 tablas:

1. **`admin_notifications`** (bandeja persistente por administrador):
   - `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
   - `admin_id BIGINT UNSIGNED NOT NULL` (FK -> `admins.id` `ON DELETE CASCADE`)
   - `event_type VARCHAR(64) NOT NULL` (`user_registered`, `user_email_verified`, `security_login_rate_limited`, `security_admin_login_failed`, `security_admin_login_blocked`, `admin_login_success`, `admin_bootstrap_completed`, `social_user_blocked`, `admin_account_suspended`, `admin_account_unsuspended`, `admin_account_deleted`, `suggestion_created`, `suggestion_urgent_bug`)
   - `category ENUM('accounts', 'security', 'moderation', 'ideas') NOT NULL`
   - `severity ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info'`
   - `title VARCHAR(160) NOT NULL`
   - `body VARCHAR(500) NOT NULL` *(solo resumen estructurado; **nunca** guardar texto libre de sugerencias ni contraseñas/tokens)*
   - `action_url VARCHAR(255) NOT NULL DEFAULT '/merengue/notifications'` (siempre ruta interna `/merengue/...`)
   - `payload_json TEXT NULL` (JSON estructurado sin contraseñas, tokens, PII ni texto libre de ideas)
   - `dedupe_key VARCHAR(120) NULL` (para evitar duplicados en ventanas cortas)
   - `is_read TINYINT(1) NOT NULL DEFAULT 0`
   - `read_at DATETIME NULL DEFAULT NULL`
   - `push_status ENUM('skipped', 'sent', 'failed') NOT NULL DEFAULT 'skipped'`
   - `email_status ENUM('skipped', 'sent', 'failed') NOT NULL DEFAULT 'skipped'`
   - `created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
   - Índices: `idx_adm_notif_inbox (admin_id, is_read, created_at, id)`, `idx_adm_notif_cat (admin_id, category, created_at)`, `idx_adm_notif_dedupe (admin_id, dedupe_key, created_at)`.

2. **`admin_push_subscriptions`** (múltiples dispositivos por administrador):
   - `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
   - `admin_id BIGINT UNSIGNED NOT NULL` (FK -> `admins.id` `ON DELETE CASCADE`)
   - `endpoint VARCHAR(512) NOT NULL`
   - `endpoint_hash CHAR(64) NOT NULL` (`SHA-256` del endpoint)
   - `p256dh_key VARCHAR(255) NOT NULL`
   - `auth_secret VARCHAR(255) NOT NULL`
   - `content_encoding VARCHAR(32) NOT NULL DEFAULT 'aes128gcm'`
   - `device_label VARCHAR(120) NOT NULL DEFAULT 'Dispositivo'` (ej. derivado de UA o etiqueta corta editable)
   - `user_agent VARCHAR(255) NULL DEFAULT NULL`
   - `is_active TINYINT(1) NOT NULL DEFAULT 1`
   - `fail_count TINYINT UNSIGNED NOT NULL DEFAULT 0`
   - `last_success_at DATETIME NULL DEFAULT NULL`
   - `last_error_at DATETIME NULL DEFAULT NULL`
   - `last_error_code SMALLINT UNSIGNED NULL DEFAULT NULL`
   - `created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
   - `updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`
   - `UNIQUE KEY uq_adm_push_admin_endpoint (admin_id, endpoint_hash)`
   - `KEY idx_adm_push_active (admin_id, is_active)`

3. **`admin_notification_preferences`** (preferencias por administrador):
   - `admin_id BIGINT UNSIGNED PRIMARY KEY` (FK -> `admins.id` `ON DELETE CASCADE`)
   - `push_privacy_mode ENUM('discreet', 'summary') NOT NULL DEFAULT 'discreet'`
   - `push_accounts TINYINT(1) NOT NULL DEFAULT 1`
   - `push_security TINYINT(1) NOT NULL DEFAULT 1`
   - `push_moderation TINYINT(1) NOT NULL DEFAULT 1`
   - `push_ideas TINYINT(1) NOT NULL DEFAULT 1`
   - `email_critical_enabled TINYINT(1) NOT NULL DEFAULT 1`
   - `email_fallback_enabled TINYINT(1) NOT NULL DEFAULT 1`
   - `updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`

*(Si la migración aún no se ha aplicado en BD, el servicio debe detectarlo limpiamente con `isSchemaReady()` y degradar sin romper `/merengue`, `/ideas` ni las rutas públicas.)*

---

### 4. CATÁLOGO DE EVENTOS Y ANTI-SPAM

Conecta `AdminNotificationService::notifyAdmins(...)` en los puntos reales de los servicios/controladores existentes para los tres bloques acordados:

#### 4.1. Cuentas (`category = 'accounts'`)
1. **`user_registered`** (`severity = 'info'`): al completarse un nuevo registro en `AuthService::register()`. `action_url` -> `/merengue/users/{id}`.
2. **`user_email_verified`** (`severity = 'info'`): cuando un jugador verifica su correo en `AuthService::verifyEmail()`. `action_url` -> `/merengue/users/{id}`.

#### 4.2. Seguridad y moderación (`category = 'security'` o `'moderation'`)
3. **`security_login_rate_limited`** (`security`, `warning`): cuando un intento de login/registro de jugadores dispara bloqueo por `RateLimiter` (`login` o `register`). Deduplicar con `dedupe_key` por `(event_type + ip_hash)` en ventana de 10 minutos para evitar tormentas.
4. **`security_admin_login_failed`** (`security`, `warning` / `critical` tras ≥ 3 fallos): intentos fallidos en `/merengue/login` (en `AdminAuthService` / `AdminAuthController`). Deduplicar cada 5 minutos por `(ip_hash + email_normalized)` o escalar a `critical` al dispararse `admin_login` rate-limit (`security_admin_login_blocked`).
5. **`admin_login_success`** (`security`, `info`) y **`admin_bootstrap_completed`** (`security`, `critical`): cuando se inicia sesión en `/merengue` o se completa el bootstrap inicial.
6. **`social_user_blocked`** (`moderation`, `warning`): cuando un jugador bloquea a otro jugador en `SocialService::blockUser()` (útil para detectar conflictos entre menores de forma temprana). `action_url` -> `/merengue/users/{blockedUserId}`.
7. **`admin_account_suspended`**, **`admin_account_unsuspended`** y **`admin_account_deleted`** (`moderation`, `warning`/`critical`): al ejecutarse moderación desde `AdminAccountModerationService` o `AdminUserManagementService`.

#### 4.3. Taller de Ideas (`category = 'ideas'`, integración con el prompt `12`)
8. **`suggestion_created`** (`ideas`, severidad según categoría):
   - Disparado exclusivamente cuando un jugador **crea una nueva sugerencia** en `/ideas` (`SuggestionService`).
   - **Severidad:**
     - `info` para `new_idea`, `improvement` y `praise`.
     - `warning` para `bug` no bloqueante (`annoying`/`minor`) y `confusion`.
   - `action_url` -> `/merengue/suggestions/{suggestionId}`.
   - Genera entrada en bandeja + **Web Push** si el admin tiene `push_ideas = 1` (y respaldo Email en caso de `warning` sin Push activo/fallido si `email_fallback_enabled = 1`).
9. **`suggestion_urgent_bug`** (`ideas`, `severity = 'critical'`):
   - Disparado cuando la nueva sugerencia del jugador tiene **`category = 'bug'` y `feeling_code = 'blocker'`** (*«No pude seguir jugando»*).
   - `action_url` -> `/merengue/suggestions/{suggestionId}`.
   - Al ser **`critical`**:
     - Envía Web Push con cabecera `Urgency: high` (si `push_ideas = 1`).
     - Activa automáticamente el **respaldo por Email SMTP** (si `email_critical_enabled = 1`).
10. **Exclusión explícita:** **NO** generar notificaciones al super-admin cuando un administrador actualiza estado o responde una idea (`admin_suggestion_updated`); en ese caso solo se avisa al jugador a través del `NotificationService` existente.

**Reglas obligatorias anti-spam:**
- Deduplicación por `dedupe_key` antes de insertar en `admin_notifications`:
  - Cuentas: 60 s.
  - Seguridad repetitiva: 300–600 s por `(event_type + ip_hash/target)`.
  - Ideas: `dedupe_key = 'suggestion:' . $suggestionId` (cada sugerencia creada genera una única alerta; el origen ya está limitado por `suggestion_cooldown` y `suggestion_create` de `RateLimiter`).
- Cooldown específico para correo SMTP: nunca enviar más de 1 email cada 10 minutos para el mismo `(admin_id, event_type)` en alertas repetitivas de seguridad (evitar inundación en fuerza bruta).

---

### 5. PRIVACIDAD EN PANTALLA BLOQUEADA Y EMAIL (MODO DISCRETO POR DEFECTO + CERO TEXTO LIBRE)

Dado que Super Marta World protege a menores (`0_fase.md` §19 y §29, y `12_Desarrollo_Taller_Ideas_Sugerencias_Infantil.md` §2), un menor podría escribir datos personales involuntariamente en `prompt_primary`/`prompt_secondary` pese al aviso en `/ideas`. Por ello se aplican estas reglas **no negociables**:

1. **Modo `discreet` en Web Push (OBLIGATORIO POR DEFECTO):**
   - El payload Push **NO** incluye `nickname`, `player_id`, `email`, IP, nombres ni texto libre.
   - Solo envía mensajes genéricos según categoría/evento:
     - Cuentas: `Merengue Admin` — `Nuevo registro de cuenta · Abre Merengue para revisar` / `Cuenta verificada · Abre Merengue`.
     - Seguridad/Moderación: `Merengue Admin` — `Alerta de seguridad en Super Marta World · Abre Merengue` / `Nuevo aviso de moderación · Abre Merengue`.
     - Taller de Ideas (normal): `Merengue Admin` — `Nueva idea en el Taller de Ideas · Abre Merengue para leerla`.
     - Taller de Ideas (`suggestion_urgent_bug`): `Merengue Admin` — `Fallo bloqueante reportado en Super Marta World · Abre Merengue`.
2. **Modo `summary` en Web Push (configurable por el admin en `/merengue/notifications`):**
   - Para cuentas/seguridad/moderación: incluye resumen breve con `nickname` y/o `player_id` (ej. `Nuevo registro: @Marta (SMW-XXXXXX)`), pero **PROHIBIDO** incluir `email`, `birth_date`, contraseñas, tokens o IPs completas.
   - Para **Taller de Ideas**: incluye **exclusivamente metadatos estructurados** — **categoría + lugar (+ sublugar si aplica) + emoción/impacto + `nickname`** (ej. `Fallo bloqueante en Hotel Hard Rock (Ping-Pong) · por @Marta` o `Nueva idea para Mapa de Tenerife · por @Marta`).
   - **PROHIBICIÓN ABSOLUTA:** **NUNCA** incluir `prompt_primary`, `prompt_secondary` ni ningún extracto del texto libre escrito por el jugador en:
     - el payload Web Push (ni en modo `discreet` ni en modo `summary`),
     - el cuerpo ni el asunto del Email SMTP,
     - `admin_notifications.body` ni `admin_notifications.payload_json`,
     - los archivos de log (`storage/logs/*.log`).
   - El texto redactado por el menor se consulta **exclusivamente dentro de `/merengue/suggestions/{id}`** tras iniciar sesión como administrador.
3. **En Email SMTP:** incluir únicamente metadatos estructurados (categoría, lugar, emoción/impacto, `nickname`/`player_id` cuando aplique) y el enlace directo `https://www.super-marta-world.com/merengue/...` (p. ej. `/merengue/suggestions/{id}` para fallos bloqueantes).

---

### 6. WEB PUSH NATIVO EN PHP 8.4/8.5 PURO (SIN COMPOSER)

Implementa el envío Web Push estándar en `html/smw_core/app/Services/AdminWebPushClient.php` (y utilidades criptográficas necesarias bajo `smw_core/app/Security/`):

1. **Configuración en `config.example.php` (bloque `admin_push`):**
   - `enabled`: `false` por defecto (se activa en `config.local.php` cuando existan las claves VAPID).
   - `vapid_subject`: `'mailto:admin@super-marta-world.com'` (o `https://www.super-marta-world.com`).
   - `vapid_public_key`: cadena Base64URL de la clave pública P-256 descomprimida (65 bytes -> 87 chars Base64URL).
   - `vapid_private_key`: cadena Base64URL del escalar privado P-256 (32 bytes) o ruta/PEM protegido.
   - `timeout_seconds`: `3` (connect timeout `2`).
   - `ttl_seconds`: `86400`.
2. **Script CLI generador de claves (`html/smw_core/scripts/generate_vapid_keys.php`):**
   - Script PHP nativo (usando `openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC])`) que genera el par VAPID P-256 en formato Base64URL listo para pegar en `config.local.php`, y valida que `openssl` + `curl` están disponibles.
   - Actualizar también `html/smw_core/scripts/check_env.php` para informar si `cURL` y `admin_push` están configurados.
3. **Firma VAPID (`ES256`, RFC 8292):**
   - Construir JWT con `{"typ":"JWT","alg":"ES256"}` y `{"aud":"<scheme://host>","exp":<now+43200>,"sub":"<vapid_subject>"}`.
   - Firmar con `openssl_sign(..., OPENSSL_ALGO_SHA256)` y convertir la firma ASN.1 DER al formato raw IEEE P1363 `R || S` (64 bytes exactos) + Base64URL sin padding.
4. **Cifrado de payload (`aes128gcm`, RFC 8291):**
   - Validar el `endpoint` antes de enviar: debe ser `https://` y pertenecer a un host público válido (protección anti-SSRF: rechazar IPs privadas/loopback/link-local y esquemas no HTTPS).
   - Generar par efímero P-256 (`as_public` 65 bytes + `as_private`) y `salt` aleatorio de 16 bytes.
   - Calcular secreto compartido ECDH con `openssl_pkey_derive()`.
   - Derivar `PRK_key`, `IKM`, `PRK`, `CEK` (16 bytes) y `NONCE` (12 bytes) con `hash_hkdf('sha256', ...)` conforme a RFC 8291 §3.3–3.4 (`"WebPush: info\x00" || ua_public || as_public`, `"Content-Encoding: aes128gcm\x00"`, `"Content-Encoding: nonce\x00"`).
   - Cifrar el JSON del payload + byte delimitador `0x02` con `openssl_encrypt(..., 'aes-128-gcm', ..., OPENSSL_RAW_DATA, $nonce, $tag, '', 16)` y anteponer la cabecera binaria de 86 bytes (`salt[16] || pack('N', 4096) || chr(65) || as_public[65]`).
5. **Envío HTTP por `cURL` (con `curl_multi` si hay varios dispositivos):**
   - Cabeceras: `Authorization: vapid t=<jwt>, k=<publicKey>`, `TTL: <ttl>`, `Urgency: high|normal` (`high` para `severity === 'critical'`, incluyendo `suggestion_urgent_bug`), `Content-Encoding: aes128gcm`, `Content-Type: application/octet-stream`.
   - **Limpieza automática de suscripciones:**
     - HTTP `200`, `201`, `202`: marcar `fail_count = 0`, `last_success_at = UTC_TIMESTAMP()`.
     - HTTP `404` o `410`: marcar inmediatamente `is_active = 0`, guardar `last_error_code` y `last_error_at`.
     - Otros errores (5xx, timeout, 429): incrementar `fail_count`; si alcanza `5`, marcar `is_active = 0`.
6. **Respaldo por Email SMTP (`Mailer.php`):**
   - En `AdminNotificationService`, añadir soporte de envío a `admins.email` reutilizando `Mailer`:
     - Si `severity === 'critical'` (incluyendo `suggestion_urgent_bug` y alertas críticas de seguridad) y `email_critical_enabled === 1` -> enviar correo administrativo (respetando cooldown anti-spam).
     - Si `severity` es `warning` o `critical`, `email_fallback_enabled === 1`, y el admin no tiene suscripciones Push activas o fallaron todas -> enviar correo de respaldo.

---

### 7. PWA INDEPENDIENTE PARA `/merengue` («MERENGUE ADMIN»)

Construye la experiencia PWA propia del panel de administración totalmente aislada de la PWA del juego:

1. **Manifest dedicado (`GET /merengue/manifest.webmanifest` vía `index.php`):**
   - Responder `200 OK` (sin exigir login, sin datos sensibles) con `Content-Type: application/manifest+json; charset=UTF-8`, `Cache-Control: public, max-age=3600` y `X-Robots-Tag: noindex, nofollow`.
   - Contenido JSON:
     - `id`: `"/merengue/"`
     - `name`: `"Merengue Admin · Super Marta World"`
     - `short_name`: `"Merengue"`
     - `description`: `"Panel de administración y alertas de Super Marta World."`
     - `lang`: `"es"`, `dir`: `"ltr"`
     - `start_url`: `"/merengue/users?source=pwa"`
     - `scope`: `"/merengue/"`
     - `display`: `"standalone"`
     - `theme_color` y `background_color` coherentes con la paleta oscura/sobria de `smw-admin.css`.
     - Iconos propios bajo `html/assets/icons/admin/` (`icon-192.png`, `icon-512.png`, `icon-maskable-192.png`, `icon-maskable-512.png`, `apple-touch-icon-180.png`, `badge-96.png`) visualmente diferenciados del icono de jugadores (ej. gorro Merengue sobre fondo sobrio/escudo admin) generados como PNG estáticos listos para SFTP.
2. **Service Worker dedicado (`GET /merengue/sw.js` vía `index.php`):**
   - Responder `200 OK` (sin exigir login, código genérico sin secretos) con `Content-Type: application/javascript; charset=UTF-8`, `Cache-Control: no-store, no-cache, must-revalidate`, `Service-Worker-Allowed: /merengue/` y `X-Robots-Tag: noindex, nofollow`.
   - **Regla de seguridad no negociable:** **NUNCA** cachear respuestas HTML, JSON ni rutas de `/merengue/*` (no interceptar `fetch` o dejarlo pasar siempre a red).
   - **Eventos implementados en `/merengue/sw.js`:**
     - `install` (`self.skipWaiting()`) y `activate` (`self.clients.claim()`).
     - `push`: parsear el JSON recibido (con fallback seguro `{ title: 'Merengue Admin', body: 'Tienes una nueva alerta en Super Marta World.', url: '/merengue/notifications' }`), mostrar `self.registration.showNotification(...)` con `icon`, `badge`, `tag`, `renotify`, `data: { url }` y actualizar `navigator.setAppBadge(unreadCount)` si el navegador lo soporta.
     - `notificationclick`: cerrar la notificación, validar que `url` empieza estrictamente por `/merengue/`, enfocar una ventana abierta de `/merengue` navegando a esa ruta (p. ej. `/merengue/suggestions/{id}` o `/merengue/users/{id}`) o abrirla con `clients.openWindow(url)`.
3. **Integración en `html/smw_core/views/layouts/admin.php` y `html/assets/css/smw-admin.css`:**
   - Añadir en `<head>`: `<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">`, `<link rel="manifest" href="/merengue/manifest.webmanifest">`, `<meta name="theme-color" ...>`, `<meta name="mobile-web-app-capable" content="yes">`, `<meta name="apple-mobile-web-app-capable" content="yes">`, `<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">`, `<meta name="apple-mobile-web-app-title" content="Merengue">`, `<link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/admin/apple-touch-icon-180.png">`.
   - Soportar `env(safe-area-inset-*)` y modo `standalone` en `smw-admin.css`.
   - Cargar `html/assets/js/smw-admin-push.js` con `defer`.
   - En la barra superior (`adm-nav`): convivir limpiamente con `Usuarios y analítica` y `Buzón de ideas` (del prompt `12`), añadiendo enlace **Alertas** (`/merengue/notifications`, `$activeNav === 'notifications'`) con badge numérico en tiempo real de no leídas (actualizado al cargar la página y mediante polling ligero opcional solo con pestaña visible cada 60 s).

---

### 8. INTERFAZ Y RUTAS DE `/merengue/notifications`

Implementa `AdminNotificationController` y las vistas en `html/smw_core/views/admin/notifications.php`:

1. **Rutas HTML protegidas (solo admin autenticado):**
   - `GET /merengue/notifications`: vista principal con:
     - **Bandeja de alertas:** filtros por categoría (`Todas`, `Cuentas`, `Seguridad`, `Moderación`, `Ideas`), estado (`No leídas` / `Todas`), botón «Marcar todas como leídas», marcado individual por fila y enlace directo a `action_url` (ej. `/merengue/suggestions/{id}` o `/merengue/users/{id}`).
     - **Panel de Push y PWA de este dispositivo:**
       - Estado claro del soporte (`Instalada como PWA` / `Navegador`, estado del permiso de notificaciones, estado de suscripción Push de este dispositivo).
       - Botón «Instalar app Merengue» si `beforeinstallprompt` está disponible, y guía visual específica para **iOS/iPadOS** cuando no está en modo `standalone` (*«En iPhone/iPad, pulsa Compartir → Añadir a pantalla de inicio y abre Merengue desde el icono para activar las notificaciones Push»*).
       - Botón **Activar / Desactivar Push en este dispositivo** y botón **Enviar notificación de prueba** (verifica de extremo a extremo VAPID + cifrado + SW + notificación del SO).
       - Listado de **dispositivos suscritos** de la cuenta admin con fecha de último envío exitoso, estado y botón para revocar/eliminar cada dispositivo.
     - **Preferencias del super-admin (formulario POST + CSRF):**
       - Selector de privacidad Push: **Modo discreto (Recomendado)** vs. **Modo resumen (solo metadatos estructurados, nunca texto libre ni datos sensibles)**.
       - Interruptores Push por categoría: `Cuentas`, `Seguridad`, `Moderación`, `Taller de Ideas`.
       - Interruptores Email SMTP: `Enviar correo en alertas críticas (seguridad y fallos bloqueantes)` y `Usar correo como respaldo si no hay Push activo o falla`.
2. **Rutas POST / API protegidas (admin autenticado + CSRF + `RateLimiter` dedicado):**
   - `POST /merengue/notifications/read` (marcar una o todas como leídas).
   - `POST /merengue/notifications/preferences` (guardar preferencias).
   - `GET /merengue/api/notifications/unread-count` (JSON `{ ok, unread_count }`, sin caché).
   - `POST /merengue/api/push/subscribe` (registrar/actualizar suscripción del navegador actual + etiqueta del dispositivo).
   - `POST /merengue/api/push/unsubscribe` (desactivar/eliminar suscripción actual o por `id` propiedad del admin).
   - `POST /merengue/api/push/test` (rate-limited, dispara un Push de prueba al dispositivo/cuenta actual y devuelve diagnóstico claro HTTP/error si falla).
3. **Auditoría:** registrar en `audit_logs` (con `actor_admin_id`) cambios de preferencias, alta/baja de dispositivos Push y pruebas manuales.

---

### 9. ENTREGABLES, DOCUMENTACIÓN Y VERIFICACIÓN

1. **Código limpio y modular** siguiendo exactamente los patrones de `SMW\Core`, `SMW\Security`, `SMW\Services` y `SMW\Controllers`.
2. **Migración SQL** (`010_admin_notifications_and_push.sql`, o correlativo libre siguiente) probada e idempotente.
3. **Iconos estáticos PWA** para Merengue Admin en `html/assets/icons/admin/` listos para subir por SFTP.
4. **Script CLI** `html/smw_core/scripts/generate_vapid_keys.php` + actualización de `check_env.php` y `config.example.php`.
5. **Documentación actualizada** en `html/smw_core/docs/ADMIN.md` explicando:
   - Cómo generar y pegar las claves VAPID en `config.local.php`.
   - Cómo importar la migración en phpMyAdmin.
   - Cómo instalar «Merengue Admin» como PWA en Android, escritorio e iOS 16.4+ y activar las Push.
   - Qué datos se envían en cada modo (`discreet` vs `summary`) y la garantía de no exposición del texto libre del Taller de Ideas fuera de `/merengue/suggestions/{id}`.
6. **Pruebas y verificación obligatorias antes de concluir:**
   - `php -l` en todos los archivos PHP nuevos y modificados.
   - Verificación unitaria en PHP CLI del ciclo completo de firma VAPID `ES256` + cifrado `aes128gcm` (RFC 8291), validación anti-SSRF de endpoints, deduplicación y modos de privacidad (`discreet` vs `summary`).
   - Verificación específica de los eventos del Taller de Ideas (`suggestion_created` y `suggestion_urgent_bug`): comprobar que `bug` + `blocker` sube a `critical` (Push `Urgency: high` + Email crítico), que enlaza a `/merengue/suggestions/{id}`, que `admin_suggestion_updated` no notifica a admins, y que el texto libre (`prompt_primary`/`prompt_secondary`) **nunca** aparece en `admin_notifications`, payload Push, Email ni logs.
   - Comprobación de que `/merengue/manifest.webmanifest` y `/merengue/sw.js` no colisionan con `html/.htaccess` ni con `html/sw.js`, y que ninguna vista ni API administrativa exige scripts inline ni viola la CSP.
