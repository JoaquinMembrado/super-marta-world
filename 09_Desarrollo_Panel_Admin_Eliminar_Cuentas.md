# SUPER MARTA WORLD — PROMPT DE DESARROLLO · PANEL `/merengue`: ELIMINACIÓN SEGURA DE CUENTAS DE USUARIO

## Baja definitiva controlada por administrador, previsualización de impacto, transferencia opcional de linaje y amistades, triple confirmación y auditoría con minimización de PII

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8 y especialista en seguridad web, integridad relacional y privacidad de menores**.

En **Super Marta World**, el panel de administración `/merengue` ya ofrece analítica completa de usuarios, telemetría de conexión, horas de juego y grafos interactivos de invitaciones y amistades, pero todavía no permite al administrador **eliminar cuentas de jugadores** desde la interfaz web (hasta ahora requería scripts manuales por CLI/SQL como `html/smw_core/scripts/merge_and_delete_accounts.php`).

Vamos a implementar en `/merengue` un módulo completo y seguro de **eliminación de cuentas de jugadores** que cubra tanto la **eliminación limpia** (cuentas duplicadas sin uso, cuentas de prueba, registros sin verificar o solicitudes de baja/supresión RGPD) como la **eliminación con transferencia previa de linaje de invitaciones —y opcionalmente amistades— a otra cuenta receptora**, garantizando integridad referencial total en MySQL 8, protección frente a borrados accidentales y estricto respeto a la privacidad de menores.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Privacidad y bienestar emocional).
- `html/index.php` (registro de rutas y manejo de errores de `/merengue`).
- `html/smw_core/config/config.example.php` (bloques `admin` y `rate_limits`).
- `html/smw_core/database/migrations/002_phase2_users_social.sql`, `004_phase3_worlds_missions_games.sql`, `005_persistent_auth_tokens.sql` y `007_admin_panel_and_user_analytics.sql` (para verificar todas las claves foráneas que apuntan a `users.id`).
- `html/smw_core/scripts/merge_and_delete_accounts.php` (referencia ya probada de las reglas SQL de transferencia de linaje, invitaciones, amistades canónicas y bloqueos).
- `html/smw_core/app/Services/AdminAuthService.php`, `AdminAnalyticsService.php`, `AuditLogger.php`, `AuthService.php`, `RateLimiter.php` y `NotificationService.php`.
- `html/smw_core/app/Security/SessionManager.php`, `Csrf.php`, `PasswordHasher.php` y `AuthTokenService.php`.
- `html/smw_core/app/Controllers/AdminUsersController.php` y `AdminAuthController.php`.
- `html/smw_core/views/layouts/admin.php`, `html/smw_core/views/admin/users_index.php` y `html/smw_core/views/admin/user_detail.php`.
- `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- `html/smw_core/docs/ADMIN.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js ni librerías externas.
- **CSP estricta (`script-src 'self'`):** está **prohibido** usar `<script>` inline, atributos `onclick="..."` / `onsubmit="..."` o CDNs. Toda mejora progresiva de interfaz debe vivir en `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- **Sin migración SQL obligatoria:** el esquema actual (tras migración `007`) ya contiene todas las tablas, FKs y `audit_logs.actor_admin_id`. No modifiques migraciones existentes ni añadas cambios de esquema innecesarios; resuelve toda la integridad transaccional en PHP + MySQL 8.
- **Compatibilidad agnóstica con la evolución de `users` (`age` / `birth_date`):** el nuevo servicio de eliminación **no debe consultar ni depender** de la columna `age` ni de `birth_date`, de modo que funcione sin errores tanto antes como después de aplicar la migración `008_replace_age_with_birth_date.sql`.
- **Cabeceras y Service Worker:** todas las nuevas rutas bajo `/merengue/*` deben enviar `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`. Confirmar que `/merengue/*` sigue excluido en `html/sw.js`.
- **Aislamiento estricto:** ningún visitante anónimo ni jugador autenticado puede acceder a estas rutas; las rutas HTML redirigen a `/merengue/login` y cualquier endpoint JSON responde `401 UNAUTHENTICATED`. Eliminar una cuenta de `users` **nunca** afecta a la tabla `admins` ni cierra `$_SESSION['_smw_admin']`.

---

### 3. ANÁLISIS RELACIONAL E INTEGRIDAD EN BASE DE DATOS

Antes de borrar una fila en `users`, ten presentes **todas** las dependencias reales del esquema MySQL 8:

1. **Dependencias con limpieza automática (`ON DELETE CASCADE`):**
   - `email_verification_tokens`, `password_reset_tokens`, `auth_refresh_tokens`
   - `user_mission_progress`, `user_phase_progress`, `game_sessions`, `user_rewards`, `user_playtime_daily`
   - `friendships`, `friendship_requests`, `user_blocks`, `notifications`
2. **Dependencias con desvinculación automática (`ON DELETE SET NULL`):**
   - `users.invited_by_user_id` (los invitados directos pasarían a `NULL` si no se reasignan)
   - `audit_logs.actor_user_id` (conserva íntegro el histórico de auditoría del sistema)
3. **TRAMPA CRÍTICA DE INTEGRIDAD REFERENCIAL (`ON DELETE RESTRICT`):**
   - `invitations.inviter_user_id` tiene `ON DELETE CASCADE` sobre `users.id`, pero **`invitation_uses.invitation_id` tiene `ON DELETE RESTRICT` sobre `invitations.id`** (`fk_inv_uses_invitation` en `002_phase2_users_social.sql`).
   - En consecuencia, un `DELETE FROM users WHERE id = :id` directo **fallará con error MySQL 1451 (`SQLSTATE[23000]`)** siempre que el usuario haya creado al menos un código de invitación que otro jugador haya utilizado.
   - El servicio de eliminación debe resolver esta restricción explícitamente dentro de la transacción atómica según el modo elegido (ver §4).
4. **Invalidación de sesiones activas del jugador eliminado:**
   - Al borrarse el usuario y en cascada sus filas de `auth_refresh_tokens`, tanto `AuthService::currentUser()` como `AuthTokenService::authenticateRequest()` invalidarán automáticamente sus cookies `SMW_ACCESS` / `SMW_REFRESH` en la siguiente petición desde cualquier dispositivo.
   - **Caso borde en el mismo navegador:** si el administrador tenía también abierta una sesión de jugador correspondiente al usuario recién eliminado (`$_SESSION['_smw_user']['id'] === $deletedUserId`), limpiar **exclusivamente** `$_SESSION['_smw_user']` (y `$_SESSION['_smw_last_seen_touch'][$deletedUserId]` si existe) **sin llamar a `resetSession()`**, para no cerrar `$_SESSION['_smw_admin']`.
5. **Notificaciones de otros usuarios (`notifications`):**
   - Las notificaciones de otros jugadores almacenan datos en `payload_json` (sin FK al actor). En el mismo proceso transaccional (o con degradación segura si no hay coincidencias), eliminar las notificaciones no leídas de tipo `friendship_received` dirigidas a terceros cuyo `JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.actor_player_id')) = :deleted_player_id`, evitando que otros jugadores reciban solicitudes huérfanas de una cuenta que ya no existe.

---

### 4. REGLAS DE NEGOCIO Y MODOS DE ELIMINACIÓN

Crea un servicio dedicado `html/smw_core/app/Services/AdminUserManagementService.php` (namespace `SMW\Services`) que encapsule toda la lógica de inspección previa y eliminación atómica.

#### 4.1. Previsualización previa de impacto (`getDeletionImpact(int $userId)`)
Antes de permitir la eliminación, calcular y devolver un informe exacto para mostrar al administrador:
- **Identidad de la cuenta:** `id`, `player_id`, `nickname`, `email`, `account_status`, `avatar_url`, `created_at`, `last_seen_at`, `total_play_seconds` (formateado), indicador `is_root_account` (`invited_by_user_id === null`) y datos del invitador directo si existe (`inviter`).
- **Datos propios que se borrarán irreversiblemente:**
  - N.º de sesiones de juego (`game_sessions`), misiones con progreso (`user_mission_progress`), fases completadas (`user_phase_progress`), recompensas/sellos (`user_rewards`), días con actividad (`user_playtime_daily`), tokens activos (`auth_refresh_tokens` vigentes) y notificaciones propias (`notifications`).
- **Impacto en terceros:**
  - N.º total de **invitados directos** (`users.invited_by_user_id = :uid`) y una muestra de hasta 10 (con `id`, `player_id`, `nickname`, `account_status`).
  - N.º de **códigos de invitación creados** (`invitations.inviter_user_id = :uid`) y cuántos **usos históricos de terceros** dependen de esos códigos (`invitation_uses` con `invited_user_id <> :uid`).
  - N.º de **amistades activas** (`friendships`), **solicitudes pendientes** (`friendship_requests.status = 'pending'`) y **bloqueos** (`user_blocks`).
- **Guardas y alertas contextuales:**
  - `is_last_user`: `true` si `SELECT COUNT(*) FROM users` es `<= 1` (en este caso, **bloquear la eliminación** con mensaje claro: no se puede dejar la plataforma sin ninguna cuenta capaz de generar invitaciones).
  - `has_invitation_impact`: `true` si tiene invitados directos o códigos usados por terceros.
  - `recommended_mode`: `'transfer'` si `has_invitation_impact` es `true`; `'clean'` en caso contrario.
  - `suggested_target_user`: el invitador directo si existe; si la cuenta es raíz y tiene impacto, sugerir (sin obligar) otro usuario activo más antiguo.
  - **Lista de cuentas receptoras elegibles** (`listTransferTargets(int $excludeUserId)`): resto de cuentas en `users` (`id <> :exclude`, priorizando `account_status = 'active'`) con `id`, `player_id`, `nickname`, `account_status` e `invited_count` para poblar el selector del formulario.

#### 4.2. Modo A — Eliminación limpia (`mode = 'clean'`)
Pensado para cuentas de prueba, cuentas `pending_verification`, cuentas sin descendencia o peticiones de supresión completa (RGPD / familiar) donde **no** se desea fusionar con otro jugador:
1. Abrir transacción y bloquear con `SELECT id, player_id, nickname, invited_by_user_id FROM users WHERE id = :id FOR UPDATE` (verificar además `COUNT(*) > 1`).
2. Si el usuario tiene invitados directos, sus `users.invited_by_user_id` pasarán a `NULL` (cuentas independientes/raíz).
3. Para respetar la FK `fk_inv_uses_invitation` (`ON DELETE RESTRICT`) sin provocar error 1451:
   - Eliminar `invitation_uses` donde `invited_user_id = :uid` **o** `inviter_user_id = :uid` **o** `invitation_id IN (SELECT id FROM invitations WHERE inviter_user_id = :uid)`.
   - Eliminar `invitations` donde `inviter_user_id = :uid`.
4. Limpiar notificaciones pendientes `friendship_received` de terceros que referencien al `player_id` eliminado (§3.5).
5. Ejecutar `DELETE FROM users WHERE id = :uid`.
6. Confirmar transacción (`COMMIT`) y registrar evento de auditoría `admin_user_deleted`.

#### 4.3. Modo B — Transferir linaje (y opcionalmente amistades) y eliminar (`mode = 'transfer'`)
Basado en la lógica probada de `html/smw_core/scripts/merge_and_delete_accounts.php`, generalizado y reforzado:
- Requiere un `target_user_id` válido existente en `users` y estrictamente distinto de `source_user_id`.
- Acepta un indicador booleano opcional `transfer_friendships` (`false` por defecto; marcado solo cuando el administrador quiere fusionar dos cuentas de la misma persona).
- Dentro de una **única transacción atómica**:
  1. **Bloqueo ordenado anti-deadlock:** bloquear ambas filas en `users` en orden ascendente de ID (`SELECT id, player_id, nickname, invited_by_user_id FROM users WHERE id IN (?, ?) ORDER BY id ASC FOR UPDATE`). Verificar que existen ambos usuarios y que `COUNT(*) > 1`.
  2. **Guarda anti-ciclos completa en el árbol de invitaciones (OBLIGATORIA):**
     - Antes de reasignar `invited_by_user_id`, recorrer en PHP la cadena ascendente de ancestros de `target_user_id` (límite defensivo 100 niveles).
     - Si `source_user_id` aparece en cualquier nivel de los ancestros de `target_user_id` (no solo como padre directo, también como abuelo/bisabuelo):
       - Reenganchar al **hijo directo de `source_user_id` que forma parte de esa cadena hacia `target_user_id`** (que puede ser el propio `target_user_id` o un ancestro intermedio) al padre original de `source_user_id` (`source.invited_by_user_id`, o `NULL` si `source` era raíz).
       - De este modo, al reasignar el resto de invitados directos de `source_user_id` hacia `target_user_id`, **es matemáticamente imposible crear un ciclo** en el grafo de invitaciones.
  3. **Reasignación de linaje e invitaciones:**
     - `UPDATE users SET invited_by_user_id = :target, updated_at = UTC_TIMESTAMP() WHERE invited_by_user_id = :source AND id NOT IN (:source, :target, :cycle_guard_id)` (excluyendo el nodo reenganchado por la guarda anti-ciclos si aplica).
     - `UPDATE invitations SET inviter_user_id = :target WHERE inviter_user_id = :source`.
     - `UPDATE invitation_uses SET inviter_user_id = :target WHERE inviter_user_id = :source AND invited_user_id NOT IN (:source, :target)`.
     - Limpiar `invitation_uses` donde `invited_user_id = :source`, y eliminar cualquier fila donde `invited_user_id = :target AND inviter_user_id = :source` (evitar auto-invitación del receptor).
  4. **Transferencia opcional de red social (solo si `transfer_friendships === true`):**
     - Migrar `friendships` hacia `:target` con `INSERT IGNORE`, preservando orden canónico (`LEAST(:target, other_id)`, `GREATEST(:target, other_id)`), conservando `MIN(created_at)`, excluyendo auto-amistad y excluyendo cualquier jugador que tenga un bloqueo activo con `:target` en `user_blocks` (en cualquiera de las dos direcciones).
     - Migrar `friendship_requests` con `status = 'pending'` (salientes y entrantes) hacia `:target`, evitando duplicados, conflictos con amistades ya existentes o bloqueos en `user_blocks`.
     - Cancelar solicitudes pendientes obsoletas de `:target` con usuarios que hayan pasado a ser amigos en el paso anterior.
  5. Limpiar notificaciones pendientes `friendship_received` de terceros que referencien al `player_id` eliminado (§3.5).
  6. Ejecutar `DELETE FROM users WHERE id = :source AND id <> :target`.
  7. Confirmar transacción (`COMMIT`) y registrar evento de auditoría `admin_user_merged_and_deleted`.

---

### 5. SEGURIDAD, TRIPLE CONFIRMACIÓN Y AUDITORÍA

1. **Prohibido borrar por `GET`:**
   - `GET /merengue/users/{id}/delete` únicamente muestra la página de análisis de impacto y confirmación.
   - `POST /merengue/users/{id}/delete` ejecuta la operación tras superar todas las validaciones.
2. **Triple barrera de seguridad en `POST /merengue/users/{id}/delete`:**
   - **Barrera 1 — CSRF:** validar token con `Csrf::validate()`.
   - **Barrera 2 — Confirmación textual inequívoca:** el administrador debe introducir manualmente el `player_id` exacto del usuario a eliminar (ej. `SMW-7K4P9X`; comparar en servidor tras `strtoupper(trim(...))` con `hash_equals`).
   - **Barrera 3 — Reautenticación del administrador:** exigir la contraseña actual del administrador en sesión y validarla en `AdminAuthService::verifyCurrentAdminPassword(int $adminId, string $password): bool` contra `admins.password_hash` mediante `PasswordHasher::verify()`. Esto protege frente a sesiones administrativas desatendidas.
3. **Rate limiting (`admin_user_delete`):**
   - Añadir la clave `'admin_user_delete' => ['max_hits' => 10, 'window_seconds' => 600, 'block_seconds' => 900]` en `html/smw_core/config/config.example.php` (y pasar valores por defecto seguros al invocar `RateLimiter` por si `config.local.php` no tiene aún esa clave).
   - Aplicar también límite en fallos de contraseña del administrador para evitar fuerza bruta sobre el campo de reautenticación.
4. **Motivo categorizado (para trazabilidad administrativa):**
   - Selector obligatorio de motivo con lista blanca estricta:
     - `duplicate_account` — Cuenta duplicada
     - `user_or_guardian_request` — Solicitud de baja del usuario / familia (RGPD)
     - `test_account` — Cuenta de prueba
     - `unverified_stale` — Registro sin verificar / inactivo
     - `moderation_safety` — Moderación / seguridad
     - `other` — Otro motivo
   - Campo opcional `reason_note` (texto breve máx. 240 caracteres, recortado y saneado; mostrar ayuda recordando no incluir datos personales de menores).
5. **Auditoría con minimización de PII (`0_fase.md` §19 y §29):**
   - Registrar siempre vía `AuditLogger::logAdmin((int) $admin['id'], ...)`:
     - `admin_user_deleted` (Modo A)
     - `admin_user_merged_and_deleted` (Modo B)
     - `admin_user_delete_failed` (errores de validación, contraseña incorrecta, rate limit o bloqueo de última cuenta)
   - **Regla estricta de privacidad:** en `metadata_json` **NUNCA** almacenar `email`, `age`, `birth_date`, contraseñas ni tokens del usuario eliminado. Almacenar únicamente:
     - `deleted_user_id`, `deleted_player_id`, `deleted_account_status`
     - `mode` (`clean` | `transfer`), `transfer_friendships` (bool)
     - `target_user_id`, `target_player_id` (si `mode === 'transfer'`)
     - `reason_code`, `reason_note` (si no está vacío)
     - Contadores de impacto: `moved_lineage_users`, `moved_invitations`, `moved_invitation_uses`, `deleted_invitation_uses`, `inserted_friendships`, `moved_pending_requests`, `cancelled_stale_requests`, `cleaned_notifications`.

---

### 6. INTERFAZ DE USUARIO Y FLUJO UX EN `/merengue`

Mantener la estética limpia, sobria y responsive actual (`smw-admin.css`), 100% compatible con móvil, tablet y escritorio y con la CSP vigente:

1. **Soporte de mensajes Flash en el layout administrativo (`views/layouts/admin.php`):**
   - Leer/pasar mensajes flash desde `SessionManager::pullFlash('admin_flash')` en `AdminUsersController` para mostrar alertas claras (éxito / error / aviso) arriba del contenido principal en `/merengue/users` y `/merengue/users/{id}/delete` siguiendo el patrón **PRG (Post/Redirect/Get)**.
2. **Puntos de entrada (siempre hacia la vista previa, nunca borrado directo):**
   - **En `views/admin/user_detail.php`:** añadir al final de la pestaña *Resumen y actividad* una tarjeta bien diferenciada visualmente (`adm-card adm-danger-card`) titulada **«Zona de peligro · Eliminar cuenta»**, explicando brevemente que la eliminación es irreversible y mostrando el botón **«Revisar impacto y eliminar cuenta…»** (`href="/merengue/users/{id}/delete"`).
   - **En `views/admin/users_index.php`:** añadir en la columna *Acciones rápidas* un enlace discreto `Eliminar` (`adm-btn adm-btn-danger-ghost adm-btn-xs`, nunca botón primario) que navega igualmente a `/merengue/users/{id}/delete`.
3. **Pantalla dedicada de previsualización y confirmación (`views/admin/user_delete.php`):**
   - Enlace superior `← Volver a la ficha del jugador` y `← Listado de usuarios`.
   - **Bloque 1 — Cuenta a eliminar:** avatar, `nickname`, `player_id`, `email`, estado, fecha de alta, última conexión, horas de juego y badge dorado si es **Cuenta fundadora / Raíz**.
   - **Bloque 2 — Resumen real de impacto:**
     - Tarjeta «Datos propios que se borrarán para siempre» (sesiones, misiones/fases, sellos, tiempo de juego, tokens, notificaciones).
     - Tarjeta «Impacto en otros jugadores» (invitados directos con mini listado acotado, códigos de invitación y sus usos históricos, amistades activas, solicitudes pendientes y bloqueos).
     - Si `is_last_user === true`, mostrar un aviso bloqueante claro y ocultar/deshabilitar el formulario de envío.
     - Si es cuenta raíz o tiene invitados directos, mostrar una alerta informativa destacada recomendando el Modo B para conservar la continuidad del grafo de invitaciones.
   - **Bloque 3 — Formulario de decisión y confirmación (`POST /merengue/users/{id}/delete`):**
     - Radio buttons claros:
       - **Eliminación limpia:** borrar la cuenta y desvincular sus invitaciones/amistades.
       - **Transferir linaje a otra cuenta y eliminar** (preseleccionado si `recommended_mode === 'transfer'`):
         - Panel desplegable/condicional (gestionado desde `smw-admin.js` mediante `data-*`, visible sin JS con degradación progresiva):
           - Filtro de búsqueda rápido en cliente sobre las cuentas receptoras + `<select name="target_user_id">` (mostrando `Nickname (SMW-XXXXXX) · estado` y preseleccionando `suggested_target_user` si existe).
           - Checkbox opcional `name="transfer_friendships" value="1"` (**desmarcado por defecto**): *«Transferir también amistades activas y solicitudes pendientes (recomendado solo al fusionar cuentas duplicadas de la misma persona)»*.
     - Selector de motivo (`reason_code`) + campo opcional `reason_note`.
     - Campo `confirm_player_id` con etiqueta explícita: *«Escribe exactamente `SMW-XXXXXX` para confirmar»* (`autocomplete="off"`, `spellcheck="false"`).
     - Campo `admin_password` (`type="password"`, `autocomplete="current-password"`): *«Tu contraseña actual de administrador»*.
     - Botones: **«Cancelar»** (vuelve a `/merengue/users/{id}`) y **«Eliminar cuenta definitivamente»** (`adm-btn adm-btn-danger`).
   - **Mejora progresiva en `html/assets/js/smw-admin.js`:**
     - Mostrar/ocultar el bloque de transferencia según el radio seleccionado y exigir `target_user_id` solo en modo `transfer`.
     - Filtrado instantáneo por texto sobre las opciones del selector de cuenta receptora (sin peticiones externas ni librerías).
     - Indicador visual en tiempo real de coincidencia de `confirm_player_id` (habilitando/resaltando el botón de envío cuando coincide y hay contraseña escrita, **sin reemplazar nunca** la validación obligatoria en servidor).

---

### 7. ARQUITECTURA DE ARCHIVOS ESPERADA

Organiza los cambios siguiendo exactamente las convenciones y arquitectura del proyecto:

- **Nuevo servicio:**
  - `html/smw_core/app/Services/AdminUserManagementService.php` (`getDeletionImpact()`, `listTransferTargets()`, `deleteUser()` con soporte para Modo A y Modo B, guarda anti-ciclos, transacciones `FOR UPDATE` y limpieza de notificaciones huérfanas).
- **Ampliación de servicios existentes:**
  - `html/smw_core/app/Services/AdminAuthService.php`: añadir `verifyCurrentAdminPassword(int $adminId, string $password): bool`.
- **Controladores y rutas:**
  - `html/smw_core/app/Controllers/AdminUsersController.php`: inyectar `AdminUserManagementService`, `RateLimiter` y `SessionManager`; añadir `showDelete(Request $request, array $params)` y `delete(Request $request, array $params)`; pasar `adminFlash` en `index()` y `showDelete()`.
  - `html/index.php`: instanciar `AdminUserManagementService`, inyectarlo en `AdminUsersController` y registrar:
    - `GET /merengue/users/{id}/delete`
    - `POST /merengue/users/{id}/delete`
- **Vistas y estilos:**
  - `html/smw_core/views/admin/user_delete.php` (nueva vista de previsualización de impacto y triple confirmación).
  - `html/smw_core/views/layouts/admin.php` (renderizado seguro de banner `adminFlash` si existe).
  - `html/smw_core/views/admin/user_detail.php` (tarjeta «Zona de peligro» con enlace a `/merengue/users/{id}/delete`).
  - `html/smw_core/views/admin/users_index.php` (acción discreta «Eliminar» hacia `/merengue/users/{id}/delete`).
  - `html/assets/css/smw-admin.css` (estilos de zona de peligro, tarjetas de impacto, alertas flash y selector de transferencia).
  - `html/assets/js/smw-admin.js` (interacción sin inline JS para el formulario de eliminación y filtro del selector de cuenta receptora).
- **Configuración y documentación:**
  - `html/smw_core/config/config.example.php` (añadir `rate_limits.admin_user_delete`).
  - `html/smw_core/docs/ADMIN.md` (nueva sección documentando el procedimiento seguro de eliminación de cuentas, modos limpio vs. transferencia, salvaguardas y auditoría).

---

### 8. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y documenta explícitamente:

1. **Sintaxis PHP (`php -l`)** sin errores ni advertencias en todos los archivos PHP nuevos o modificados.
2. **Aislamiento y seguridad:**
   - Un visitante anónimo o jugador autenticado recibe redirección a `/merengue/login` al intentar acceder a `GET` o `POST /merengue/users/{id}/delete`.
   - `POST` sin token CSRF válido, con `confirm_player_id` incorrecto o con `admin_password` incorrecta **no modifica ninguna fila** en BD y registra `admin_user_delete_failed`.
   - Cero `<script>` inline, cero atributos `onclick`/`onsubmit` y 100% compatible con `script-src 'self'`.
   - Cabeceras `Cache-Control: no-store...` y `X-Robots-Tag: noindex, nofollow` presentes en las nuevas rutas.
   - Si el administrador tenía sesión abierta como el jugador eliminado en el mismo navegador, `$_SESSION['_smw_admin']` permanece intacta.
3. **Integridad relacional real en MySQL 8:**
   - **Prueba Modo A con invitaciones usadas:** eliminar una cuenta que ha invitado a otros jugadores **no falla por `fk_inv_uses_invitation` (`ON DELETE RESTRICT`)**, deja a los invitados como cuentas independientes (`invited_by_user_id = NULL`) y mantiene los grafos de `/merengue` funcionando sin errores.
   - **Prueba Modo B (transferencia de linaje + amistades):** los invitados directos, códigos de invitación y usos pasan al receptor; las amistades se fusionan en orden canónico sin duplicados y **respetando bloqueos activos en `user_blocks`**; las solicitudes pendientes obsoletas se cancelan.
   - **Prueba anti-ciclos:** eliminar un usuario `A` transfiriendo su linaje a un descendiente indirecto `C` (`A → B → C`) **no crea ningún ciclo** en `users.invited_by_user_id`, y el grafo de invitaciones renderiza correctamente el árbol resultante.
   - **Prueba última cuenta:** el sistema impide eliminar la única cuenta restante en `users`.
4. **Privacidad en auditoría:**
   - Comprobar que los registros `admin_user_deleted` y `admin_user_merged_and_deleted` en `audit_logs` tienen `actor_admin_id` correcto y **no contienen** `email`, `age`/`birth_date` ni contraseñas en `metadata_json`.
5. **No regresión:**
   - El listado maestro, la ficha de usuario, los grafos interactivos y el flujo normal de jugadores (login, invitaciones, amistades, misiones) siguen funcionando sin cambios inesperados, y la funcionalidad es compatible tanto antes como después de la migración `008` (`age` → `birth_date`).
