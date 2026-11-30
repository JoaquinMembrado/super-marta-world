# Panel de Administración `/merengue` — Super Marta World

Guía operativa y técnica del módulo de administración **Merengue** (`/merengue`), orientado a la visibilidad integral de usuarios, telemetría real de última conexión, horas activas de juego, nivel de avance y grafos interactivos de invitaciones y amistades.

---

## 1. Requisitos e importación de la migración SQL (`007`)

Antes de activar el panel en producción (Arsys / phpMyAdmin), importa en MySQL 8:

```text
html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql
```

La migración es **idempotente** (puede reimportarse sin errores ni duplicación de métricas) y realiza:

1. Crea la tabla `admins` (aislada de `users`).
2. Añade `actor_admin_id` (con índice y FK `ON DELETE SET NULL`) a `audit_logs`.
3. Añade `last_seen_at` y `total_play_seconds` (ambas indexadas) a `users`.
4. Añade `active_seconds` y `last_heartbeat_at` a `game_sessions`.
5. Crea `user_playtime_daily` (`UNIQUE(user_id, play_date)`) para analítica diaria de 7, 14 y 30 días.
6. Ejecuta un *backfill* inicial seguro:
   - Calcula `active_seconds` para partidas completadas históricas acotando cada sesión a un máximo de **1800 segundos** (`LEAST(GREATEST(TIMESTAMPDIFF(...), 0), 1800)`).
   - Recalcula `users.total_play_seconds` y `user_playtime_daily`.
   - Rellena `users.last_seen_at` con el máximo timestamp no nulo entre `users.last_login_at`, `auth_refresh_tokens`, `game_sessions` y `audit_logs`.

---

## 2. Activación segura del primer administrador (`/merengue/setup`)

El sistema **nunca incluye contraseñas por defecto** y bloquea `/merengue/setup` salvo que se cumplan **ambas** condiciones simultáneamente:

- La tabla `admins` está vacía (0 registros).
- Existe un valor no vacío en `admin.bootstrap_token` dentro de `html/smw_core/config/config.local.php`.

### Procedimiento paso a paso

1. Edita `html/smw_core/config/config.local.php` por SFTP y añade el bloque `'admin'` (puedes consultar la plantilla en `config.example.php`):

   ```php
   'admin' => [
       'bootstrap_token' => 'GENERA_UNA_CADENA_ALEATORIA_LARGA_DE_AL_MENOS_32_CARACTERES',
       'bootstrap_email' => 'tu-correo-admin@super-marta-world.com', // opcional, recomendado
       'session_idle_timeout' => 7200, // 2 horas
   ],
   ```

2. Abre `https://www.super-marta-world.com/merengue/setup`.
3. Introduce el token configurado, tu nombre visible, tu correo y una contraseña robusta (mínimo 10 caracteres con letras y números; almacenada con Argon2id / Bcrypt coste 12).
4. Al pulsar **Completar activación y cerrar setup**:
   - Se inserta el primer administrador en `admins` dentro de una transacción con bloqueo.
   - Se registra `admin_bootstrap_completed` en `audit_logs`.
   - `/merengue/setup` queda **cerrado automáticamente** (devuelve HTTP 404/403).
5. **Recomendación de cierre:** vacía `'bootstrap_token' => ''` en `config.local.php` tras completar el alta.
6. Inicia sesión en `https://www.super-marta-world.com/merengue/login`.

---

## 3. Aislamiento de seguridad y protección de rutas

- **Sesión independiente:** la sesión del administrador vive exclusivamente en `$_SESSION['_smw_admin']` con regeneración de ID tras el login, CSRF obligatorio en todos los `POST`, `RateLimiter` propio (`admin_login` y `admin_setup`) y caducidad por inactividad independiente (`7200 s` por defecto).
- **Separación estricta de jugadores:** un jugador autenticado con sesión PHP o cookies `SMW_ACCESS` / `SMW_REFRESH` **nunca** obtiene acceso a `/merengue` ni a `/merengue/api/*`. Las rutas HTML redirigen a `/merengue/login` y los endpoints JSON devuelven `401 UNAUTHENTICATED`.
- **Cabeceras de no caché y no indexación:** todas las respuestas de `/merengue*` (HTML, JSON y redirecciones) incluyen:
  - `Cache-Control: no-store, no-cache, must-revalidate, private`
  - `Pragma: no-cache`
  - `X-Robots-Tag: noindex, nofollow`
- **Service Worker (`html/sw.js`):** `/merengue` y `/merengue/*` están excluidos explícitamente en `isExcludedPath()`. Ninguna vista ni JSON administrativo pasa por caché del Service Worker.
- **CSP estricta (`script-src 'self'`):** sin scripts inline, sin manejadores `onclick="..."` y sin librerías externas desde CDN. Toda la interfaz y los grafos SVG interactivos residen en `html/assets/js/smw-admin.js` y `html/assets/js/smw-admin-graphs.js`.
- **Auditoría:** los eventos `admin_bootstrap_completed`, `admin_bootstrap_failed`, `admin_login_success`, `admin_login_failed`, `admin_logout`, `admin_user_detail_viewed`, `admin_invitation_graph_viewed`, `admin_friendship_graph_viewed`, `admin_user_suspended`, `admin_user_unsuspended`, `admin_user_moderation_failed`, `admin_user_deleted`, `admin_user_merged_and_deleted`, `admin_user_delete_failed`, `admin_invitation_revoked`, `admin_suggestion_updated`, `admin_notification_preferences_updated`, `admin_push_subscribed`, `admin_push_unsubscribed`, `admin_push_test_sent`, `admin_mission_unlocked`, `admin_mission_unlock_revoked`, `admin_world_levels_unlocked`, `admin_world_levels_revoked`, `admin_bulk_levels_unlocked`, `admin_bulk_levels_revoked`, `admin_level_unlock_failed` y `admin_telemetry_retention_run` quedan registrados en `audit_logs` mediante `actor_admin_id`.

