# SUPER MARTA WORLD — PROMPT DE DESARROLLO · REGISTRO DE DISPOSITIVOS, SO, RESOLUCIÓN E HISTORIAL DE CONEXIONES EN `/merengue`

## Telemetría ligera en app/PWA, detección de dispositivo/SO/resolución, historial de sesiones por usuario con tiempo real de uso e IP, analítica global en `/merengue` y retención respetuosa con menores

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8, experto en telemetría web/PWA ligera en JavaScript vanilla y especialista en seguridad web y privacidad de menores**.

En **Super Marta World**, la fase 7 (`07_Desarrollo_Panel_Admin_Analitica_Usuarios.md`) introdujo `users.last_seen_at`, `users.total_play_seconds` y heartbeats dentro de minijuegos (`game_sessions`). Sin embargo, actualmente **no existe visibilidad** sobre:

- Desde qué **dispositivo**, **sistema operativo**, **navegador**, **resolución de pantalla/viewport** y **modo (PWA instalada vs. navegador web)** se conectan los jugadores.
- El **historial detallado de conexiones** de cada usuario (fecha, hora de inicio/fin, **tiempo real de uso activo** en la app/PWA, dispositivo utilizado y dirección **IP**).
- La **distribución global de dispositivos, sistemas operativos y resoluciones** en `/merengue` (fundamental para optimizar la interfaz y los minijuegos en los dispositivos reales de los jugadores) ni el filtrado de conexiones por **IP** o dispositivo.

Vamos a implementar un módulo completo, ligero, seguro y compatible con la arquitectura actual que cubra todo el ciclo: captura de datos técnicos + medición real del tiempo de uso por sesión de visita + historial por usuario + vista global con gráficos SVG vanilla en `/merengue` + política de retención de IPs configurable.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Propósito humano y bienestar emocional).
- `html/index.php` (inyección de dependencias y registro de rutas `/api/v1/*` y `/merengue/*`).
- `html/sw.js` (exclusiones de caché y `CACHE_NAME`).
- `html/smw_core/config/config.example.php` (`rate_limits`, `admin`, `security`).
- `html/smw_core/app/Core/Request.php` (extracción actual de IP y cabeceras HTTP).
- `html/smw_core/app/Security/SecurityHeaders.php`, `AuthTokenService.php`, `Csrf.php` y `SessionManager.php`.
- `html/smw_core/app/Services/AuthService.php` (`setRequestContext()`, `currentUser()`, `login()`, `logout()`, `refreshSessionTokens()`, actualización de `last_seen_at`).
- `html/smw_core/app/Services/GameSessionService.php` y `html/smw_core/app/Controllers/GameApiController.php` (patrón de heartbeats validados en servidor, CSRF JSON y rate limiting).
- `html/smw_core/app/Services/AdminAnalyticsService.php`, `AdminAccountModerationService.php` y `AuditLogger.php`.
- `html/smw_core/app/Controllers/AdminUsersController.php` (`ADMIN_HEADERS`, pestañas de ficha, paginación, `renderAdmin()`).
- `html/smw_core/views/layouts/main.php` y `html/smw_core/views/layouts/admin.php`.
- `html/smw_core/views/admin/users_index.php` y `html/smw_core/views/admin/user_detail.php`.
- `html/assets/js/smw-base.js`, `html/assets/js/smw-game-host.js`, `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- `html/smw_core/database/migrations/005_persistent_auth_tokens.sql`, `007_admin_panel_and_user_analytics.sql` y `011_admin_mission_unlocks.sql`.
- `html/smw_core/docs/ADMIN.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js, sin WebSockets ni librerías externas (nada de `ua-parser-js`, `Mobile-Detect`, Chart.js, D3 ni CDNs). Toda la detección de dispositivo/SO, el cliente de telemetría y las gráficas del panel deben implementarse en **PHP puro + JavaScript vanilla + SVG/CSS propio**.
- **CSP estricta (`script-src 'self'`):** está **prohibido** usar `<script>` inline, atributos `onclick="..."` / `onchange="..."` o recursos externos. Todo el JS nuevo debe ir en archivos propios bajo `html/assets/js/`.
- **SQL compatible con phpMyAdmin y MySQL 8:** la migración irá en `html/smw_core/database/migrations/014_user_connections_and_devices.sql`, será **100% idempotente** (`CREATE TABLE IF NOT EXISTS` y comprobación `INFORMATION_SCHEMA` para `ALTER TABLE`) y respetará la regla de MySQL 8 de **no combinar `CHECK` con claves foráneas `CASCADE`** en la misma columna.
- **Degradación segura ante migración pendiente:** si `user_connections` (o las columnas nuevas de `users`) aún no existen en BD, la app de jugadores (login, navegación, minijuegos, heartbeat) y el resto del panel `/merengue` **nunca** deben devolver error 500; el endpoint de telemetría responderá de forma controlada sin romper la UI, y las vistas nuevas de `/merengue` mostrarán un aviso claro indicando importar `014_user_connections_and_devices.sql` en phpMyAdmin.
- **Service Worker (`html/sw.js`):**
  - Mantener `/api/*`, `/merengue` y `/merengue/*` estrictamente excluidos de caché en `isExcludedPath()`.
  - Incluir el nuevo script público `/assets/js/smw-telemetry.js` en `PRECACHE_URLS` e incrementar `CACHE_NAME` (ej. de `smw-static-v8` a `smw-static-v9`).
