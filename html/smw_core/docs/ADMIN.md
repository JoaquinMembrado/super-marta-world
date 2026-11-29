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
- **Auditoría:** los eventos `admin_bootstrap_completed`, `admin_bootstrap_failed`, `admin_login_success`, `admin_login_failed`, `admin_logout`, `admin_user_detail_viewed`, `admin_invitation_graph_viewed`, `admin_friendship_graph_viewed`, `admin_user_suspended`, `admin_user_unsuspended`, `admin_user_moderation_failed`, `admin_user_deleted`, `admin_user_merged_and_deleted` y `admin_user_delete_failed` quedan registrados en `audit_logs` mediante `actor_admin_id`.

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

## 8. Privacidad de menores y uso responsable

De acuerdo con `0_fase.md` (§19 y §29):

- Los datos sensibles (correo electrónico, fecha de cumpleaños privada y edad calculada dinámicamente, última conexión, horas de juego y grafos completos) son visibles **únicamente** en `/merengue` para administradores autenticados y nunca se exponen en perfiles públicos ni en los minijuegos.
- Las métricas de actividad y horas de juego tienen un propósito de soporte técnico, seguridad y supervisión parental/administrativa. No deben utilizarse para generar presión emocional, rankings comparativos ni reproches por tiempo de conexión.
- Las medidas técnicas implementadas no sustituyen el cumplimiento legal aplicable (RGPD / LOPDGDD en España y la UE) ni los consentimientos parentales que correspondan según el uso real de la plataforma.