---

## 4. Explicación de métricas y telemetría

### 4.1. Última conexión real (`last_seen_at`) frente a último login (`last_login_at`)
- `last_login_at` refleja únicamente la última vez que el jugador introdujo su contraseña en `/login`.
- `last_seen_at` refleja la **actividad real más reciente** del jugador, incluso usando sesiones persistentes (`SMW_ACCESS` / `SMW_REFRESH`), con *throttling* de 120 segundos en sesión para no sobrecargar MySQL. También se actualiza al iniciar sesiones de juego, enviar *heartbeats* o completar fases.
- En el panel se muestra siempre formateada en la zona horaria configurada (`Europe/Madrid`) con indicador relativo («Hace 2 h», «Nunca conectado»).

### 4.2. Horas de juego acumuladas (`total_play_seconds`)
- Mientras un jugador está jugando una fase con la pestaña visible (`document.visibilityState === 'visible'`), `smw-game-host.js` envía un *heartbeat* cada **30 segundos** a `POST /api/v1/game-sessions/heartbeat`.
- Al cambiar la pestaña a segundo plano (`hidden`) o cerrar/navegar (`pagehide`), envía el saldo pendiente con `fetch(..., { keepalive: true })` y pausa el conteo.
- El servidor **nunca confía a ciegas en el cliente**: valida `session_token`, comprueba que la sesión esté `active` y no caducada, y acredita como máximo `LEAST(delta_cliente, segundos_reales_servidor, 65)` de forma atómica sobre `game_sessions.active_seconds`, `users.total_play_seconds` y `user_playtime_daily`.
- Al validar el final de fase (`submitPhaseResult`), el servidor consolida igualmente el tramo final desde el último *heartbeat* (topeado a 65 s).

### 4.3. Nivel de avance
- Se calcula comparando las fases activas completadas del jugador (`user_phase_progress`) frente al total de fases activas de las misiones publicadas (`missions.status = 'published'`, `mission_phases.status = 'active'`).
- En el listado maestro se muestra el porcentaje junto al texto exacto `X/Y misiones · A/B fases · Z sellos` y la última misión alcanzada o completada.
- En la ficha del jugador se detalla el progreso por mundo y misión usando la misma lógica de desbloqueo de `WorldService`.

### 4.4. Grafos interactivos
- **Grafo 1 — Origen y linaje de invitación (`/merengue/api/users/{id}/invitation-graph`):**
  - Layout jerárquico por generaciones (árbol dirigido arriba → abajo, sin solapamiento).
  - Permite alternar entre **Linaje del usuario** (cadena ascendente hasta la cuenta raíz fundadora + descendientes invitados) y **Árbol global** (toda la plataforma con el camino de origen resaltado en dorado).
  - Incluye *breadcrumb* textual de origen encima del lienzo y guarda defensiva contra ciclos (límite de 50 niveles).
- **Grafo 2 — Relaciones de amistad (`/merengue/api/users/{id}/friendship-graph`):**
  - Layout de fuerzas (*force-directed*) determinista con el usuario focal centrado y soporte de arrastre manual de nodos.
  - Selector de profundidad: **1 salto** (amigos directos y vínculos entre ellos), **2 saltos** y **Red completa**.
  - Filtros opcionales para visualizar **solicitudes pendientes** (arista dirigida discontinua ámbar) y **bloqueos activos** (arista dirigida discontinua roja), además de resaltar amistades que coinciden con un vínculo directo de invitación.

---

## 5. Eliminación segura de cuentas de jugador (`/merengue/users/{id}/delete`)

El panel `/merengue` incorpora un flujo controlado y auditable para dar de baja cuentas de jugadores sin necesidad de scripts manuales ni consultas SQL directas.

### 5.1. Rutas y flujo PRG
- **`GET /merengue/users/{id}/delete`:** muestra exclusivamente la pantalla de análisis previo de impacto (nunca ejecuta borrados por `GET`).
  - Detalla todos los datos propios que desaparecerán en cascada (`game_sessions`, `user_mission_progress`, `user_phase_progress`, `user_rewards`, `user_playtime_daily`, `auth_refresh_tokens` vigentes y `notifications`).
  - Detalla el impacto sobre terceros (invitados directos con muestra de hasta 10 cuentas, códigos de invitación creados y sus usos históricos de terceros, amistades activas, solicitudes pendientes y bloqueos).
- **`POST /merengue/users/{id}/delete`:** ejecuta la baja dentro de una única transacción atómica en MySQL 8 tras superar las barreras de seguridad y redirige con patrón **PRG (Post/Redirect/Get)** mostrando un banner *flash* de resultado.
- **Puntos de entrada:** desde el listado maestro (enlace discreto *Eliminar*) y desde la ficha del jugador (*Resumen y actividad → Zona de peligro · Eliminar cuenta*). Ambos conducen siempre a la previsualización de impacto.

### 5.2. Modos de eliminación e integridad relacional
1. **Modo A — Eliminación limpia (`mode = clean`):**
   - Pensado para cuentas de prueba, cuentas `pending_verification`, cuentas sin descendencia o solicitudes de supresión completa (RGPD / familia).
   - Resuelve explícitamente la restricción `fk_inv_uses_invitation` (`ON DELETE RESTRICT`) eliminando primero las filas asociadas de `invitation_uses` e `invitations` antes de borrar `users`.
   - Si existieran invitados directos, quedan como cuentas independientes (`users.invited_by_user_id = NULL` vía `ON DELETE SET NULL`).
   - Limpia notificaciones no leídas `friendship_received` dirigidas a terceros que referencien al `player_id` eliminado.
