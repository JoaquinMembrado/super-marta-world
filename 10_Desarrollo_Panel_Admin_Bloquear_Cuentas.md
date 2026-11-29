# SUPER MARTA WORLD — PROMPT DE DESARROLLO · PANEL `/merengue`: BLOQUEO Y DESBLOQUEO DE CUENTAS DE USUARIO

## Suspensión reversible controlada por administrador, revocación inmediata de sesiones, preservación de progreso y red social, historial en auditoría y confirmación ágil sin migración SQL

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8 y especialista en seguridad web, moderación responsable y privacidad de menores**.

En **Super Marta World**, el modelo de datos de `users` ya contempla el estado `account_status = 'suspended'` (y el panel `/merengue` ya lo filtra y contabiliza en sus KPIs), pero actualmente el administrador **no dispone de ninguna acción en la interfaz web** para bloquear (suspender) una cuenta ni para volver a desbloquearla posteriormente.

Vamos a implementar en `/merengue` un módulo completo, seguro y reversible de **bloqueo indefinido y desbloqueo manual de cuentas de jugadores** que:

- Reutilice el esquema actual **sin añadir migraciones SQL** (`users.account_status = 'suspended'` + `users.session_version` + `auth_refresh_tokens` + `audit_logs`).
- Revoque de forma inmediata todas las sesiones activas y tokens persistentes del usuario bloqueado.
- Preserve íntegramente el progreso de juego, recompensas, amistades e invitaciones en base de datos, pausando el uso de sus invitaciones y ocultando/impidiendo interacciones sociales mientras dure el bloqueo.
- No envíe correos electrónicos al jugador afectado y mantenga mensajes neutros en el acceso.
- Ofrezca una confirmación ágil en `/merengue` (POST exclusivo + CSRF + selector de motivo categorizado + nota breve opcional, sin exigir contraseña del administrador al tratarse de una acción 100% reversible).
- Sea **totalmente compatible y agnóstico** respecto a `09_Desarrollo_Panel_Admin_Eliminar_Cuentas.md`, funcionando sin conflictos tanto si el prompt `09` ya se ha implementado como si todavía no existe en el código.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Propósito humano y bienestar emocional).
- `html/index.php` (registro de rutas, inyección de dependencias y manejo de errores de `/merengue`).
- `html/smw_core/config/config.example.php` (bloques `admin` y `rate_limits`).
- `html/smw_core/database/migrations/002_phase2_users_social.sql`, `003_phase2_session_version.sql`, `005_persistent_auth_tokens.sql` y `007_admin_panel_and_user_analytics.sql` (para confirmar columnas de `users`, `auth_refresh_tokens`, `audit_logs` y `admins`).
- `html/smw_core/app/Services/AuthService.php` (`login()`, `verifyEmail()`, `resendVerification()`, `requestPasswordReset()`, `resetPassword()`, `currentUser()`, `fetchActiveVerifiedUser()`).
- `html/smw_core/app/Security/AuthTokenService.php` (`authenticateRequest()`, `rotateRefreshToken()`, `revokeAllUserTokens()`).
- `html/smw_core/app/Security/SessionManager.php` (`setFlash()`, `pullFlash()`, `resetSession()`) y `Csrf.php`.
- `html/smw_core/app/Services/InvitationService.php` (`validateCode()`, `createInvitation()`).
- `html/smw_core/app/Services/SocialService.php` (`sendRequest()`, `acceptRequestInternal()`, `listFriends()`, `listIncomingRequests()`, `listSentRequests()`).
- `html/smw_core/app/Services/ProfileService.php` (`getPublicProfileByPlayerId()`).
- `html/smw_core/app/Services/AdminAuthService.php`, `AdminAnalyticsService.php`, `AuditLogger.php` y `RateLimiter.php`.
- `html/smw_core/app/Controllers/AdminUsersController.php`.
- `html/smw_core/views/layouts/admin.php`, `html/smw_core/views/admin/users_index.php` y `html/smw_core/views/admin/user_detail.php`.
- `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- `html/smw_core/docs/ADMIN.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js ni librerías externas.
- **CSP estricta (`script-src 'self'`):** está **prohibido** usar `<script>` inline, atributos `onclick="..."` / `onsubmit="..."` o CDNs. Toda interacción progresiva debe vivir en `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- **Sin migración SQL:** reutiliza estrictamente las tablas y columnas existentes (`users.account_status`, `users.session_version`, `users.email_verified_at`, `auth_refresh_tokens`, `audit_logs`, `admins`). No modifiques migraciones existentes ni añadas nuevas tablas/columnas.
- **Compatibilidad agnóstica con el prompt `09` (eliminación de cuentas) y con la evolución `age` / `birth_date`:**
  - Encapsula esta funcionalidad en su propio servicio `AdminAccountModerationService.php` para no colisionar ni depender de `AdminUserManagementService.php` (del prompt `09`).
  - No consultes ni dependas de `users.age` ni de `users.birth_date` en el nuevo servicio.
  - Si `views/layouts/admin.php` ya renderiza mensajes flash desde `SessionManager::pullFlash('admin_flash')` (por haberse implementado antes el prompt `09`), reutilízalo exactamente con el mismo contrato `['type' => 'success'|'error'|'warning', 'message' => string]`; si todavía no existe, impleméntalo con ese mismo contrato para mantener compatibilidad bidireccional con `09`.
- **Cero correos automáticos:** esta funcionalidad **no** debe invocar `Mailer` ni enviar notificaciones por correo electrónico al jugador al bloquear ni al desbloquear su cuenta.
- **Cabeceras y Service Worker:** todas las nuevas rutas bajo `/merengue/*` deben enviar `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`. Confirmar que `/merengue/*` permanece excluido en `html/sw.js`.
- **Aislamiento estricto:** ningún visitante anónimo ni jugador autenticado puede acceder a estas rutas; cualquier acceso sin sesión de administrador válida debe redirigir a `/merengue/login`. Bloquear una cuenta de `users` **nunca** afecta a la tabla `admins` ni destruye `$_SESSION['_smw_admin']`.

---

### 3. ANÁLISIS DEL MODELO DE DATOS, ESTADOS Y EFECTO REAL EN LA PLATAFORMA

Antes de implementar, ten clara la **distinción terminológica y de dominio** del proyecto:

- **Bloqueo administrativo de cuenta (`users.account_status = 'suspended'`):** impide que un jugador acceda o interactúe en la plataforma. Es gestionado exclusivamente desde `/merengue`.
- **Bloqueo social entre jugadores (`user_blocks`):** relación privada jugador-a-jugador gestionada desde `/blocks`. **Nunca** debe confundirse ni mezclarse con el bloqueo administrativo.

Verifica y garantiza el comportamiento exacto en cada subsistema mientras una cuenta está en estado `suspended`:

1. **Autenticación y sesiones activas (`AuthService` y `AuthTokenService`):**
   - `AuthService::login()` ya rechaza `account_status === 'suspended'`, registra `login_blocked_suspended` y devuelve el mensaje neutro **`«Esta cuenta no se encuentra disponible.»`**. Mantener ese mensaje neutro.
   - `AuthService::resendVerification()`, `requestPasswordReset()` y `resetPassword()` ya impiden operar sobre cuentas `suspended` de forma silenciosa/neutra.
   - **Ajuste de coherencia en `AuthService::verifyEmail()`:** actualmente conserva `account_status = 'suspended'` (correcto), pero devuelve un texto que menciona explícitamente que la cuenta está suspendida. Ajústalo a un mensaje neutro coherente (p. ej. **`«Tu correo se ha verificado, pero esta cuenta no se encuentra disponible en este momento.»`**).
   - **Cierre instantáneo multidispositivo:** al bloquear, incrementar `users.session_version = session_version + 1` e invocar `AuthTokenService::revokeAllUserTokens($userId, 'admin_account_suspended', $pdo)` dentro de la misma transacción. Así:
     - Cualquier sesión PHP activa en otro navegador/dispositivo falla de inmediato en `AuthService::currentUser()` (por `fetchActiveVerifiedUser()` y desajuste de `session_version`).
     - Cualquier cookie `SMW_ACCESS` / `SMW_REFRESH` queda revocada al instante en `AuthTokenService::authenticateRequest()` y `rotateRefreshToken()`.
     - Cualquier partida en curso en minijuegos falla en el siguiente `POST /api/v1/game-sessions/heartbeat` o `submit` con `401 UNAUTHENTICATED`.
   - **Protección crítica de `$_SESSION['_smw_admin']` en el mismo navegador:**
     - Al bloquear, si `$_SESSION['_smw_user']['id'] === $userId`, limpiar **exclusivamente** `$_SESSION['_smw_user']` y `$_SESSION['_smw_last_seen_touch'][$userId]` **sin llamar a `resetSession()`**, preservando intacta `$_SESSION['_smw_admin']`.
     - **Refuerzo obligatorio en `AuthService::currentUser()` y `refreshSessionTokens()`:** cuando se invalide la sesión de un jugador (`$user === null`, desajuste de `session_version` o fallo de sincronización de tokens), comprobar si existe una sesión administrativa activa (`isset($_SESSION['_smw_admin'])`). Si existe, limpiar únicamente `$_SESSION['_smw_user']` y `$_SESSION['_smw_last_seen_touch']` en lugar de invocar `$this->sessionManager->resetSession()`, evitando que visitar otra pestaña del sitio cierre la sesión del administrador.
2. **Progreso, partidas y recompensas:**
   - **Se conservan intactos:** no modificar ni eliminar filas en `user_mission_progress`, `user_phase_progress`, `game_sessions`, `user_rewards` ni `user_playtime_daily`.
3. **Invitaciones (`InvitationService`):**
   - **Pausadas sin revocación destructiva:** no cambiar el `status` de las filas en `invitations` a `'revoked'`.
   - `InvitationService::validateCode()` ya comprueba `inviter_status === 'suspended'` y rechaza cualquier código de un creador bloqueado. Al desbloquear la cuenta, sus códigos que sigan vigentes (no caducados ni agotados) volverán a funcionar automáticamente.
4. **Perfil público y red social (`ProfileService` y `SocialService`):**
   - **Conservación de relaciones en BD:** no eliminar filas de `friendships`, `friendship_requests` ni `user_blocks`.
   - `ProfileService::getPublicProfileByPlayerId()` y `SocialService::sendRequest()` ya filtran `account_status = 'active' AND email_verified_at IS NOT NULL`, por lo que nadie puede ver el perfil público de una cuenta bloqueada ni enviarle nuevas solicitudes.
   - **Cierre de brechas reales detectadas en `SocialService.php`:**
     - **`acceptRequestInternal()`:** añadir comprobación explícita de que `requester_user_id` sigue en estado `account_status = 'active' AND email_verified_at IS NOT NULL` antes de aceptar la solicitud pendiente. Si está bloqueada, abortar sin borrar la solicitud devolviendo mensaje neutro (`«Esta solicitud no se puede aceptar en este momento.»`).
     - **`listFriends()`:** añadir `AND u.account_status = 'active'` para que un jugador bloqueado quede temporalmente oculto en la lista de amigos de terceros (evitando enlaces rotos a `/players/{player_id}` y protegiendo el entorno de menores), reapareciendo automáticamente al desbloquearlo sin perder la fecha `friends_since`.
     - **`listIncomingRequests()`:** añadir `AND u.account_status = 'active'` para ocultar temporalmente solicitudes entrantes de cuentas bloqueadas sin borrarlas.
     - (Opcionalmente, `listSentRequests()` puede seguir mostrando el histórico propio o filtrar pendientes de destinatarios `suspended`, sin revelar jamás el motivo ni el estado de bloqueo a otros jugadores).
     - En `/merengue` (`AdminAnalyticsService`), el administrador **sí** sigue viendo la totalidad de amistades, solicitudes y grafos de la cuenta bloqueada (identificada visualmente con su badge/estado `Suspendido`), ya que las filas permanecen intactas en BD.

---

### 4. REGLAS DE NEGOCIO Y MÁQUINA DE ESTADOS (BLOQUEAR Y DESBLOQUEAR)

Crea un servicio dedicado `html/smw_core/app/Services/AdminAccountModerationService.php` (namespace `SMW\Services`) que encapsule la lectura del estado/historial de moderación y las transiciones atómicas de bloqueo y desbloqueo.

#### 4.1. Inspección de contexto de moderación (`getModerationContext(int $userId)`)
Para alimentar la ficha del jugador (`/merengue/users/{id}`), devolver:
- **Estado actual de la cuenta:** `user_id`, `player_id`, `nickname`, `account_status`, `email_verified_at`, indicador booleano `is_suspended` (`account_status === 'suspended'`).
- **Estado que se restauraría al desbloquear (`restore_status`):**
  - `'active'` si `email_verified_at !== null`.
  - `'pending_verification'` si `email_verified_at === null`.
- **Sesiones activas vigentes (`active_sessions_count`):** `COUNT(DISTINCT family_id)` en `auth_refresh_tokens` donde `user_id = :uid AND revoked_at IS NULL AND rotated_at IS NULL AND expires_at > UTC_TIMESTAMP()` (con degradación controlada a `0` si la tabla no existiera).
- **Códigos de invitación vigentes que quedarían en pausa (`active_invitations_count`):** `COUNT(*)` en `invitations` donde `inviter_user_id = :uid AND status = 'active' AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())`.
- **Aviso contextual de última cuenta activa (`is_last_active_user`):** `true` si la cuenta actual está `'active'` y `SELECT COUNT(*) FROM users WHERE account_status = 'active'` es `<= 1`. **Nota:** al ser el bloqueo reversible desde `/merengue`, este indicador muestra una advertencia visible al administrador, pero **no** bloquea la acción si necesita inhabilitar de urgencia la única cuenta activa.
- **Bloqueo vigente (`current_suspension`, solo si `is_suspended === true`):** último evento `admin_user_suspended` en `audit_logs` para `target_type = 'user'` y `target_id = (string) $userId` (con `LEFT JOIN admins a ON a.id = al.actor_admin_id` para obtener `admin_display_name`), decodificando de forma segura `metadata_json` (`reason_code`, `reason_label`, `reason_note`, `previous_status`) y formateando `created_at` en zona horaria configurada (`Europe/Madrid`).
- **Historial reciente de moderación (`history`):** últimos 10 eventos de `audit_logs` para ese usuario donde `target_type = 'user'`, `target_id = (string) $userId` y `action IN ('admin_user_suspended', 'admin_user_unsuspended')`, ordenados por `id DESC`, con fecha formateada, acción legible, etiqueta del motivo, nota breve y nombre del administrador responsable (con fallback seguro si `actor_admin_id` es nulo).

#### 4.2. Bloquear cuenta (`suspendUser(int $userId, int $adminId, string $reasonCode, string $reasonNote = '', ?string $ipAddress = null)`)
Dentro de una **única transacción atómica**:
1. Validar `$reasonCode` contra la lista blanca de motivos de bloqueo (§5.3) y sanear/recortar `$reasonNote` (máx. 240 caracteres).
2. Bloquear la fila del usuario con `SELECT id, player_id, nickname, account_status, email_verified_at, session_version FROM users WHERE id = :id FOR UPDATE`.
3. Si el usuario no existe → rollback y error controlado (`NOT_FOUND`).
4. Si `account_status === 'suspended'` → rollback y respuesta controlada idempotente (`ALREADY_SUSPENDED`, sin error grave ni registro duplicado de bloqueo).
5. Calcular cuántas familias/tokens vigentes en `auth_refresh_tokens` se van a revocar (para trazabilidad en auditoría).
6. Actualizar usuario:
   ```sql
   UPDATE users
   SET account_status = 'suspended',
       session_version = session_version + 1,
       updated_at = UTC_TIMESTAMP()
   WHERE id = :id
   ```
7. Revocar todos los refresh tokens activos del usuario dentro de la misma transacción:
   - `$this->authTokens->revokeAllUserTokens($userId, 'admin_account_suspended', $pdo);`
8. Confirmar transacción (`COMMIT`).
9. **Limpieza segura de sesión local en el mismo navegador:** si `session_status() === PHP_SESSION_ACTIVE` y `(int) ($_SESSION['_smw_user']['id'] ?? 0) === $userId`, eliminar únicamente `$_SESSION['_smw_user']` y `$_SESSION['_smw_last_seen_touch'][$userId]` **sin llamar a `resetSession()`**.
10. Registrar evento de auditoría `admin_user_suspended` vía `AuditLogger::logAdmin()` (§5.4).

#### 4.3. Desbloquear cuenta (`unsuspendUser(int $userId, int $adminId, string $reasonCode, string $reasonNote = '', ?string $ipAddress = null)`)
Dentro de una **única transacción atómica**:
1. Validar `$reasonCode` contra la lista blanca de motivos de desbloqueo (§5.3) y sanear/recortar `$reasonNote` (máx. 240 caracteres).
2. Bloquear la fila del usuario con `SELECT id, player_id, nickname, account_status, email_verified_at FROM users WHERE id = :id FOR UPDATE`.
3. Si el usuario no existe → rollback y error controlado (`NOT_FOUND`).
4. Si `account_status !== 'suspended'` → rollback y respuesta controlada idempotente (`NOT_SUSPENDED`).
5. **Regla estricta de restauración (nunca omitir verificación de correo):**
   - `$restoredStatus = ($user['email_verified_at'] !== null) ? 'active' : 'pending_verification';`
6. Actualizar usuario:
   ```sql
   UPDATE users
   SET account_status = :status,
       updated_at = UTC_TIMESTAMP()
   WHERE id = :id
   ```
   *(No se restauran tokens antiguos; el jugador deberá iniciar sesión de nuevo con sus credenciales habituales).*
7. Confirmar transacción (`COMMIT`).
8. Registrar evento de auditoría `admin_user_unsuspended` vía `AuditLogger::logAdmin()` (§5.4).

---

### 5. SEGURIDAD, CONFIRMACIÓN ÁGIL, RATE LIMITING Y AUDITORÍA

1. **Prohibido mutar estado por `GET`:**
   - `POST /merengue/users/{id}/suspend` ejecuta el bloqueo.
   - `POST /merengue/users/{id}/unsuspend` ejecuta el desbloqueo.
   - Ambas rutas exigen sesión de administrador válida (`AdminAuthService::currentAdmin()`) y responden mediante patrón **PRG (Post/Redirect/Get)** redirigiendo a `/merengue/users/{id}#account-moderation` (o a la ruta de retorno validada dentro de `/merengue/` si procede) con mensaje flash en `SessionManager::setFlash('admin_flash', ...)`.
2. **Confirmación ágil y segura en ambos `POST`:**
   - **Barrera 1 — CSRF obligatorio:** validar token con `Csrf::validate()`.
   - **Barrera 2 — Motivo categorizado obligatorio (`reason_code`):** lista blanca estricta (sin exigir contraseña del administrador ni escribir el `player_id`, dado que la acción es 100% reversible).
   - **Validación de `id`:** entero positivo estricto (`ctype_digit` y `> 0`).
3. **Catálogo de motivos (lista blanca estricta en servidor):**
   - **Motivos para bloquear (`suspend`):**
     - `safety_precaution` — Precaución de seguridad / protección de menores
     - `inappropriate_behavior` — Comportamiento inapropiado o incumplimiento de normas
     - `account_compromise` — Sospecha de acceso no autorizado / cuenta comprometida
     - `family_guardian_request` — Solicitud de la familia o tutor/a
     - `temporary_pause` — Pausa preventiva / revisión administrativa
     - `other` — Otro motivo
   - **Motivos para desbloquear (`unsuspend`):**
     - `review_completed` — Revisión completada / incidencia resuelta
     - `family_guardian_request` — Solicitud de la familia o tutor/a
     - `precaution_lifted` — Fin de pausa preventiva
     - `error_correction` — Bloqueo aplicado por error
     - `other` — Otro motivo
   - Campo opcional `reason_note` en ambos casos (texto plano recortado, máx. 240 caracteres, sin saltos de línea de control; mostrar texto de ayuda recordando **no introducir datos personales de menores**).
4. **Rate limiting (`admin_user_moderation`):**
   - Añadir la clave `'admin_user_moderation' => ['max_hits' => 30, 'window_seconds' => 600, 'block_seconds' => 300]` en `html/smw_core/config/config.example.php` (pasando valores por defecto seguros al invocar `RateLimiter` por si `config.local.php` aún no incluye la clave).
5. **Auditoría con minimización de PII (`0_fase.md` §19 y §29):**
   - Registrar siempre vía `AuditLogger::logAdmin((int) $admin['id'], ...)`:
     - `admin_user_suspended`
     - `admin_user_unsuspended`
     - `admin_user_moderation_failed` (errores de validación, CSRF inválido o rate limit)
   - **Regla estricta de privacidad:** en `metadata_json` **NUNCA** almacenar `email`, `age`, `birth_date`, contraseñas ni tokens. Almacenar únicamente:
     - `user_id`, `player_id`
     - `previous_status`, `new_status`
     - `reason_code`, `reason_note` (si no está vacío)
     - En bloqueo: `revoked_active_sessions` (entero) y `new_session_version` (entero).
     - En desbloqueo: `email_verified` (booleano).

---

### 6. INTERFAZ DE USUARIO Y FLUJO UX EN `/merengue`

Mantener la estética limpia, sobria y responsive actual (`smw-admin.css`), 100% compatible con móvil, tablet y escritorio y con la CSP vigente (`script-src 'self'`):

1. **Soporte compartido de mensajes Flash (`views/layouts/admin.php`):**
   - Mostrar banner accesible (`role="status"` / `role="alert"`) arriba de `<main>` cuando exista `adminFlash` (`SessionManager::pullFlash('admin_flash')`), con variantes visuales `success`, `warning` y `error`.
   - Si el prompt `09` ya añadió este bloque con la clave `admin_flash`, reutilizarlo sin duplicarlo.
2. **Ficha del jugador (`views/admin/user_detail.php`) — Tarjeta «Moderación y estado de acceso»:**
   - Añadir al final de la pestaña *Resumen y actividad* (justo encima de la «Zona de peligro · Eliminar cuenta» si el prompt `09` está presente) una tarjeta diferenciada (`<article id="account-moderation" class="adm-card adm-mt-md adm-moderation-card ...">`).
   - **Cuando la cuenta NO está bloqueada (`active` o `pending_verification`):**
     - Mostrar estado actual y un resumen breve y transparente del efecto del bloqueo: *«Se cerrarán de inmediato sus sesiones activas (X dispositivos) y se pausarán sus invitaciones vigentes (Y). Su progreso, recompensas y amistades se conservarán intactos y podrás desbloquearla en cualquier momento.»*
     - Si `is_last_active_user === true`, mostrar un aviso visual destacado (`adm-alert adm-alert--warning`) advirtiendo que es la única cuenta activa actualmente.
     - Contenedor desplegable nativo o controlado vía `data-*` desde `smw-admin.js` (funcional también sin JS mediante `<details class="adm-moderation-disclosure">` con `<summary class="adm-btn adm-btn-warning">Bloquear cuenta…</summary>`):
       - Formulario `POST /merengue/users/{id}/suspend` con `<?= $csrfField ?>`.
       - Selector obligatorio `name="reason_code"` (lista blanca de motivos de bloqueo).
       - Campo opcional `name="reason_note"` (`maxlength="240"`, ayuda anti-PII).
       - Botón de envío **«Confirmar bloqueo de cuenta»** (`adm-btn adm-btn-danger` o `adm-btn-warning`).
   - **Cuando la cuenta SÍ está bloqueada (`suspended`):**
     - Resaltar visualmente la tarjeta (`adm-moderation-card--suspended`) y mostrar un banner informativo en la cabecera o dentro de la tarjeta indicando:
       - Estado: **Cuenta bloqueada (acceso suspendido)**.
       - Detalle del último bloqueo (desde `current_suspension` si existe en `audit_logs`): fecha/hora (`Europe/Madrid`), administrador, motivo legible y nota breve (si la hay).
       - Estado al que volverá tras desbloquear: **«Activo»** si ya verificó su correo, o **«Pendiente de verificación»** si aún no lo ha verificado.
     - Formulario `POST /merengue/users/{id}/unsuspend` (visible o desplegable de forma ágil) con `<?= $csrfField ?>`:
       - Selector obligatorio `name="reason_code"` (lista blanca de motivos de desbloqueo).
       - Campo opcional `name="reason_note"` (`maxlength="240"`).
       - Botón **«Desbloquear cuenta»** (`adm-btn adm-btn-success` o `adm-btn-primary`).
   - **Historial reciente de moderación (en la misma tarjeta):**
     - Si `history` tiene entradas, mostrar una tabla/lista compacta con los últimos 10 eventos (Fecha, Acción con badge `Bloqueada` / `Desbloqueada`, Motivo + nota, Admin). Si está vacío, texto discreto *«Sin bloqueos ni desbloqueos registrados.»*
3. **Listado maestro (`views/admin/users_index.php`):**
   - En la columna *Acciones rápidas*, añadir un enlace contextual discreto que navega a la sección de moderación de la ficha (nunca mutación directa en la tabla):
     - Si `account_status !== 'suspended'`: enlace `Bloquear` (`adm-btn adm-btn-warning-ghost adm-btn-xs`) hacia `/merengue/users/{id}#account-moderation`.
     - Si `account_status === 'suspended'`: enlace `Desbloquear` (`adm-btn adm-btn-success-ghost adm-btn-xs`) hacia `/merengue/users/{id}#account-moderation`.
   - Confirmar que el filtro `Estado = Suspendidos` y el KPI superior `Suspendidos` reflejan el cambio al instante y permiten localizar rápidamente todas las cuentas bloqueadas.
4. **Mejora progresiva en `html/assets/js/smw-admin.js`:**
   - Si la URL contiene el hash `#account-moderation`, asegurar que la pestaña `tab-overview` esté activa, hacer scroll suave a `#account-moderation` y abrir automáticamente el `<details>` del formulario de bloqueo/desbloqueo si está cerrado.
   - Evitar envíos dobles accidentales deshabilitando el botón tras `submit` válido (sin impedir validación HTML5 nativa ni sustituir la validación obligatoria en servidor).

---

### 7. ARQUITECTURA DE ARCHIVOS ESPERADA

Organiza los cambios siguiendo exactamente las convenciones del proyecto y manteniendo compatibilidad limpia con el prompt `09`:

- **Nuevo servicio:**
  - `html/smw_core/app/Services/AdminAccountModerationService.php` (`getModerationContext()`, `suspendUser()`, `unsuspendUser()`, catálogos de motivos y lectura segura de `audit_logs` con `admins`).
- **Ajustes puntuales en servicios existentes:**
  - `html/smw_core/app/Services/AuthService.php`:
    - Alinear el mensaje de `verifyEmail()` para cuentas `suspended` a texto neutro coherente.
    - Proteger `$_SESSION['_smw_admin']` cuando `currentUser()` / `refreshSessionTokens()` invaliden una sesión de jugador en el mismo navegador.
  - `html/smw_core/app/Services/SocialService.php`:
    - Validar `account_status = 'active' AND email_verified_at IS NOT NULL` del remitente en `acceptRequestInternal()`.
    - Filtrar `AND u.account_status = 'active'` en `listFriends()` y `listIncomingRequests()` para ocultar temporalmente cuentas bloqueadas sin borrar relaciones en BD.
- **Controladores y rutas:**
  - `html/smw_core/app/Controllers/AdminUsersController.php`: inyectar `AdminAccountModerationService`, `RateLimiter` y `SessionManager` (reutilizando `RateLimiter` y `SessionManager` si ya existen por `09`); pasar `moderation` en `show()` y `adminFlash` en `renderAdmin()`; añadir `suspend(Request $request, array $params)` y `unsuspend(Request $request, array $params)`.
  - `html/index.php`: instanciar `AdminAccountModerationService` (inyectando `Database`, `AuthTokenService`, `AuditLogger`, `Config`), pasarlo a `AdminUsersController` y registrar:
    - `POST /merengue/users/{id}/suspend`
    - `POST /merengue/users/{id}/unsuspend`
- **Vistas y activos estáticos (CSP-compliant):**
  - `html/smw_core/views/layouts/admin.php` (renderizado de banner `adminFlash`, compatible/compartido con el prompt `09`).
  - `html/smw_core/views/admin/user_detail.php` (tarjeta «Moderación y estado de acceso» + historial de bloqueos/desbloqueos).
  - `html/smw_core/views/admin/users_index.php` (enlace rápido contextual `Bloquear` / `Desbloquear` hacia `/merengue/users/{id}#account-moderation`).
  - `html/assets/css/smw-admin.css` (estilos de alertas flash, tarjeta de moderación, variantes warning/success y tabla de historial).
  - `html/assets/js/smw-admin.js` (apertura automática del panel en `#account-moderation` y protección frente a doble envío sin inline JS).
- **Configuración y documentación:**
  - `html/smw_core/config/config.example.php` (añadir `rate_limits.admin_user_moderation`).
  - `html/smw_core/docs/ADMIN.md` (nueva sección documentando el procedimiento de bloqueo/desbloqueo de cuentas, diferencia frente a `user_blocks`, preservación de progreso/amistades, restauración de estado según verificación de correo y auditoría).

---

### 8. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y documenta explícitamente:

1. **Sintaxis PHP (`php -l`)** sin errores ni advertencias en todos los archivos PHP nuevos o modificados.
2. **Aislamiento y seguridad:**
   - Un visitante anónimo o jugador autenticado recibe redirección a `/merengue/login` al intentar enviar `POST /merengue/users/{id}/suspend` o `/unsuspend`.
   - `GET /merengue/users/{id}/suspend` o `/unsuspend` responde `405 Method Not Allowed` (nunca altera la BD).
   - `POST` sin token CSRF válido o con `reason_code` fuera de la lista blanca **no modifica ninguna fila** y registra `admin_user_moderation_failed`.
   - Cero `<script>` inline, cero atributos `onclick`/`onsubmit` y 100% compatible con `script-src 'self'`.
   - Cabeceras `Cache-Control: no-store...` y `X-Robots-Tag: noindex, nofollow` presentes en las respuestas y redirecciones.
   - Si el administrador tenía abierta en el mismo navegador la sesión del jugador bloqueado, `$_SESSION['_smw_admin']` permanece intacta incluso al navegar de vuelta a `/` o `/merengue`.
3. **Comportamiento funcional completo del bloqueo y desbloqueo:**
   - **Revocación inmediata:** tras bloquear a un jugador con sesión abierta en otro navegador/dispositivo (con cookies `SMW_ACCESS` / `SMW_REFRESH` y partida en curso), su siguiente petición web o heartbeat/submit API falla de inmediato y cierra su sesión; sus filas en `auth_refresh_tokens` quedan con `revoked_at IS NOT NULL` y `revoked_reason = 'admin_account_suspended'`, y `users.session_version` aumenta en 1.
   - **Mensajes neutros y cero emails:** al intentar hacer login, reenviar verificación, recuperar contraseña o verificar correo estando bloqueado, no se revela el motivo interno ni se envía ningún correo al bloquear/desbloquear.
   - **Preservación y pausa:** el progreso de misiones/fases, sellos, tiempo de juego, amistades e invitaciones siguen intactos en BD; durante el bloqueo, sus códigos de invitación son rechazados en el registro, su perfil público no es accesible, desaparece temporalmente de las listas de amigos/solicitudes entrantes de terceros y no se puede aceptar una solicitud pendiente suya.
   - **Restauración exacta al desbloquear:**
     - Una cuenta bloqueada con `email_verified_at IS NOT NULL` vuelve a `active`, recupera visibilidad en amigos y sus códigos de invitación vigentes vuelven a ser aceptados; el jugador puede iniciar sesión nuevamente con su contraseña.
     - Una cuenta bloqueada con `email_verified_at IS NULL` vuelve a `pending_verification` (**nunca** a `active` sin verificar su correo).
   - **Idempotencia:** intentar bloquear una cuenta ya bloqueada o desbloquear una cuenta activa devuelve aviso controlado sin corromper `session_version` ni duplicar registros.
4. **Privacidad y trazabilidad en auditoría:**
   - `audit_logs` registra `admin_user_suspended` y `admin_user_unsuspended` con `actor_admin_id` correcto, sin `email`, `age`/`birth_date`, contraseñas ni tokens en `metadata_json`, y el historial se muestra correctamente en la ficha `/merengue/users/{id}`.
5. **Compatibilidad y no regresión:**
   - Funciona sin ninguna migración SQL adicional, es compatible tanto antes como después de aplicar `09_Desarrollo_Panel_Admin_Eliminar_Cuentas.md` y no rompe el flujo normal de jugadores, invitaciones, amistades, grafos ni minijuegos.