- **Aislamiento y cabeceras en `/merengue*`:** todas las rutas nuevas de administración deben validar sesión activa de administrador (`$_SESSION['_smw_admin']`), exigir CSRF en POST y enviar `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`.

---

### 3. ANÁLISIS DE DOMINIO: QUÉ ES UNA CONEXIÓN Y CÓMO SE MIDE EL TIEMPO DE USO

#### 3.1. Separación limpia entre tiempo de app/conexión y tiempo de minijuegos
- **Tiempo de uso de la conexión (`user_connections.active_seconds` y `users.total_app_seconds`):** mide el tiempo activo real del jugador con la app/PWA visible en primer plano en **cualquier pantalla autenticada** (mapas, misiones, minijuegos, perfil, amigos, invitaciones, taller de ideas).
- **Tiempo de juego en minijuegos (`game_sessions.active_seconds` y `users.total_play_seconds`):** **no se modifica ni se sustituye**; ambos indicadores coexisten y se muestran claramente diferenciados en `/merengue` (*Tiempo en app/PWA* vs. *Tiempo en minijuegos*).

#### 3.2. Ciclo de vida de una conexión (sesión de visita)
Como Super Marta World utiliza cookies persistentes (`SMW_ACCESS` / `SMW_REFRESH`), los jugadores no introducen su contraseña cada día. Por ello, una fila de `user_connections` representa una **sesión de visita continua**, regida por estas reglas exactas:

1. **Apertura de nueva conexión:** se crea un nuevo registro en `user_connections` cuando ocurre cualquiera de estos casos para un usuario autenticado:
   - **Login explícito** (`AuthService::login()`) o **alta/activación** (`start_reason = 'login'` o `'register'`). Cierra la conexión previa vinculada a la misma sesión PHP (`end_reason = 'superseded'`).
   - **Ausencia de conexión activa** para la sesión actual al navegar o enviar el primer heartbeat (`start_reason = 'session_resume'`).
   - **Expiración por ventana de inactividad (`idle_timeout_minutes`, por defecto 30 min):** si la última conexión activa del usuario tiene `TIMESTAMPDIFF(SECOND, last_activity_at, UTC_TIMESTAMP()) > idle_timeout_seconds`, se cierra esa fila con `is_active = 0`, `ended_at = last_activity_at`, `end_reason = 'idle_timeout'` y se abre una nueva (`start_reason = 'idle_timeout'`).
   - **Cambio de dispositivo o de IP:** si cambia sustancialmente el dispositivo (`device_type`, `os_name`, `browser_name` o `display_mode`) o cambia la dirección **IP** respecto a la conexión activa actual, se cierra la anterior (`is_active = 0`, `ended_at = last_activity_at`, `end_reason = 'superseded'`) y se abre una nueva fila con `start_reason = 'device_change'` o `'ip_change'`.
2. **Actualizaciones dentro de la misma conexión (SIN crear nueva fila):**
   - Heartbeats periódicos dentro de la ventana de 30 min.
   - Rotación de pantalla (vertical ↔ horizontal) o redimensionado de ventana: actualiza `viewport_width`, `viewport_height` y `orientation` en la conexión activa (y rellena `screen_width`/`screen_height`/`device_pixel_ratio`/`resolution_bucket` si aún estaban `NULL` porque la fila nació en una petición HTTP antes de llegar la telemetría JS).
3. **Cierre explícito de conexión:**
   - En `AuthService::logout()`: marca la conexión activa de la sesión como `is_active = 0`, `ended_at = UTC_TIMESTAMP()`, `end_reason = 'logout'`.
   - En suspensión de cuenta o revocación de sesiones (`AdminAccountModerationService` / cambio o reset de contraseña): marca todas las conexiones activas del usuario con `is_active = 0`, `ended_at = UTC_TIMESTAMP()`, `end_reason = 'revoked'`.

---

### 4. MIGRACIÓN DE BASE DE DATOS (`014_user_connections_and_devices.sql`)

Crea `html/smw_core/database/migrations/014_user_connections_and_devices.sql` (idempotente, MySQL 8, InnoDB, `utf8mb4_unicode_ci`, `SET time_zone = '+00:00'`):