2. **Modo B — Transferir linaje y eliminar (`mode = transfer`):**
   - Recomendado automáticamente cuando la cuenta es raíz o tiene invitados directos / usos históricos de códigos por terceros.
   - Bloquea ambas filas en `users` en orden ascendente de ID (`ORDER BY id ASC FOR UPDATE`) para evitar *deadlocks*.
   - **Guarda anti-ciclos completa:** recorre los ancestros de la cuenta receptora (hasta 100 niveles). Si la cuenta a eliminar es ancestro de la receptora en cualquier nivel (`A → B → C`), reengancha automáticamente al hijo directo en esa cadena al padre original de `A` (o `NULL` si era raíz) antes de reasignar el resto de invitados, haciendo matemáticamente imposible generar ciclos en el grafo.
   - Transfiere la titularidad de `invitations` y `invitation_uses` supervivientes a la cuenta receptora y limpia usos propios o auto-invitaciones.
   - **Transferencia opcional de red social (`transfer_friendships`, desmarcada por defecto):** si se activa al fusionar cuentas duplicadas de la misma persona, migra `friendships` con `INSERT IGNORE` en orden canónico (`LEAST`/`GREATEST`) respetando siempre los bloqueos activos en `user_blocks`, migra solicitudes pendientes salientes/entrantes sin duplicados ni conflictos y cancela solicitudes obsoletas con usuarios que pasan a ser amigos.

### 5.3. Salvaguardas, triple confirmación y privacidad en auditoría
- **Protección de última cuenta:** el sistema impide eliminar la única cuenta restante en `users`, garantizando que siempre exista al menos un jugador capaz de generar invitaciones.
- **Triple barrera en `POST`:**
  1. Validación estricta de token **CSRF** (`Csrf::validate()`).
  2. **Confirmación textual exacta** del `player_id` del jugador (comparación en servidor tras `strtoupper(trim(...))` con `hash_equals`).
  3. **Reautenticación obligatoria del administrador** validando su contraseña actual frente a `admins.password_hash` (`AdminAuthService::verifyCurrentAdminPassword()`).
- **Rate limiting:** clave `rate_limits.admin_user_delete` (`10` intentos / `600 s`, bloqueo `900 s`) más protección frente a fuerza bruta en fallos de contraseña de reautenticación (`admin_user_delete_auth`, `5` fallos / `900 s`, bloqueo `900 s`).
- **Aislamiento de sesión en el mismo navegador:** eliminar una cuenta de `users` nunca afecta a `admins` ni cierra `$_SESSION['_smw_admin']`. Si el administrador tenía además abierta en el mismo navegador una sesión de jugador de la cuenta borrada, se limpia exclusivamente `$_SESSION['_smw_user']` (y `$_SESSION['_smw_last_seen_touch'][$userId]`) sin llamar a `resetSession()`.
- **Compatibilidad de esquema:** `AdminUserManagementService` no consulta `age` ni `birth_date`, funcionando de forma idéntica antes y después de aplicar la migración `008_replace_age_with_birth_date.sql`.
- **Auditoría con minimización de PII:** los eventos `admin_user_deleted`, `admin_user_merged_and_deleted` y `admin_user_delete_failed` registran únicamente identificadores técnicos (`deleted_user_id`, `deleted_player_id`, `deleted_account_status`, `target_user_id`, `target_player_id`), modo, motivo categorizado (`reason_code`), nota breve opcional y contadores de impacto. **Nunca** se almacenan `email`, `age`/`birth_date`, contraseñas ni tokens en `metadata_json`.

---

## 6. Bloqueo y desbloqueo reversible de cuentas de jugador (`/merengue/users/{id}/suspend` y `/unsuspend`)

El panel `/merengue` permite suspender temporal o indefinidamente el acceso de una cuenta de jugador y volver a habilitarla manualmente en cualquier momento **sin necesidad de ninguna migración SQL adicional** (reutilizando `users.account_status`, `users.session_version`, `users.email_verified_at`, `auth_refresh_tokens`, `audit_logs` y `admins`).

### 6.1. Distinción frente al bloqueo social entre jugadores
- **Bloqueo administrativo de cuenta (`users.account_status = 'suspended'`):** inhabilita el acceso y la interacción del jugador en toda la plataforma. Se gestiona exclusivamente desde `/merengue`.
- **Bloqueo social entre jugadores (`user_blocks`):** relación privada jugador-a-jugador gestionada desde `/blocks`. Ambos mecanismos son totalmente independientes y nunca se mezclan.

### 6.2. Efecto real durante el bloqueo y preservación de datos
- **Revocación instantánea multidispositivo:** en una única transacción atómica, `AdminAccountModerationService::suspendUser()` cambia `account_status` a `'suspended'`, incrementa `users.session_version = session_version + 1` y revoca todos los tokens persistentes activos en `auth_refresh_tokens` con `revoked_reason = 'admin_account_suspended'`. Cualquier sesión PHP, cookie `SMW_ACCESS`/`SMW_REFRESH` o partida en curso falla de inmediato en la siguiente petición (`401 UNAUTHENTICATED`).
- **Aislamiento de la sesión de administrador en el mismo navegador:** si el administrador tenía también abierta una sesión del jugador bloqueado en el mismo navegador, se limpia únicamente `$_SESSION['_smw_user']` (y `$_SESSION['_smw_last_seen_touch']`) sin invocar `resetSession()`. Además, `AuthService::currentUser()` y `refreshSessionTokens()` protegen `$_SESSION['_smw_admin']` si se navega de vuelta a la web pública.
- **Preservación íntegra:** no se borran ni alteran `user_mission_progress`, `user_phase_progress`, `game_sessions`, `user_rewards`, `user_playtime_daily`, `friendships`, `friendship_requests`, `user_blocks` ni `invitations`.
- **Pausa de invitaciones y visibilidad social:**
  - Los códigos de invitación del jugador bloqueado no se revocan de forma destructiva; simplemente son rechazados en el registro (`InvitationService`) mientras dure la suspensión y vuelven a funcionar al desbloquearlo si siguen vigentes.
  - El perfil público (`/players/{player_id}`) no es accesible, nadie puede enviarle nuevas solicitudes, queda oculto temporalmente en `SocialService::listFriends()` y `listIncomingRequests()` de terceros y `acceptRequestInternal()` impide aceptar solicitudes pendientes suyas con un mensaje neutro sin borrar la fila.
  - En `/merengue`, el administrador sigue viendo la ficha completa, amistades, invitaciones y grafos de la cuenta bloqueada (identificada con el badge `Suspendido`).
- **Mensajes neutros y cero correos electrónicos:** no se envía ningún email al bloquear ni al desbloquear. En `/login`, `/verify-email`, `/verify-email/resend`, `/password/forgot` y `/password/reset` la cuenta suspendida recibe únicamente mensajes neutros sin revelar motivos internos.

### 6.3. Regla estricta de restauración al desbloquear
Al ejecutar `POST /merengue/users/{id}/unsuspend`:
- Si `users.email_verified_at IS NOT NULL`, la cuenta vuelve a **`active`** (recupera acceso con su contraseña habitual, visibilidad en amistades y validez de invitaciones vigentes).
- Si `users.email_verified_at IS NULL`, la cuenta vuelve a **`pending_verification`** (**nunca** se omite la verificación de correo).
- Los tokens antiguos revocados no se restauran; el jugador debe iniciar sesión de nuevo.

### 6.4. Seguridad, confirmación ágil y auditoría
- **Solo `POST` + PRG:** las rutas `POST /merengue/users/{id}/suspend` y `POST /merengue/users/{id}/unsuspend` exigen sesión administrativa válida, token **CSRF** (`Csrf::validate()`), motivo categorizado obligatorio de lista blanca (`reason_code`) y *rate limiting* (`rate_limits.admin_user_moderation`: `30` operaciones / `600 s`, bloqueo `300 s`). Al ser una acción 100% reversible, no exige reintroducir la contraseña del administrador. Peticiones `GET` sobre esas rutas responden `405 Method Not Allowed`.
- **Idempotencia:** intentar bloquear una cuenta ya bloqueada o desbloquear una cuenta activa devuelve un aviso controlado sin incrementar `session_version` ni duplicar eventos de auditoría.
- **Auditoría con minimización de PII:** los eventos `admin_user_suspended`, `admin_user_unsuspended` y `admin_user_moderation_failed` se registran con `actor_admin_id` y muestran su historial (últimos 10 eventos) en la tarjeta **Moderación y estado de acceso** de `/merengue/users/{id}`. En `metadata_json` **nunca** se guardan `email`, `age`/`birth_date`, contraseñas ni tokens.

---

## 7. Buzón de ideas y sugerencias (`/merengue/suggestions`)

El panel `/merengue` integra la bandeja de gestión del **«Taller de Ideas» (`/ideas`)**, permitiendo revisar, priorizar y responder de forma unidireccional a las sugerencias enviadas por los jugadores:

- **Navegación y contador:** enlace `💡 Buzón de ideas` en la barra superior de `views/layouts/admin.php` con badge numérico de sugerencias en estado `new` (sin leer). Además, en la ficha del jugador (`/merengue/users/{id}`) se muestra el número de ideas enviadas por ese jugador con enlace filtrado a `/merengue/suggestions?q={player_id}`.
- **KPIs y filtros combinables (`GET /merengue/suggestions`):** Total de ideas, Sin leer (`new`), Fallos urgentes (`bug` + `blocker`), En marcha (`planned`) y Hechas realidad (`done`). Filtrable por estado, categoría, lugar, emoción/impacto y búsqueda textual (`nickname`, `player_id` o texto), sin exponer nunca el correo electrónico del jugador.
- **Ficha de detalle y gestión (`GET /merengue/suggestions/{id}` y `POST /merengue/suggestions/{id}/update`):**
  - Muestra jugador (enlace a `/merengue/users/{user_id}` sin email), categoría, lugar (+ sublugar), emoción/impacto, pistas rápidas, respuestas con las preguntas originales y contexto técnico seguro (`mobile`/`tablet`/`desktop`, `standalone`/`browser`, `source_path`).
  - Permite cambiar el estado (`new`, `reviewing`, `planned`, `done`, `archived`), escribir una **respuesta amigable opcional** (máx. 280 caracteres, con 4 botones de plantilla en 1 clic vía `data-reply-template` en `assets/js/smw-admin.js`), marcar el aviso a `/notifications` (`suggestion_status_updated`) y añadir una **nota interna privada** (máx. 500 caracteres, jamás visible para el jugador).
  - Todas las actualizaciones validan sesión de administrador, token CSRF (`Csrf::validate()`), *rate limiting* (`admin_suggestion_update`: `60` / `600 s`), aplican PRG (`admin_flash`) y registran `admin_suggestion_updated` en `audit_logs` sin texto libre ni PII.

---

## 8. Notificaciones al Super-Admin (`/merengue/notifications`), Web Push nativo y PWA independiente «Merengue Admin»

El panel `/merengue` dispone de un sistema propio de alertas internas, **Web Push nativo** (VAPID `ES256` RFC 8292 + cifrado `aes128gcm` RFC 8291 en PHP puro, sin Composer ni servicios de terceros), respaldo por correo SMTP y una **PWA independiente** («Merengue Admin») completamente separada de la PWA de jugadores (`Super Marta World`).

### 8.1. Importación de la migración SQL (`010`) en phpMyAdmin

Antes de activar la bandeja de alertas y las suscripciones Push en producción, importa en MySQL 8 (phpMyAdmin):

```text
html/smw_core/database/migrations/010_admin_notifications_and_push.sql
```

La migración es **idempotente** (`CREATE TABLE IF NOT EXISTS`, InnoDB, `utf8mb4_unicode_ci`) y crea tres tablas:
1. `admin_notifications`: bandeja persistente por administrador con estado de lectura, deduplicación y trazabilidad de entrega (`push_status`, `email_status`).
2. `admin_push_subscriptions`: múltiples dispositivos suscritos por administrador con limpieza automática ante códigos `404`/`410` o `5` fallos consecutivos.
3. `admin_notification_preferences`: modo de privacidad (`discreet` por defecto vs `summary`), interruptores Push por categoría y respaldo SMTP.