#### 4.1. Nueva tabla `user_connections`
Columnas obligatorias:
- `id` `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY`
- `user_id` `BIGINT UNSIGNED NOT NULL` — FK `fk_user_connections_user` a `users(id)` `ON DELETE CASCADE ON UPDATE CASCADE`
- `connection_token` `CHAR(32) NOT NULL` — `UNIQUE KEY uq_user_connections_token`
- `refresh_family_id` `CHAR(32) NULL DEFAULT NULL` — correlación lógica con `auth_refresh_tokens.family_id`
- `started_at` `DATETIME NOT NULL` — inicio UTC
- `last_activity_at` `DATETIME NOT NULL` — última actividad/heartbeat UTC
- `ended_at` `DATETIME NULL DEFAULT NULL` — cierre UTC (NULL mientras esté abierta)
- `active_seconds` `INT UNSIGNED NOT NULL DEFAULT 0` — tiempo activo validado en segundos
- `heartbeat_count` `INT UNSIGNED NOT NULL DEFAULT 0`
- `last_heartbeat_at` `DATETIME NULL DEFAULT NULL`
- `is_active` `TINYINT(1) NOT NULL DEFAULT 1`
- `start_reason` `ENUM('login', 'register', 'session_resume', 'device_change', 'ip_change', 'idle_timeout', 'heartbeat') NOT NULL DEFAULT 'session_resume'`
- `end_reason` `ENUM('active', 'logout', 'idle_timeout', 'superseded', 'revoked') NOT NULL DEFAULT 'active'`
- `device_type` `ENUM('mobile', 'tablet', 'desktop', 'bot', 'unknown') NOT NULL DEFAULT 'unknown'`
- `device_brand` `VARCHAR(64) NULL DEFAULT NULL`
- `device_model` `VARCHAR(80) NULL DEFAULT NULL`
- `os_name` `VARCHAR(64) NOT NULL DEFAULT 'Desconocido'`
- `os_version` `VARCHAR(32) NULL DEFAULT NULL`
- `browser_name` `VARCHAR(64) NOT NULL DEFAULT 'Desconocido'`
- `browser_version` `VARCHAR(32) NULL DEFAULT NULL`
- `device_label` `VARCHAR(140) NOT NULL DEFAULT 'Dispositivo desconocido'`
- `device_signature_hash` `CHAR(64) NULL DEFAULT NULL` — SHA-256 de firma técnica normalizada (`device_type|os_name|browser_name|resolution_bucket|display_mode`) para agrupar dispositivos recurrentes del mismo jugador sin tracking invasivo
- `screen_width` `SMALLINT UNSIGNED NULL DEFAULT NULL`
- `screen_height` `SMALLINT UNSIGNED NULL DEFAULT NULL`
- `viewport_width` `SMALLINT UNSIGNED NULL DEFAULT NULL`
- `viewport_height` `SMALLINT UNSIGNED NULL DEFAULT NULL`
- `device_pixel_ratio` `DECIMAL(4,2) NULL DEFAULT NULL`
- `orientation` `ENUM('portrait', 'landscape', 'unknown') NOT NULL DEFAULT 'unknown'`
- `display_mode` `ENUM('pwa_standalone', 'browser', 'fullscreen', 'minimal_ui', 'unknown') NOT NULL DEFAULT 'unknown'`
- `resolution_bucket` `VARCHAR(32) NULL DEFAULT NULL` — formato normalizado `WIDTHxHEIGHT` (ej. `390x844`, `1920x1080`)
- `ip_address` `VARCHAR(45) NULL DEFAULT NULL` — IPv4/IPv6 completa (solo visible en `/merengue`, se pone a `NULL` al anonimizar por retención)
- `ip_anonymized` `VARCHAR(45) NULL DEFAULT NULL` — versión enmascarada (`/24` en IPv4, `/48` en IPv6)
- `ip_anonymized_at` `DATETIME NULL DEFAULT NULL`
- `user_agent_hash` `CHAR(64) NULL DEFAULT NULL` — SHA-256 del User-Agent (siguiendo el estándar de `auth_refresh_tokens`)
- `created_at` `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
- `updated_at` `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`

Índices obligatorios en `user_connections`:
- `UNIQUE KEY uq_user_connections_token (connection_token)`
- `KEY idx_uc_user_started (user_id, started_at)`
- `KEY idx_uc_user_active (user_id, is_active, last_activity_at)`
- `KEY idx_uc_started_at (started_at)`
- `KEY idx_uc_ip_started (ip_address, started_at)`
- `KEY idx_uc_device_os_started (device_type, os_name, started_at)`
- `KEY idx_uc_resolution_started (resolution_bucket, started_at)`
- `KEY idx_uc_display_mode_started (display_mode, started_at)`
- `KEY idx_uc_retention (ip_anonymized_at, started_at)`

#### 4.2. Ampliación idempotente de `users` (caché de último dispositivo y tiempo total en app)
Usando el patrón seguro `INFORMATION_SCHEMA` de `007_admin_panel_and_user_analytics.sql`, añadir a `users`:
- `total_app_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0` (tiempo acumulado en toda la app/PWA)
- `last_device_type ENUM('mobile', 'tablet', 'desktop', 'bot', 'unknown') NULL DEFAULT NULL`
- `last_device_label VARCHAR(140) NULL DEFAULT NULL`
- `last_os_name VARCHAR(64) NULL DEFAULT NULL`
- `last_resolution VARCHAR(32) NULL DEFAULT NULL`
- `last_display_mode ENUM('pwa_standalone', 'browser', 'fullscreen', 'minimal_ui', 'unknown') NULL DEFAULT NULL`
- `last_ip_address VARCHAR(45) NULL DEFAULT NULL`

Añadir índices idempotentes en `users`:
- `KEY idx_users_last_device_type (last_device_type)`
- `KEY idx_users_last_ip_address (last_ip_address)`

---

### 5. CAPTURA TÉCNICA: DISPOSITIVO, SO, RESOLUCIÓN E IP

#### 5.1. Extracción segura de IP y soporte proxy/IPv6 (`html/smw_core/app/Core/Request.php`)
- Mantener `REMOTE_ADDR` como origen por defecto (seguro frente a *IP spoofing* en hosting compartido Arsys).
- Añadir método o resolución configurable en `Request` / `ConnectionTelemetryService` que soporte `security.trusted_proxies` (lista de IPs o rangos CIDR configurables en `config.local.php`, vacía por defecto):
  - **Solo si** `REMOTE_ADDR` pertenece a `security.trusted_proxies`, inspeccionar en orden `CF-Connecting-IP` y el cliente más externo no confiable de `X-Forwarded-For`, validando siempre con `filter_var($ip, FILTER_VALIDATE_IP)`.
  - Normalizar IPv4 e IPv6 mediante `inet_ntop(inet_pton($ip))` para consistencia de búsqueda y comparación.
  - Implementar utilidad estática `anonymizeIp(?string $ip): ?string`:
    - **IPv4:** poner el último octeto a `0` (`a.b.c.0`).
    - **IPv6:** conservar los primeros 48 bits y poner a cero los 80 bits restantes (`/48`).

#### 5.2. Parser propio de dispositivo, SO y navegador (`html/smw_core/app/Services/DeviceDetector.php`)
Crear servicio PHP puro sin dependencias externas que combine:
1. **Cabeceras HTTP User-Agent Client Hints** (`Sec-CH-UA`, `Sec-CH-UA-Mobile`, `Sec-CH-UA-Platform`, `Sec-CH-UA-Platform-Version`, `Sec-CH-UA-Model`, `Sec-CH-UA-Full-Version-List`).
   - En `html/smw_core/app/Security/SecurityHeaders.php`, cuando `$isHttps === true`, enviar `Accept-CH: Sec-CH-UA-Mobile, Sec-CH-UA-Platform, Sec-CH-UA-Platform-Version, Sec-CH-UA-Model` para que los navegadores Chromium modernos entreguen modelo y versión de SO/Windows 11 de forma precisa.
2. **Cabecera `User-Agent`** como fallback universal (Safari, iOS, iPadOS, Firefox).
3. **Señales complementarias del cliente JS** (en el payload del heartbeat):
   - `screen_width`, `screen_height`, `viewport_width`, `viewport_height`, `device_pixel_ratio`, `orientation`, `display_mode`.
   - `max_touch_points` y `ua_platform` / `ua_platform_version` / `ua_model` / `ua_mobile` (si `navigator.userAgentData` está disponible).
   - **Caso especial obligatorio — iPadOS moderno:** Safari en iPad reporta `Macintosh` en el User-Agent; si el UA indica `Macintosh` pero el cliente reporta `max_touch_points > 1`, clasificar correctamente como `device_type = 'tablet'`, `os_name = 'iPadOS'`, `device_brand = 'Apple'`, `device_model = 'iPad'`.
   - **Caso especial — Windows 10 vs. Windows 11:** si `Sec-CH-UA-Platform` es `Windows` y la versión mayor de `Sec-CH-UA-Platform-Version` es `>= 13`, identificar `os_version = '11'`; si `1..12`, `'10'`.
   - Construir `device_label` conciso y legible, por ejemplo: `Móvil · iOS 18.1 · Safari (PWA)` o `Escritorio · Windows 11 · Chrome`.
   - Construir `resolution_bucket` como `{screen_width}x{screen_height}` (ej. `390x844`) cuando ambos sean válidos, acotando siempre dimensiones en servidor (`200 <= screen <= 16384`, `100 <= viewport <= 16384`, `0.50 <= dpr <= 6.00`).

---

### 6. TELEMETRÍA EN CLIENTE Y API DE HEARTBEAT GLOBAL

#### 6.1. Endpoint `POST /api/v1/telemetry/heartbeat`
Registrar en `html/index.php` y crear `html/smw_core/app/Controllers/TelemetryApiController.php` + `html/smw_core/app/Services/ConnectionTelemetryService.php`:

- **Autenticación y seguridad:**
  - Exige usuario autenticado (`$auth->currentUser()`). Si no hay sesión, responde `401` JSON.
  - Valida CSRF mediante cabecera `X-CSRF-Token` o campo `_csrf_token` en el JSON (mismo patrón que `GameApiController`).
  - Aplica `RateLimiter` con perfil `telemetry_heartbeat` (ej. `120` peticiones / `600 s`, bloqueo `120 s`, clave `user:{id}`).
  - Responder `Cache-Control: no-store`.
- **Payload JSON aceptado (todo validado/sanitizado con whitelists y rangos estrictos):**
  ```json
  {
    "event": "init|heartbeat|flush",
    "delta_seconds": 60,
    "screen_width": 390,
    "screen_height": 844,
    "viewport_width": 390,
    "viewport_height": 745,
    "device_pixel_ratio": 3,
    "orientation": "portrait",
    "display_mode": "pwa_standalone",
    "max_touch_points": 5,
    "client_hints": {
      "platform": "Android",
      "platform_version": "14.0.0",
      "model": "Pixel 8",
      "mobile": true
    }
  }
  ```
- **Validación del tiempo de uso en servidor (anti-manipulación y anti-doble-conteo multi-pestaña):**
  - El servidor **nunca** suma directamente `delta_seconds` sin validar.
  - Calcula `$serverElapsed = max(0, nowUtc - COALESCE(last_heartbeat_at, started_at))`.
  - Si `event === 'init'`, abre/retoma la conexión (aplicando las reglas de §3.2) y actualiza dispositivo/resolución sin inflar el contador (`delta = 0`).
  - Si `event === 'heartbeat'` o `'flush'`, calcula:
    `addedSeconds = min(max(0, (int) delta_seconds), $serverElapsed, 75)` (tope máximo configurable ligeramente superior al intervalo de 60 s).
  - Actualiza atómicamente `user_connections` (`active_seconds = active_seconds + :add`, `last_activity_at = UTC_TIMESTAMP()`, `last_heartbeat_at = UTC_TIMESTAMP()`, `heartbeat_count = heartbeat_count + 1`) y `users` (`total_app_seconds = total_app_seconds + :add`, `last_seen_at = UTC_TIMESTAMP()`, `last_device_*`, `last_resolution`, `last_display_mode`, `last_ip_address`).
  - Gracias a usar el intervalo real desde `last_heartbeat_at` sobre la conexión activa del usuario, si el jugador abre 2 pestañas a la vez en el mismo dispositivo, **no se duplica el tiempo de uso**.
- **Integración con `AuthService`:**
  - En `AuthService::login()`, `AuthService::register()` (si inicia sesión), `AuthService::currentUser()` (con throttling ligero para no escribir en cada recurso si ya existe conexión activa reciente) y `AuthService::logout()`, notificar a `ConnectionTelemetryService` dentro de un bloque `try/catch` que nunca bloquee el acceso del jugador si la migración `014` aún no se ha aplicado.

#### 6.2. Cliente ligero `html/assets/js/smw-telemetry.js`
- En `html/smw_core/views/layouts/main.php`, **solo cuando `$isUserLoggedIn === true`**:
  - Incluir `<meta name="smw-csrf" content="<?= $e($csrf->token()) ?>">` (sin exponer nada en páginas públicas/anónimas si no hace falta) y `<script src="/assets/js/smw-telemetry.js" defer></script>`.
  - No cargar nunca en `views/layouts/admin.php` ni en páginas sin sesión.
- Comportamiento del script (JS vanilla puro, IIFE `'use strict'`, 0 dependencias):
  - Detecta `screen.width`, `screen.height`, `window.innerWidth`, `window.innerHeight`, `window.devicePixelRatio`, orientación (`portrait`/`landscape`), `navigator.maxTouchPoints`, modo PWA (`window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true`, `fullscreen`, `minimal-ui` o `browser`) y, si existe `navigator.userAgentData.getHighEntropyValues(['platform', 'platformVersion', 'model', 'mobile'])`, la lee de forma asíncrona con fallback silencioso.
  - Envía un evento `init` al arrancar la vista autenticada.
  - Lleva un acumulador de segundos visibles **solo mientras `document.visibilityState === 'visible'`**.
  - Cada **60 segundos** (configurable vía atributo `data-telemetry-interval` en `<body>`), envía `event: 'heartbeat'` con el `delta_seconds` real acumulado y reinicia el acumulador.
  - Escucha `visibilitychange` (al pasar a `hidden`, envía `event: 'flush'` con `fetch(..., { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken } })` si hay `>= 3 s` acumulados; al volver a `visible`, reanuda el reloj sin sumar el tiempo que estuvo en segundo plano).
  - Escucha `pagehide` para hacer un último `flush` con `keepalive: true`.
  - Escucha cambios de orientación (`resize` con debounce de 1 s / `orientationchange`) para refrescar los metadatos del siguiente pulso sin spamear el servidor.
  - **Anti-ruido multi-pestaña:** opcionalmente guarda marca temporal en `localStorage` (`smw_telemetry_last_ping_ms`) para evitar que varias pestañas disparen heartbeats simultáneos en el mismo segundo.
  - **Cero interferencias:** todos los errores de red / offline / 429 / 503 se silencian limpiamente y **jamás** interrumpen ni modifican `smw-game-host.js` ni los minijuegos en iframe.

---

### 7. PRIVACIDAD, CONFIGURACIÓN Y RETENCIÓN DE IPS SIN CRON

#### 7.1. Configuración en `html/smw_core/config/config.example.php`
Añadir:
- En `rate_limits`:
  - `'telemetry_heartbeat' => ['max_hits' => 120, 'window_seconds' => 600, 'block_seconds' => 120]`
  - `'admin_connections_action' => ['max_hits' => 20, 'window_seconds' => 600, 'block_seconds' => 300]`
- En `security`:
  - `'trusted_proxies' => []` (documentado con comentario claro: dejar vacío en Arsys directo; rellenar solo si hay Cloudflare/reverse proxy).
- Nuevo bloque `'telemetry'`:
  ```php
  'telemetry' => [
      'enabled' => true,
      'idle_timeout_minutes' => 30,
      'heartbeat_interval_seconds' => 60,
      'max_heartbeat_delta_seconds' => 75,
      // Días que se conserva la IP completa antes de anonimizarla automáticamente (0 = sin anonimización automática)
      'ip_retention_days' => 180,
      // Días tras los cuales purgar filas muy antiguas del historial (0 = conservar indefinidamente sin IP completa)
      'connection_retention_days' => 0,
  ],
  ```

#### 7.2. Retención oportunista sin Cron (adaptada a Arsys SFTP)
- Implementar en `ConnectionTelemetryService::runRetentionMaintenanceIfDue(bool $force = false): array`:
  - Como no existe Cron en Arsys, al entrar un administrador en `/merengue/connections` (o como máximo una vez cada 24 horas usando un archivo sello en `smw_core/storage/temporary/telemetry_retention.stamp`), ejecutar un lote acotado (`LIMIT 500` para que tarde milisegundos):
    1. Si `ip_retention_days > 0`: para filas con `ip_address IS NOT NULL`, `ip_anonymized_at IS NULL` y `started_at < UTC_TIMESTAMP() - INTERVAL :days DAY`, asegurar `ip_anonymized` poblada, poner `ip_address = NULL` y `ip_anonymized_at = UTC_TIMESTAMP()`.
    2. También limpiar `users.last_ip_address = NULL` si `last_seen_at` del usuario supera `ip_retention_days`.
    3. Si `connection_retention_days > 0`: eliminar filas con `started_at < UTC_TIMESTAMP() - INTERVAL :days DAY` en lotes de 500.
  - Ofrecer además un botón manual protegido por CSRF en `/merengue/connections` («Aplicar retención ahora») que audite el evento `admin_telemetry_retention_run` en `audit_logs` (solo conteos, **sin IPs ni PII**).
- **Regla estricta de privacidad:** ninguna ruta ni API de jugador (`/api/v1/*`, `/profile`, `/players/*`) puede exponer jamás `ip_address`, `ip_anonymized` ni el historial de conexiones.

---

### 8. PANEL DE ADMINISTRACIÓN `/merengue`: VISTAS, FILTROS Y GRÁFICOS

Crear `html/smw_core/app/Controllers/AdminConnectionsController.php` (o ampliar `AdminAnalyticsService` + crear `AdminConnectionAnalyticsService.php`) y registrar las nuevas rutas en `html/index.php`:

- `GET /merengue/connections` — Panel global de conexiones, dispositivos, SO y resoluciones.
- `POST /merengue/connections/retention` — Ejecución manual de retención de IPs/historial (CSRF + rate limit + PRG + flash).

#### 8.1. Navegación principal (`html/smw_core/views/layouts/admin.php`)
Añadir enlace en `.adm-nav`:
- `📱 Conexiones` (`/merengue/connections`, `$navActive === 'connections'`).

#### 8.2. Ficha de cada usuario (`/merengue/users/{id}`)
En `AdminUsersController::show()` y `html/smw_core/views/admin/user_detail.php`:
1. **En la pestaña 1 (`Resumen y actividad`):**
   - Añadir en `<dl class="adm-dl">`:
     - **Último dispositivo:** icono según tipo + `last_device_label` + resolución (`last_resolution`) + badge `PWA` / `Web`.
     - **Última IP registrada:** `<code>...</code>` (con enlace directo a `/merengue/connections?ip=...`) o «Anonimizada / Sin registros».
     - **Tiempo total en app/PWA:** formateado (`Xh Ym`) junto al tiempo de juego en minijuegos.
2. **Nueva pestaña en `<nav class="adm-tabs">`:** **`📱 Conexiones y dispositivos`** (`#tab-connections`), mostrando el contador total de conexiones registradas del usuario:
   - **Tarjetas resumen del jugador:** total de conexiones, tiempo total en app/PWA, duración media por conexión, n.º de dispositivos distintos y n.º de IPs distintas (últimos 30 días).
   - **Bloque «Dispositivos detectados del jugador»:** tarjetas compactas agrupadas por dispositivo/SO/resolución/modo PWA con n.º de conexiones, tiempo acumulado y última fecha de uso.
   - **Filtros específicos del historial del jugador** (en GET, preservando `#tab-connections` al enviar/paginar):
     - Fecha desde (`conn_from`) y fecha hasta (`conn_to`).
     - Tipo de dispositivo (`conn_device`: todos / mobile / tablet / desktop).
     - Modo (`conn_mode`: todos / pwa_standalone / browser).
     - Filtro por IP (`conn_ip`).
   - **Tabla paginada del historial de conexiones** (y versión tarjetas responsive en móvil), ordenada por `started_at DESC`, con columnas:
     1. **Fecha y hora (`Europe/Madrid`):** fecha exacta (`dd/mm/yyyy`), hora inicio → hora fin (o badge `🟢 Activa ahora` si `is_active = 1` y `last_activity_at` < 5 min) + motivo de inicio discreto (`Login`, `Retoma`, `Cambio IP`, etc.).
     2. **Tiempo de uso:** tiempo activo real (`active_seconds` formateado como `1 h 14 min`, `12 min`, `< 1 min`) + subtítulo con duración total de reloj (`started_at → last_activity_at`).
     3. **Dispositivo y SO:** icono (`📱` / `📲` / `💻`), tipo, marca/modelo si aplica, `os_name + os_version`, `browser_name + browser_version` y badge `PWA` / `Web`.
     4. **Resolución:** pantalla (`390×844`), viewport (`390×745`), densidad (`@3x`) y orientación (`Vertical` / `Horizontal`).
     5. **IP:** dirección IP completa en `<code>` con enlace clicable «Ver conexiones de esta IP» (`/merengue/connections?ip=...`), o `ip_anonymized` con badge `Anonimizada` si ya expiró la retención.

#### 8.3. Listado maestro de usuarios (`/merengue/users`)
En `AdminAnalyticsService::listUsers()` y `html/smw_core/views/admin/users_index.php`:
- Añadir columna (y bloque en tarjeta móvil) **Último dispositivo / IP**: muestra `last_device_label` (o tipo + SO + resolución) y debajo la última IP en tipografía discreta monoespaciada (clicable a `/merengue/connections?ip=...`).
- Ampliar la búsqueda/filtros de `/merengue/users`:
  - Permitir buscar también por **IP** (en el campo `q` si coincide con formato IP o campo dedicado) y añadir selector opcional de **Dispositivo** (`todos`, `mobile`, `tablet`, `desktop`).
  - Mantener la whitelist estricta en SQL para `ORDER BY` y `WHERE`.

#### 8.4. Vista global de conexiones y dispositivos (`/merengue/connections`)
Crear `html/smw_core/views/admin/connections_index.php`:
1. **Cabecera y selector de periodo:** `Últimos 7 días`, `Últimos 30 días`, `Últimos 90 días`, `Todo el historial`.
2. **KPIs globales del periodo:**
   - Conexiones totales y usuarios únicos conectados.
   - Tiempo total de uso en app/PWA y duración media por conexión.
   - Porcentaje de conexiones desde **PWA instalada** vs. navegador web.
   - Dispositivo y SO predominantes + IPs únicas.
3. **Gráficos analíticos en SVG/HTML vanilla propio (sin librerías externas, cumpliendo CSP):**
   - **Distribución por tipo de dispositivo** (`Móvil`, `Tablet`, `Escritorio`, `Otro`) con barras horizontales y porcentajes.
   - **Distribución por sistema operativo** (Top SO: `iOS`, `iPadOS`, `Android`, `Windows`, `macOS`, `Linux`, etc.).
   - **Top resoluciones de pantalla** (Top 10 `resolution_bucket`, indicando si son móvil/tablet/escritorio y % de uso, muy útil para adaptar los minijuegos).
   - **Modo de acceso:** PWA instalada (`standalone`) vs. Navegador web.
4. **Buscador y filtros del historial global:**
   - Usuario (`q`: nickname, `player_id` o email).
   - **Dirección IP** (`ip`: coincidencia exacta o por prefijo, ej. `83.42.`).
   - Rango de fechas (`from`, `to`).
   - Tipo de dispositivo (`device_type`), Sistema operativo (`os_name`) y Modo (`display_mode`).
   - Botón rápido para limpiar filtros.
5. **Tabla paginada global de conexiones** (25 / 50 / 100 por página):
   - Columnas: **Jugador** (avatar + enlace a `/merengue/users/{id}#tab-connections`), **Fecha y hora**, **Tiempo de uso**, **Dispositivo y SO**, **Resolución y modo** y **Dirección IP** (clicable para filtrar esa IP y detectar si varios usuarios comparten red o dispositivo).
6. **Bloque discreto de privacidad y retención:**
   - Muestra la política configurada (`ip_retention_days` días de retención de IP completa), fecha de última ejecución automática y botón protegido por CSRF para ejecutar la anonimización/retención manualmente.

---

### 9. ARCHIVOS A CREAR Y MODIFICAR (LISTA DE REFERENCIA)

**Nuevos archivos:**
- `html/smw_core/database/migrations/014_user_connections_and_devices.sql`
- `html/smw_core/app/Services/DeviceDetector.php`
- `html/smw_core/app/Services/ConnectionTelemetryService.php`
- `html/smw_core/app/Controllers/TelemetryApiController.php`
- `html/smw_core/app/Controllers/AdminConnectionsController.php`
- `html/smw_core/views/admin/connections_index.php`
- `html/assets/js/smw-telemetry.js`

**Archivos existentes a actualizar:**
- `html/index.php` (instanciar servicios/controladores nuevos y registrar `/api/v1/telemetry/heartbeat`, `/merengue/connections` y `/merengue/connections/retention`)
- `html/smw_core/config/config.example.php` (bloques `telemetry`, `security.trusted_proxies` y nuevos `rate_limits`)
- `html/smw_core/app/Core/Request.php` (soporte seguro de IP con `trusted_proxies` e IPv6 + utilidad de anonimización)
- `html/smw_core/app/Security/SecurityHeaders.php` (cabecera `Accept-CH` en HTTPS)
- `html/smw_core/app/Services/AuthService.php` (hooks seguros en login, logout, registro y sesión activa)
- `html/smw_core/app/Services/AdminAccountModerationService.php` (cerrar conexiones activas al suspender cuenta)
- `html/smw_core/app/Services/AdminAnalyticsService.php` (último dispositivo/IP en `listUsers()`, filtro por dispositivo/IP y datos de conexiones en `getUserDetail()`)
- `html/smw_core/app/Controllers/AdminUsersController.php` (pasar filtros/paginación del historial de conexiones a `user_detail.php`)
- `html/smw_core/views/layouts/main.php` (meta `smw-csrf` + carga `defer` de `smw-telemetry.js` solo para usuarios autenticados)
- `html/smw_core/views/layouts/admin.php` (nuevo enlace `📱 Conexiones` en `.adm-nav`)
- `html/smw_core/views/admin/users_index.php` (columna de último dispositivo/IP y filtros nuevos)
- `html/smw_core/views/admin/user_detail.php` (nueva pestaña `#tab-connections` + datos de último dispositivo/IP en pestaña 1)
- `html/assets/css/smw-admin.css` y `html/assets/js/smw-admin.js` (estilos responsive de barras/tablas de conexiones y soporte para abrir pestaña `#tab-connections` desde hash URL)
- `html/sw.js` (añadir `/assets/js/smw-telemetry.js` a `PRECACHE_URLS` e incrementar `CACHE_NAME`)
- `html/smw_core/docs/ADMIN.md` (documentar migración `014`, configuración `telemetry`, `trusted_proxies` y política de privacidad/retención)

---

### 10. PLAN DE PRUEBAS Y CRITERIOS DE ACEPTACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y documenta todos estos escenarios:

1. **Sintaxis y migración:**
   - `php -l` sin errores en todos los archivos PHP creados o modificados.
   - Importación limpia y **doble importación idempotente** de `014_user_connections_and_devices.sql` en MySQL 8 / phpMyAdmin sin errores.
   - **Degradación sin migración:** comprobar que si `user_connections` no existe aún, ni el login, ni el juego, ni `/merengue/users` lanzan 500, y `/merengue/connections` muestra aviso claro de migración pendiente.
2. **Captura técnica y precisión:**
   - Login desde escritorio (Windows/macOS), móvil (Android/iOS) y tablet (incluido iPadOS con `maxTouchPoints > 1` y UA tipo Macintosh): verificar que se registran correctamente `device_type`, `os_name`, `os_version`, `browser_name`, `screen_width × screen_height`, `viewport`, `device_pixel_ratio`, `orientation` y `display_mode` (`pwa_standalone` vs. `browser`).
   - Verificar que `ip_address` guarda IPv4/IPv6 real desde `REMOTE_ADDR`, que **ignora** cabeceras `X-Forwarded-For` falsificadas cuando `trusted_proxies` está vacío, y que sí las respeta únicamente cuando `REMOTE_ADDR` está autorizado.
3. **Ciclo de vida de conexión y tiempo de uso:**
   - Navegar por varias pantallas con pestaña visible: confirmar que `active_seconds` avanza de forma fiel y que **no** se duplican filas mientras no pasen > 30 min ni cambie dispositivo/IP.
   - Pasar la pestaña a segundo plano durante 3 minutos y volver: confirmar que **no** se suma el tiempo oculto.
   - Abrir 2 pestañas simultáneas del mismo usuario en el mismo dispositivo: confirmar que **no** se duplica `active_seconds`.
   - Enviar un payload manipulado con `delta_seconds: 999999` a `/api/v1/telemetry/heartbeat`: confirmar que el servidor lo recorta estrictamente al tiempo real transcurrido (tope 75 s).
   - Simular inactividad > 30 min, cambio de IP o cambio de dispositivo: confirmar que se cierra la conexión anterior y se abre una nueva fila con `start_reason` correcto.
   - Hacer logout o suspender usuario: confirmar cierre inmediato (`is_active = 0`, `ended_at` informado).
4. **Panel `/merengue` y seguridad:**
   - Verificar que un jugador normal autenticado **nunca** puede acceder a `/merengue/connections` ni ver IPs en ningún endpoint `/api/v1/*`.
   - Comprobar en `/merengue/users/{id}#tab-connections` la tabla paginada con fecha, hora, tiempo de uso, dispositivo, SO, resolución e IP, junto a los filtros por fecha/dispositivo/IP.
   - Comprobar en `/merengue/users` la visualización y filtrado por dispositivo e IP.
   - Comprobar en `/merengue/connections` las gráficas globales de dispositivos, SO, resoluciones y modo PWA, el filtrado por IP y la ejecución de retención (anonimización de IPs antiguas > `ip_retention_days` sin romper estadísticas ni historial).
   - Verificar en consola del navegador **0 errores CSP** (sin scripts inline ni recursos externos) y funcionamiento intacto de los minijuegos existentes.