*(Si la migración aún no se ha importado, `AdminNotificationService::isSchemaReady()` lo detecta limpiamente y degrada sin romper `/merengue`, `/ideas` ni ninguna ruta pública.)*

### 8.2. Generación y configuración de claves VAPID (`config.local.php`)

1. Ejecuta en un entorno local con PHP CLI + OpenSSL:

   ```bash
   php html/smw_core/scripts/generate_vapid_keys.php
   ```

   *(También puedes comprobar extensiones y estado con `php html/smw_core/scripts/check_env.php`.)*

2. Copia el bloque `'admin_push'` generado dentro de `html/smw_core/config/config.local.php` (subido únicamente por SFTP; **nunca** subir la clave privada a Git):

   ```php
   'admin_push' => [
       'enabled' => true,
       'vapid_subject' => 'mailto:admin@super-marta-world.com',
       'vapid_public_key' => 'TU_CLAVE_PUBLICA_P256_BASE64URL_87_CHARS',
       'vapid_private_key' => 'TU_ESCALAR_PRIVADO_P256_BASE64URL_43_CHARS',
       'timeout_seconds' => 3,
       'connect_timeout_seconds' => 2,
       'ttl_seconds' => 86400,
   ],
   ```

3. Verifica en `/merengue/notifications` que el bloque **Web Push y PWA «Merengue Admin»** muestra `OpenSSL: OK`, `cURL: OK` y `Claves VAPID: OK`.

### 8.3. Instalación de la PWA independiente «Merengue Admin» y activación Push

La PWA administrativa sirve `/merengue/manifest.webmanifest` (`scope: "/merengue/"`, `start_url: "/merengue/users?source=pwa"`) y `/merengue/sw.js` (`Service-Worker-Allowed: /merengue/`) a través del front-controller `html/index.php` (**sin crear carpeta física `html/merengue/`**, preservando `html/.htaccess`), y **nunca cachea respuestas HTML ni JSON administrativas**.

- **Escritorio (Chrome / Edge):** inicia sesión en `/merengue/notifications` y pulsa **Instalar app Merengue en este dispositivo** (o el icono de instalación en la barra de direcciones). Después pulsa **Activar Push en este dispositivo** y **Enviar notificación de prueba**.
- **Android (Chrome / Edge / Firefox):** abre `/merengue/notifications`, pulsa **Instalar app Merengue** (o *Menú → Añadir a pantalla de inicio*), abre la app desde su icono independiente con escudo administrativo y activa Push.
- **iPhone / iPad (iOS / iPadOS 16.4+):** Apple exige que la PWA esté instalada en la pantalla de inicio antes de permitir Web Push:
  1. Abre `https://www.super-marta-world.com/merengue/login` en Safari e inicia sesión.
  2. Pulsa el botón **Compartir** (cuadrado con flecha) → **Añadir a pantalla de inicio** → **Añadir**.
  3. Cierra Safari y abre el nuevo icono **Merengue** desde la pantalla de inicio (modo `standalone`).
  4. Entra en **🔔 Alertas**, pulsa **Activar Push en este dispositivo**, acepta el permiso del sistema y pulsa **Enviar notificación de prueba**.

### 8.4. Catálogo de eventos, anti-spam y respaldo SMTP

- **Cuentas (`accounts`):** `user_registered` (`info`), `user_email_verified` (`info`) → enlazan a `/merengue/users/{id}`. Deduplicación 60 s.
- **Seguridad (`security`):** `security_login_rate_limited` (`warning`, dedupe 600 s por flujo + hash IP), `security_admin_login_failed` (`warning`, escala a `critical` con ≥ 3 fallos recientes en 15 min, dedupe 300 s), `security_admin_login_blocked` (`critical`, dedupe 600 s), `admin_login_success` (`info`, dedupe 60 s), `admin_bootstrap_completed` (`critical`).
- **Moderación (`moderation`):** `social_user_blocked` (`warning`, enlace a `/merengue/users/{blockedUserId}`, dedupe 300 s), `admin_account_suspended` (`warning`), `admin_account_unsuspended` (`info`), `admin_account_deleted` (`critical`).
- **Taller de Ideas (`ideas`):**
  - `suggestion_created`: `info` para `new_idea`, `improvement`, `praise`; `warning` para `bug` no bloqueante y `confusion`.
  - `suggestion_urgent_bug`: cuando `category = 'bug'` y `feeling_code = 'blocker'` (*«No pude seguir jugando»*) → severidad **`critical`**, cabecera Web Push `Urgency: high` y disparo automático de **respaldo Email SMTP** (si `email_critical_enabled = 1`).
  - Ambas enlazan directamente a `/merengue/suggestions/{id}` y usan `dedupe_key = 'suggestion:' . $suggestionId`.
  - **Exclusión explícita:** actualizar o responder una idea desde el panel (`admin_suggestion_updated`) **no** genera notificación a administradores (solo notifica al jugador en `/notifications`).
- **Respaldo Email SMTP (`Mailer::sendAdminAlertEmail`):**
  - Se envía a `admins.email` en alertas `critical` si `email_critical_enabled = 1`.
  - Se envía como respaldo en `warning` o `critical` si `email_fallback_enabled = 1` y el admin no tiene dispositivos Push activos o falló la entrega en todos.
  - Cooldown anti-inundación: máximo 1 correo cada 10 minutos por `(admin_id, event_type)` en alertas repetitivas de seguridad.

### 8.5. Modos de privacidad (`discreet` vs `summary`) y garantía de cero texto libre

Para proteger a menores ante posibles datos personales escritos accidentalmente en el Taller de Ideas:

| Canal / Modo | Qué incluye | Qué está estrictamente prohibido |
| :--- | :--- | :--- |
| **Web Push — Modo `discreet` (por defecto)** | Solo texto genérico por categoría/evento (ej. *«Nueva idea en el Taller de Ideas · Abre Merengue para leerla»* o *«Fallo bloqueante reportado en Super Marta World · Abre Merengue»*) y ruta `/merengue/...`. | `nickname`, `player_id`, `email`, IP, `birth_date`, texto libre (`prompt_primary`/`prompt_secondary`). |
| **Web Push — Modo `summary` (opcional)** | Metadatos estructurados: categoría + lugar (+ sublugar) + emoción/impacto + `@nickname` (ej. *«Fallo bloqueante en Hotel Hard Rock (Ping-Pong) · por @Marta»*). | **Nunca** `prompt_primary`, `prompt_secondary`, `email`, `birth_date`, contraseñas, tokens ni IPs completas. |
| **Email SMTP administrativo** | Metadatos estructurados (tipo, lugar, emoción/impacto, `@nickname`/`player_id` cuando aplique) + enlace directo `https://www.super-marta-world.com/merengue/...`. | **Nunca** texto libre de sugerencias, correos de jugadores, fechas de nacimiento ni credenciales. |
| **`admin_notifications` y `storage/logs/*.log`** | Resumen estructurado y códigos técnicos sanitizados. | **Nunca** `prompt_primary`, `prompt_secondary` ni secretos. |

El texto redactado por el menor en el Taller de Ideas se consulta **exclusivamente dentro de `/merengue/suggestions/{id}`** tras iniciar sesión como administrador.

---

## 9. Desbloqueo administrativo de niveles (`/merengue/levels` y `/merengue/users/{id}#tab-progress`)

El panel `/merengue` permite conceder y retirar acceso manual a niveles (misiones) concretos de cada mundo —tanto de forma individual por participante como en bloque— sin falsificar el progreso real ni regalar sellos que el jugador no haya completado todavía.

### 9.1. Migración SQL (`011`) y degradación segura

Antes de activar los controles de desbloqueo en producción (Arsys / phpMyAdmin), importa en MySQL 8:

```text
html/smw_core/database/migrations/011_admin_mission_unlocks.sql
```

- La migración es **100% idempotente** (`CREATE TABLE IF NOT EXISTS`, InnoDB, `utf8mb4_unicode_ci`) y crea la tabla `user_mission_unlocks` con `UNIQUE(user_id, mission_id)` y claves foráneas `ON DELETE CASCADE` hacia `users` y `missions` (y `ON DELETE SET NULL` hacia `admins`).
- **Degradación controlada:** si la tabla todavía no se ha importado, `WorldService::getWorldMapData()` sigue operando con normalidad (tratando la ausencia como cero desbloqueos manuales), y las vistas `/merengue/levels` y `/merengue/users/{id}#tab-progress` muestran un aviso claro indicando importar `011_admin_mission_unlocks.sql` en lugar de lanzar un error 500.
- **Eliminación de cuentas:** al eliminar una cuenta desde `AdminUserManagementService`, `ON DELETE CASCADE` elimina automáticamente sus filas en `user_mission_unlocks` sin errores de clave foránea (y la pantalla de impacto muestra el conteo).

### 9.2. Separación estricta frente al progreso real

- **Desbloquear un nivel ≠ completarlo:** un desbloqueo administrativo nunca inserta ni altera filas en `user_mission_progress`, `user_phase_progress`, `user_rewards` ni `user_playtime_daily`. Los porcentajes globales de avance, KPIs y sellos siguen reflejando exclusivamente lo completado por mérito propio.
- **Único punto de verdad (`WorldService::getWorldMapData()`):** cada misión evalúa `naturally_unlocked` (`mission_requirements` cumplidos), `manually_unlocked` (fila en `user_mission_unlocks`) y `unlocked = $naturallyUnlocked || $manuallyUnlocked`.
  - Si el jugador ya completó la misión, prevalece `'completed'`.
  - Al desbloquearse manualmente, las fases activas pasan automáticamente a `'available'` (o conservan `'in_progress'`/`'completed'`), se ilumina la arista correspondiente en el mapa SVG, `/play` y `POST /api/v1/game-sessions/start` permiten jugar normalmente y la ficha de misión muestra el distintivo amigable `✨ Ruta abierta especialmente para ti`.
  - En `GameSessionService::findNewlyUnlockedMissions()` se excluyen las misiones ya abiertas manualmente para no duplicar notificaciones `mission_unlocked`.
- **Niveles `Jugable` vs. `En preparación`:** las vistas de `/merengue` etiquetan cada misión según tenga módulo instalado (`WorldService::isModuleInstalled()`), ofreciendo el atajo específico **«Desbloquear jugables»** (`scope=playable_only`) separado de **«Desbloquear todo el mundo»** (`scope=all_published`).

### 9.3. Alcances, reversibilidad y notificaciones

- **Por participante (`/merengue/users/{id}#tab-progress`):**
  - `POST /merengue/users/{id}/levels/unlock`: abre una misión bloqueada (botón rápido o desplegable con motivo, nota breve y aviso).
  - `POST /merengue/users/{id}/levels/revoke`: retira un desbloqueo manual vigente.
  - `POST /merengue/users/{id}/levels/unlock-world`: abre todas las misiones jugables o todas las publicadas bloqueadas de un mundo en una transacción atómica.
  - `POST /merengue/users/{id}/levels/revoke-world`: retira todos los desbloqueos manuales del participante en ese mundo.
- **En bloque (`/merengue/levels`):**
  - `GET /merengue/levels`: muestra el estado agregado por mundo/misión (completadas, overrides manuales y jugadores activos bloqueados).
  - `POST /merengue/levels/bulk-unlock` y `POST /merengue/levels/bulk-revoke`: operan sobre **todos los participantes activos** (`all_active`) o una **selección manual filtrable** (`selected_users`).
- **Reversibilidad segura:** al retirar un desbloqueo manual, si la misión no estaba completada ni cumple requisitos naturales, vuelve a `'locked'` y en la misma transacción se invalidan sus sesiones activas (`UPDATE game_sessions SET status = 'invalidated' WHERE user_id = :uid AND mission_id = :mid AND status = 'active'`). Jamás se borran fases completadas, progreso ni sellos.
- **Notificaciones y cero emails:** esta funcionalidad nunca invoca `Mailer`. Al desbloquear, si el administrador mantiene marcado `notify_player`, se registra la notificación interna `'mission_admin_unlocked'` en `/notifications`; al retirar desbloqueos nunca se envía aviso al jugador.

### 9.4. Seguridad, *rate limiting* y auditoría sin PII

- **Aislamiento y solo `POST`:** todas las rutas exigen sesión administrativa válida y envían `Cache-Control: no-store...` y `X-Robots-Tag: noindex, nofollow`. Las peticiones `GET` sobre endpoints de mutación devuelven `405 Method Not Allowed`.
- **Validación y *rate limiting*:** todos los `POST` verifican token **CSRF**, IDs enteros positivos, lista blanca de motivos (`difficulty_assistance`, `free_exploration`, `event_or_celebration`, `testing_qa`, `other`), alcance (`playable_only` / `all_published`), segmento (`all_active` / `selected_users`) y *rate limiting* (`rate_limits.admin_level_unlock`: `60` operaciones / `600 s`, bloqueo `300 s`), aplicando patrón PRG con `admin_flash`.
- **Auditoría sin PII:** los eventos `admin_mission_unlocked`, `admin_mission_unlock_revoked`, `admin_world_levels_unlocked`, `admin_world_levels_revoked`, `admin_bulk_levels_unlocked`, `admin_bulk_levels_revoked` y `admin_level_unlock_failed` se registran con `actor_admin_id` almacenando únicamente IDs técnicos, códigos de misión, motivo/nota breve (máx. 240 caracteres) y contadores — **nunca** `email`, `birth_date`, `age`, contraseñas ni tokens.

---

## 10. Gestión centralizada de invitaciones (`/merengue/invitations`)

Para simplificar la experiencia de los jugadores (que en `/invitations` generan códigos fijos de **5 usos** y **14 días**, los comparten al instante y se olvidan), la visibilidad del histórico completo y la revocación residen exclusivamente en `/merengue/invitations` (sin necesidad de migración SQL adicional):

- **Navegación y accesos directos:** enlace `🎟️ Invitaciones` en `views/layouts/admin.php`, acceso directo desde el KPI de invitaciones en `/merengue/users` y enlace filtrado `Ver códigos →` en la ficha de cada usuario (`/merengue/users/{id}`).
- **Sincronización sin Cron (`AdminInvitationService::syncStaleStatuses()`):** al cargar la sección, las invitaciones `active` cuyo plazo `expires_at <= UTC_TIMESTAMP()` pasan a `expired` y las que tengan `usage_count >= max_uses` pasan a `exhausted`.
- **KPIs y filtros combinables (`GET /merengue/invitations`):**
  - Indicadores de Total generadas, Activas, Agotadas, Caducadas, Revocadas y Registros realizados.
  - Filtros por estado (`active`, `exhausted`, `expired`, `revoked`), creador (`creator_id`), búsqueda libre (`code_display`, `nickname` o `player_id` del creador) y paginación sin N+1.
  - Detalle de usos mostrando cada jugador registrado con ese código (enlace directo a `/merengue/users/{id}`, `player_id` y fecha en `Europe/Madrid`) y botón de copiado rápido del enlace en las invitaciones activas.
- **Revocación administrativa (`POST /merengue/invitations/{id}/revoke`):**
  - Exige sesión de administrador, token CSRF (`Csrf::validate()`), *rate limiting* (`rate_limits.admin_invitation_action`: `60` operaciones / `600 s`) y confirmación en cliente (`data-admin-confirm-form`).
  - Marca la invitación como `revoked` con `revoked_at = UTC_TIMESTAMP()` dentro de una transacción con bloqueo `FOR UPDATE`, conserva intactos los registros en `invitation_uses` y el linaje de los jugadores ya registrados, no envía avisos ni correos al menor y registra `admin_invitation_revoked` en `audit_logs` sin PII.

---

## 11. Registro de dispositivos, SO, resolución e historial de conexiones (`/merengue/connections`)

El panel `/merengue` ofrece visibilidad técnica completa sobre desde qué dispositivos, sistemas operativos, navegadores, resoluciones y modo (PWA instalada vs. navegador web) se conectan los jugadores, junto al historial de sesiones de visita con tiempo real de uso en la app/PWA y dirección IP.

### 11.1. Importación de la migración SQL (`014`) y degradación segura

Antes de activar la telemetría de conexiones en producción (Arsys / phpMyAdmin), importa en MySQL 8:

```text
html/smw_core/database/migrations/014_user_connections_and_devices.sql
```

La migración es **100% idempotente** (`CREATE TABLE IF NOT EXISTS` y comprobación `INFORMATION_SCHEMA` para `ALTER TABLE`, InnoDB, `utf8mb4_unicode_ci`, sin combinar `CHECK` con `CASCADE`) y realiza:
1. Crea la tabla `user_connections` (FK `ON DELETE CASCADE` a `users(id)`) con índices para historial por usuario, conexiones activas, IP, dispositivo/SO, resolución, modo de acceso y retención.
2. Amplía `users` con `total_app_seconds`, `last_device_type`, `last_device_label`, `last_os_name`, `last_resolution`, `last_display_mode` y `last_ip_address` (más índices sobre `last_device_type` y `last_ip_address`).
3. **Degradación controlada:** si la migración `014` aún no se ha aplicado, ni el login, ni la navegación, ni los minijuegos, ni `/merengue/users` devuelven error 500; `POST /api/v1/telemetry/heartbeat` responde `200` con `migration_pending: true` y `/merengue/connections` (así como `#tab-connections` en la ficha de usuario) muestra un aviso claro indicando importar `014_user_connections_and_devices.sql`.

### 11.2. Configuración (`telemetry`, `trusted_proxies` y `rate_limits`)

En `html/smw_core/config/config.local.php` (plantilla en `config.example.php`):

```php
'security' => [
    // Dejar vacío en Arsys directo (usa REMOTE_ADDR e ignora X-Forwarded-For falsificados).
    // Rellenar únicamente con IPs o rangos CIDR de proxies confiables (p. ej. Cloudflare).
    'trusted_proxies' => [],
],

'telemetry' => [
    'enabled' => true,
    'idle_timeout_minutes' => 30,
    'heartbeat_interval_seconds' => 60,
    'max_heartbeat_delta_seconds' => 75,
    // Días de retención de IP completa antes de anonimizarla (/24 IPv4, /48 IPv6). 0 = sin anonimización automática.
    'ip_retention_days' => 180,
    // Días tras los cuales purgar filas muy antiguas. 0 = conservar historial técnico sin IP completa.
    'connection_retention_days' => 0,
],
```

Límites de frecuencia dedicados en `rate_limits`:
- `telemetry_heartbeat`: `120` peticiones / `600 s`, bloqueo `120 s` (clave `user:{id}`).
- `admin_connections_action`: `20` peticiones / `600 s`, bloqueo `300 s` (clave `{admin_id}|{ip}`).

### 11.3. Captura técnica y ciclo de vida de conexión

- **Separación de métricas:** `user_connections.active_seconds` y `users.total_app_seconds` miden el tiempo activo en **toda la app/PWA** en primer plano, completamente separado del tiempo en minijuegos (`game_sessions.active_seconds` / `users.total_play_seconds`).
- **Cliente ligero (`html/assets/js/smw-telemetry.js`):** JS vanilla puro sin dependencias (compatible con `script-src 'self'`), cargado con `defer` **únicamente** en `views/layouts/main.php` cuando el jugador está autenticado (nunca en vistas públicas ni en `/merengue`). Envía `init`, pulsos periódicos `heartbeat` cada 60 s solo mientras `document.visibilityState === 'visible'` y `flush` con `keepalive: true` al ocultarse o salir (`visibilitychange`/`pagehide`). Incluye debouncing en `localStorage` para reducir ruido multi-pestaña.
- **Validación estricta en servidor (`ConnectionTelemetryService`):** el servidor nunca acredita `delta_seconds` a ciegas; recorta cada pulso a `min(delta_cliente, segundos_reales_desde_ultimo_heartbeat, max_heartbeat_delta_seconds)` dentro de una transacción con bloqueo `FOR UPDATE`, evitando inflación manipulada y doble conteo con 2 pestañas abiertas.
- **Detección en PHP puro (`DeviceDetector`):** combina `User-Agent Client Hints` (cabecera `Accept-CH` enviada en HTTPS desde `SecurityHeaders`), `User-Agent` y señales del cliente (`screen`, `viewport`, `devicePixelRatio`, `orientation`, `display_mode`, `max_touch_points`, `navigator.userAgentData`). Incluye detección precisa de **iPadOS moderno** (`Macintosh` + `max_touch_points > 1`) y **Windows 10 vs. Windows 11**.
- **Ciclo de vida:** abre nueva conexión en login, retoma de sesión, expiración tras `idle_timeout_minutes` (30 min), cambio de IP o cambio sustancial de dispositivo; cierra inmediatamente en `logout`, suspensión de cuenta (`AdminAccountModerationService`) y cambio/restablecimiento de contraseña (`AuthService`).

### 11.4. Vistas en `/merengue` y retención de IPs sin Cron

- **Panel global (`/merengue/connections`):** selector de periodo (`7d`, `30d`, `90d`, `all`), KPIs globales, 4 gráficas en SVG/HTML vanilla (dispositivos, Top SO, Top 10 resoluciones de pantalla y modo PWA vs. web), buscador y filtros combinables (usuario, IP exacta o por prefijo, fechas, dispositivo, SO y modo) y tabla paginada.
- **Ficha de usuario (`/merengue/users/{id}#tab-connections`):** último dispositivo/IP y tiempo en app/PWA en *Resumen y actividad*, más pestaña dedicada con tarjetas de dispositivos detectados del jugador, filtros propios e historial paginado.
- **Listado maestro (`/merengue/users`):** columna *Último dispositivo / IP*, búsqueda también por IP y filtro por tipo de dispositivo.
- **Retención oportunista sin Cron:** al acceder a `/merengue/connections` (máximo una vez cada 24 horas mediante archivo sello en `smw_core/storage/temporary/telemetry_retention.stamp`) o manualmente vía `POST /merengue/connections/retention` (CSRF + rate limit + auditoría `admin_telemetry_retention_run` solo con conteos, sin IPs ni PII), se anonimizan en lotes de 500 filas las IPs más antiguas que `ip_retention_days` (`/24` en IPv4, `/48` en IPv6) poniendo `ip_address = NULL` y limpiando `users.last_ip_address` obsoletas sin alterar estadísticas ni historial técnico.
- **Privacidad absoluta:** ningún endpoint de jugador (`/api/v1/*`, `/profile`, `/players/*`) expone jamás `ip_address`, `ip_anonymized` ni el historial de conexiones.

---

## 12. Privacidad de menores y uso responsable

De acuerdo con `0_fase.md` (§19 y §29):

- Los datos sensibles (correo electrónico, fecha de cumpleaños privada y edad calculada dinámicamente, última conexión, horas de juego y grafos completos) son visibles **únicamente** en `/merengue` para administradores autenticados y nunca se exponen en perfiles públicos ni en los minijuegos.
- Las métricas de actividad y horas de juego tienen un propósito de soporte técnico, seguridad y supervisión parental/administrativa. No deben utilizarse para generar presión emocional, rankings comparativos ni reproches por tiempo de conexión.
- Las medidas técnicas implementadas no sustituyen el cumplimiento legal aplicable (RGPD / LOPDGDD en España y la UE) ni los consentimientos parentales que correspondan según el uso real de la plataforma.
