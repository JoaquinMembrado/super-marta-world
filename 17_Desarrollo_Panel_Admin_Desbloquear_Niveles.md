# SUPER MARTA WORLD — PROMPT DE DESARROLLO · PANEL `/merengue`: DESBLOQUEO ADMINISTRATIVO DE NIVELES DE PARTICIPANTES

## Desbloqueo manual y reversible de misiones por participante o en bloque, preservando progreso real, sellos y métricas, con migración idempotente, auditoría sin PII y control estricto de seguridad

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8 y especialista en experiencia infantil segura, integridad de progreso de juegos y seguridad web**.

En **Super Marta World**, la progresión de cada mundo (`worlds`) se articula en **misiones / niveles** (`missions`), cada una con sus **fases** (`mission_phases`) y **requisitos de desbloqueo** (`mission_requirements`). Actualmente, en `WorldService::getWorldMapData()`, una misión solo queda desbloqueada cuando el participante completa las misiones previas exigidas en `mission_requirements` (por ejemplo, en Tenerife: *Aeropuerto de Tenerife* → *Hotel Hard Rock (Adeje)* → 6 excursiones → *Pico del Teide*).

En la práctica real del proyecto (entorno familiar e infantil), el administrador necesita poder **desbloquear niveles manualmente** a uno o varios participantes —por ejemplo, si un niño pequeño se atasca en un minijuego y quiere probar la siguiente etapa, si se organiza una sesión/celebración especial o si se desea abrir una etapa recién publicada a todos los jugadores— **sin falsificar su progreso ni regalar sellos que no han ganado**.

Vamos a implementar en `/merengue` un módulo completo, seguro y reversible de **desbloqueo administrativo de niveles (misiones)** que:

- Utilice una tabla dedicada `user_mission_unlocks` (migración idempotente `011_admin_mission_unlocks.sql`) para separar limpiamente el **permiso de acceso manual** del **progreso completado real** (`user_mission_progress`, `user_phase_progress`, `user_rewards`).
- Funcione con **degradación controlada** si la migración `011` todavía no se ha importado en phpMyAdmin (sin romper el mapa del jugador ni el panel `/merengue`).
- Permita gestionar desbloqueos en dos alcances:
  1. **Por participante individual** desde su ficha (`/merengue/users/{id}#tab-progress`): desbloquear o retirar el desbloqueo de una misión concreta, desbloquear todas las misiones jugables (o todas las publicadas) de un mundo de un clic y restaurar la progresión natural del mundo.
  2. **En bloque para múltiples participantes** desde una vista dedicada (`/merengue/levels`): consultar cuántos jugadores tienen cada nivel bloqueado/desbloqueado y abrir (o revertir desbloqueos manuales de) una misión concreta o todas las jugables para todos los participantes activos o una selección puntual.
- Aplique la lógica en un único punto de verdad (`WorldService::getWorldMapData()`), de modo que el mapa interactivo (`/worlds/{slug}`), la ficha de misión, `/play` y la API `/api/v1/game-sessions/start` reconozcan el desbloqueo automáticamente y con total coherencia.
- Sea **100% reversible**, auditable sin PII en `audit_logs`, sin envío de correos electrónicos y con aviso opcional dentro de las notificaciones internas del jugador (`/notifications`).

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Propósito humano y bienestar emocional).
- `html/smw_core/database/migrations/004_phase3_worlds_missions_games.sql`, `006_mission_hard_rock_adeje.sql`, `007_admin_panel_and_user_analytics.sql` y `html/smw_core/database/seeds/002_seed_world_tenerife.sql`.
- `html/smw_core/app/Services/WorldService.php` (`getWorldMapData()`, `getMissionDetail()`, `isModuleInstalled()`).
- `html/smw_core/app/Services/GameSessionService.php` (`startPhaseSession()`, `submitPhaseResult()`, `findNewlyUnlockedMissions()`).
- `html/smw_core/app/Services/NotificationService.php` (`notify()`, `formatMessage()`).
- `html/smw_core/app/Services/AdminAnalyticsService.php` (`getUserDetail()`, bloque de progreso por mundo/misión).
- `html/smw_core/app/Services/AdminAccountModerationService.php` y `AdminUserManagementService.php` (patrón de servicios administrativos, transacciones, motivos, auditoría y `ON DELETE CASCADE`).
- `html/smw_core/app/Controllers/WorldController.php` (`showWorld()`, `showMission()`, `playMission()`).
- `html/smw_core/app/Controllers/AdminUsersController.php` (PRG, CSRF, rate limiting, `admin_flash`, `ADMIN_HEADERS`).
- `html/index.php` (inyección de dependencias y registro de rutas `/merengue/*`).
- `html/smw_core/config/config.example.php` (`rate_limits`).
- `html/smw_core/views/layouts/admin.php`, `html/smw_core/views/admin/users_index.php`, `html/smw_core/views/admin/user_detail.php`.
- `html/smw_core/views/world/map.php` y `html/smw_core/views/missions/detail.php`.
- `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`.
- `html/smw_core/docs/ADMIN.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js ni librerías externas.
- **CSP estricta (`script-src 'self'`):** está **prohibido** usar `<script>` inline, atributos `onclick="..."` / `onsubmit="..."` o CDNs. Toda interacción progresiva debe vivir en `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`, manteniendo degradación progresiva funcional sin JS.
- **Compatibilidad MySQL 8:** no combinar restricciones `CHECK` con claves foráneas `CASCADE` en la misma columna. Migración 100% idempotente para phpMyAdmin (`CREATE TABLE IF NOT EXISTS`).
- **Degradación segura ante migración pendiente:** si `user_mission_unlocks` aún no existe en BD, `WorldService` debe seguir operando con normalidad (tratando la ausencia como cero desbloqueos manuales), y las pantallas de desbloqueo en `/merengue` deben mostrar un aviso claro indicando importar `011_admin_mission_unlocks.sql` en lugar de lanzar un error 500.
- **Cero correos automáticos:** esta funcionalidad **no** debe invocar `Mailer` ni enviar correos electrónicos al participante al desbloquear ni al retirar desbloqueos.
- **Cabeceras y aislamiento:** todas las rutas `/merengue/*` deben enviar `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`, exigir sesión de administrador válida y no afectar nunca a `$_SESSION['_smw_admin']` ni a `$_SESSION['_smw_user']`.

---

### 3. ANÁLISIS DE DOMINIO: DESBLOQUEO DE ACCESO VS. PROGRESO REAL

Esta distinción es obligatoria y define la integridad del sistema:

1. **Desbloquear un nivel ≠ Marcarlo como completado:**
   - Un desbloqueo administrativo **nunca** inserta ni modifica filas con `status = 'completed'` en `user_mission_progress` ni en `user_phase_progress`, y **nunca** inserta filas en `user_rewards`.
   - **Motivo:** conserva intactos los porcentajes reales de avance, los KPIs de `/merengue`, los sellos/trofeos ganados legítimamente y la motivación del participante para superar más adelante las misiones previas.
2. **Efecto exacto sobre misiones y fases:**
   - En `WorldService::getWorldMapData()`, cada misión evalúa dos condiciones independientes:
     - `naturally_unlocked`: `$missingReqs === []` (cumple `mission_requirements` o no tiene requisitos, como `TFN-01` Aeropuerto).
     - `manually_unlocked`: existe fila activa en `user_mission_unlocks` para `(user_id, mission_id)`.
     - `unlocked`: `$naturallyUnlocked || $manuallyUnlocked`.
   - **Máquina de estados resultante para la misión:**
     - Si `user_mission_progress.status === 'completed'` → `'completed'` (la finalización siempre prevalece).
     - Si `!$unlocked` → `'locked'`.
     - Si `user_mission_progress.status === 'in_progress'` → `'in_progress'`.
     - En caso contrario → `'available'`.
   - **Fases (`mission_phases`):** al quedar `$unlocked === true`, todas las fases activas de esa misión pasan automáticamente de `'locked'` a `'available'` (o conservan `'in_progress'` / `'completed'`).
   - **Progresión en cadena:** desbloquear una misión concreta `M` abre **solo `M`** (no desbloquea automáticamente las misiones que dependen de `M` hasta que el jugador complete `M` o el administrador desbloquee explícitamente las demás o todo el mundo). Si el jugador completa `M`, sí desbloqueará naturalmente las misiones que dependan únicamente de `M`.
3. **Diferencia entre niveles *Jugables* y *En preparación*:**
   - En Tenerife existen misiones con módulo jugable instalado (`playable === true`, ej. `TFN-01` y `TFN-02`) y misiones aún sin módulo (`game_module IS NULL`, `playable === false`, ej. `TFN-03` a `TFN-09`).
   - El panel `/merengue` debe etiquetar visiblemente cada misión como **`Jugable`** o **`En preparación`**.
   - Se permite desbloquear también misiones *En preparación* (con aviso discreto de que su minijuego aún no está activo), y se ofrece un atajo específico **«Desbloquear solo jugables»** separado de **«Desbloquear todo el mundo»**.
4. **Reversibilidad limpia (retirar desbloqueo manual):**
   - Retirar una fila de `user_mission_unlocks` devuelve la misión a su evaluación natural:
     - Si el participante **no** la ha completado y **no** cumple aún `mission_requirements`, la misión vuelve a estado `'locked'`.
     - Dentro de la misma transacción, si la misión queda nuevamente bloqueada, **invalidar cualquier sesión activa** del usuario para esa misión (`UPDATE game_sessions SET status = 'invalidated' WHERE user_id = :uid AND mission_id = :mid AND status = 'active'`) para impedir que una pestaña ya abierta envíe resultados tras el rebloqueo.
     - **Preservación total:** retirar un desbloqueo manual **jamás elimina** filas de `user_mission_progress`, `user_phase_progress`, `user_rewards` ni `user_playtime_daily`. Si el jugador ya la completó o ya cumple requisitos naturales, la misión sigue accesible/completada.
5. **Relación con el estado de la cuenta (`users.account_status`):**
   - Desbloquear niveles **no modifica** `users.account_status`. Si la cuenta está `suspended` o `pending_verification`, se permite registrar el desbloqueo mostrando un aviso contextual en `/merengue` recordando que el participante solo podrá jugar cuando su cuenta esté activa.

---

### 4. MIGRACIÓN DE BASE DE DATOS (`011_admin_mission_unlocks.sql`)

Crea `html/smw_core/database/migrations/011_admin_mission_unlocks.sql` (idempotente, MySQL 8, InnoDB, `utf8mb4_unicode_ci`):

```sql
CREATE TABLE IF NOT EXISTS `user_mission_unlocks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `unlocked_by_admin_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reason_code` VARCHAR(48) NOT NULL DEFAULT 'free_exploration',
    `reason_note` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_umu_user_mission` (`user_id`, `mission_id`),
    KEY `idx_umu_mission` (`mission_id`, `created_at`),
    KEY `idx_umu_admin_created` (`unlocked_by_admin_id`, `created_at`),
    CONSTRAINT `fk_umu_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_umu_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_umu_admin`
        FOREIGN KEY (`unlocked_by_admin_id`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Integridad referencial garantizada:**
- Al eliminar una cuenta desde `AdminUserManagementService::deleteUser()`, `ON DELETE CASCADE` limpia automáticamente sus filas en `user_mission_unlocks` sin errores FK. (Opcionalmente, reflejar el conteo de desbloqueos manuales en `getDeletionImpact()` con degradación controlada si la tabla no existe).

---

### 5. INTEGRACIÓN EN EL MOTOR DEL JUEGO Y EXPERIENCIA DEL PARTICIPANTE

1. **`WorldService::getWorldMapData(string $worldSlug, int $userId)`:**
   - Consultar `user_mission_unlocks` para `user_id = ? AND mission_id IN (...)` (envuelto en `try/catch (PDOException)` para degradar a `[]` si la migración `011` no está aplicada).
   - Calcular `naturally_unlocked`, `manually_unlocked` y `unlocked = $naturallyUnlocked || $manuallyUnlocked`.
   - Incluir en cada entrada de `$missions`:
     - `'naturally_unlocked' => $naturallyUnlocked`
     - `'manually_unlocked' => $manuallyUnlocked`
     - `'manual_unlock' => $manualUnlocksMap[$mid] ?? null` (`unlocked_by_admin_id`, `reason_code`, `created_at`)
   - En la construcción de `$edges`, marcar `'active' => $from['state'] === 'completed' || !empty($to['manually_unlocked'])` para que en el mapa SVG de Tenerife se ilumine la ruta hacia una etapa desbloqueada manualmente.
   - Mantener intactos `stats.completed_missions`, `stats.completed_phases` y `stats.progress_percent` (solo cuentan progreso completado real).
2. **`WorldController` y `GameSessionService`:**
   - Verificar que `WorldController::playMission()` y `GameSessionService::startPhaseSession()` permiten jugar cualquier misión con `$mission['unlocked'] === true && $mission['playable'] === true` sin cambios adicionales que rompan el flujo.
   - **Evitar notificaciones duplicadas en `GameSessionService::findNewlyUnlockedMissions()`:** excluir de `$unlocked` las misiones que el jugador ya tenía abiertas mediante `user_mission_unlocks` (consulta con degradación segura si la tabla no existe), para no enviar un aviso redundante de «Nueva ruta abierta» sobre una etapa que ya estaba abierta.
3. **Notificación interna opcional (`NotificationService`):**
   - Añadir en `NotificationService::formatMessage()` el tipo `'mission_admin_unlocked'`:
     - Mensaje cálido y libre de jerga técnica (alineado con `0_fase.md` §29):
       `«✨ ¡Sorpresa en el mapa! Se ha abierto para ti la misión «{$missionName}». ¡Ya puedes explorarla!»`
   - Enviar esta notificación **únicamente** cuando el administrador deja marcado el checkbox `notify_player` al desbloquear. **Nunca** notificar al retirar un desbloqueo manual.
4. **Vista de detalle de misión (`views/missions/detail.php`):**
   - Cuando `!empty($mission['manually_unlocked']) && empty($mission['naturally_unlocked']) && (string) ($mission['state'] ?? '') !== 'completed'`, mostrar un distintivo discreto y amigable (`✨ Ruta abierta especialmente para ti`), manteniendo el botón **«Iniciar misión»** / **«Jugar fase»** si es jugable o el aviso de *«Minijuego en preparación»* si aún no tiene módulo.

---

### 6. REGLAS DE NEGOCIO Y SERVICIO `AdminLevelUnlockService.php`

Crea un servicio dedicado `html/smw_core/app/Services/AdminLevelUnlockService.php` (namespace `SMW\Services`), inyectando `Database`, `WorldService`, `NotificationService`, `AuditLogger` y `Config`.

#### 6.1. Catálogo de motivos (lista blanca estricta en servidor)
- `difficulty_assistance` — Ayuda por dificultad / evitar frustración
- `free_exploration` — Exploración libre / probar otro nivel
- `event_or_celebration` — Evento especial / celebración familiar
- `testing_qa` — Pruebas o demostración
- `other` — Otro motivo

Campo opcional `reason_note` (texto plano saneado, máx. 240 caracteres, sin saltos de línea de control; con recordatorio visible de **no introducir datos personales de menores**).

#### 6.2. Operaciones individuales (ficha `/merengue/users/{id}#tab-progress`)
- **`getUserUnlockContext(int $userId): array`**
  - Indica `migration_ready` (`bool`).
  - Devuelve el mapa de desbloqueos manuales vigentes por `mission_id` (con `admin_display_name`, `reason_code`, `reason_label`, `reason_note`, `created_at_formatted` en `Europe/Madrid`).
  - Devuelve el **historial reciente** (últimos 15 eventos en `audit_logs` del usuario con acciones de desbloqueo/rebloqueo, con fecha formateada, acción legible, misión/mundo, motivo y administrador).
- **`unlockMission(int $userId, int $missionId, int $adminId, string $reasonCode, string $reasonNote = '', bool $notifyPlayer = true, ?string $ipAddress = null): array`**
  - Dentro de una transacción atómica:
    1. Verificar existencia del usuario (`users`) y de la misión publicada (`missions.status = 'published'`).
    2. Comprobar estado actual vía `WorldService`:
       - Si ya está completada → respuesta controlada idempotente (`ALREADY_COMPLETED`).
       - Si ya está desbloqueada de forma natural (`naturally_unlocked === true`) → respuesta controlada idempotente (`ALREADY_NATURALLY_UNLOCKED`, no insertar filas redundantes).
       - Si ya tiene desbloqueo manual (`manually_unlocked === true`) → respuesta controlada idempotente (`ALREADY_UNLOCKED`).
    3. Insertar en `user_mission_unlocks` (`INSERT IGNORE` o `INSERT` tras comprobación `FOR UPDATE`).
    4. Si `$notifyPlayer === true`, registrar notificación `'mission_admin_unlocked'` vía `NotificationService::notify($pdo, $userId, ...)`.
    5. `COMMIT` y registrar auditoría `admin_mission_unlocked`.
- **`revokeMissionUnlock(int $userId, int $missionId, int $adminId, string $reasonNote = '', ?string $ipAddress = null): array`**
  - Dentro de una transacción atómica:
    1. Verificar existencia del desbloqueo en `user_mission_unlocks` (si no existe → respuesta controlada idempotente `NOT_MANUALLY_UNLOCKED`).
    2. Eliminar la fila de `user_mission_unlocks`.
    3. Comprobar si la misión queda efectivamente bloqueada (no completada y con requisitos incumplidos); si es así, invalidar sesiones activas (`game_sessions.status = 'invalidated'`) de ese `(user_id, mission_id)`.
    4. `COMMIT` y registrar auditoría `admin_mission_unlock_revoked` (incluyendo contador de sesiones activas invalidadas).
- **`unlockWorldForUser(int $userId, int $worldId, string $scope, int $adminId, string $reasonCode, string $reasonNote = '', bool $notifyPlayer = true, ?string $ipAddress = null): array`**
  - `$scope` en lista blanca: `'playable_only'` | `'all_published'`.
  - Inserta en una sola transacción los desbloqueos únicamente para las misiones del mundo que estén actualmente en estado `'locked'` (filtrando `playable === true` si `$scope === 'playable_only'`).
  - Devuelve `unlocked_count`, `skipped_count` y lista de códigos de misión desbloqueados; si `$notifyPlayer` y `unlocked_count > 0`, envía notificaciones internas; registra auditoría `admin_world_levels_unlocked`.
- **`revokeWorldUnlocksForUser(int $userId, int $worldId, int $adminId, string $reasonNote = '', ?string $ipAddress = null): array`**
  - Retira todos los overrides manuales del usuario en ese mundo dentro de una transacción, invalida sesiones activas de misiones que vuelvan a quedar bloqueadas y registra auditoría `admin_world_levels_revoked`.

#### 6.3. Operaciones en bloque (`/merengue/levels`)
- **`getLevelsOverview(): array`**
  - Devuelve todos los mundos activos y sus misiones publicadas con:
    - `playable` (`bool`), `has_requirements` (`bool`), `requirements_summary`.
    - Contadores agregados sobre participantes (activos y totales): `completed_count`, `manual_unlocks_count`, `locked_active_users_count`.
  - Lista compacta de participantes elegibles (`id`, `player_id`, `nickname`, `account_status`) para permitir tanto desbloqueo a **todos los activos** como a **participantes seleccionados**.
- **`bulkUnlock(array $options, int $adminId, ?string $ipAddress = null): array`**
  - Permite desbloquear:
    - Una misión concreta (`mission_id`) o todas las jugables de un mundo (`world_id`, `scope = 'playable_only' | 'all_published'`).
    - Para el segmento elegido: `'all_active'` (por defecto) o `'selected_users'` (array validado de `user_ids`).
  - Evalúa por cada participante y misión si está realmente `'locked'` (evitando crear overrides innecesarios en misiones ya completadas o abiertas naturalmente).
  - Ejecuta la inserción y notificaciones opcionales en transacción atómica y registra un evento resumen `admin_bulk_levels_unlocked` en `audit_logs`.
- **`bulkRevoke(array $options, int $adminId, ?string $ipAddress = null): array`**
  - Retira desbloqueos manuales de una misión (o de todo un mundo) para el segmento seleccionado, invalida sesiones activas de quienes vuelvan a quedar bloqueados y registra `admin_bulk_levels_revoked`.

---

### 7. SEGURIDAD, RUTAS, RATE LIMITING Y AUDITORÍA

1. **Rutas estrictas bajo `/merengue/*` (solo `POST` muta estado):**
   - **Individuales (en un nuevo `AdminLevelsController` dedicado para mantener controladores limpios y cohesivos):**
     - `POST /merengue/users/{id}/levels/unlock` (desbloquear una misión concreta)
     - `POST /merengue/users/{id}/levels/revoke` (retirar desbloqueo manual de una misión)
     - `POST /merengue/users/{id}/levels/unlock-world` (desbloquear todas las jugables o todas las del mundo)
     - `POST /merengue/users/{id}/levels/revoke-world` (restaurar progresión natural del mundo)
   - **Masivas / vista de niveles:**
     - `GET /merengue/levels` (vista de estado de niveles y formulario de desbloqueo/reversión masiva)
     - `POST /merengue/levels/bulk-unlock`
     - `POST /merengue/levels/bulk-revoke`
   - Todas las rutas `POST` exigen sesión de administrador, CSRF válido (`Csrf::validate()`), validación estricta de IDs enteros positivos, lista blanca de `reason_code` / `scope` y responden con patrón **PRG** + `SessionManager::setFlash('admin_flash', ...)`.
   - Las acciones individuales redirigen siempre a `/merengue/users/{id}#tab-progress`.
2. **Rate limiting (`admin_level_unlock`):**
   - Añadir `'admin_level_unlock' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300]` en `html/smw_core/config/config.example.php`, con constante fallback en el controlador por si `config.local.php` aún no incluye esa clave.
3. **Auditoría con minimización de PII (`audit_logs`):**
   - Registrar vía `AuditLogger::logAdmin((int) $admin['id'], ...)`:
     - `admin_mission_unlocked`
     - `admin_mission_unlock_revoked`
     - `admin_world_levels_unlocked`
     - `admin_world_levels_revoked`
     - `admin_bulk_levels_unlocked`
     - `admin_bulk_levels_revoked`
     - `admin_level_unlock_failed` (CSRF inválido, rate limit, parámetros fuera de lista blanca)
   - **Regla estricta de privacidad:** `metadata_json` **nunca** almacenará `email`, `birth_date`, `age`, contraseñas ni tokens; únicamente IDs técnicos (`user_id`, `player_id`, `world_id`, `mission_id`, `mission_code`), `scope`, `reason_code`, `reason_note`, `notify_player` y contadores (`affected_users`, `unlocked_count`, `revoked_count`, `invalidated_sessions`).

---

### 8. INTERFAZ DE USUARIO Y FLUJO UX EN `/merengue`

Mantener la estética sobria, clara y responsive de `smw-admin.css` (móvil, tablet y escritorio, sin inline JS):

1. **Ficha del participante (`/merengue/users/{id}#tab-progress`) — Pestaña *Nivel de avance*:**
   - Si `migration_ready === false`, mostrar banner `adm-alert adm-alert-warning` indicando importar `011_admin_mission_unlocks.sql`.
   - Si la cuenta está `suspended` o `pending_verification`, mostrar un aviso discreto aclarando que los desbloqueos se guardarán pero la cuenta no podrá jugar hasta estar activa.
   - **Controles a nivel de mundo** (en cada tarjeta de mundo):
     - Desplegable `<details class="adm-level-bulk-disclosure">` (*«Acciones de desbloqueo del mundo…»*) con:
       - Selector de motivo (`reason_code`, preseleccionado a `free_exploration`), nota breve opcional (`maxlength="240"`, ayuda anti-PII) y checkbox `notify_player` (marcado por defecto).
       - Botones diferenciados:
         - **«🔓 Desbloquear jugables»** (`scope=playable_only`, solo si hay misiones jugables bloqueadas).
         - **«🔓 Desbloquear todo el mundo»** (`scope=all_published`, solo si hay misiones bloqueadas).
         - **«🔒 Restaurar progresión natural»** (solo si el usuario tiene al menos 1 desbloqueo manual en ese mundo).
   - **Controles por misión** (en cada `.adm-mission-item`):
     - Badges claros: estado actual (`Completada` / `En curso` / `Disponible` / `Bloqueada`), **`Jugable`** vs **`En preparación`**, y badge diferenciado **`🔓 Desbloqueo admin`** (con fecha/motivo/admin al pasar o en subtítulo) cuando `manually_unlocked === true`.
     - Acción contextual inline/desplegable:
       - Si `state === 'locked'`: botón rápido **«🔓 Desbloquear»** (`POST /merengue/users/{id}/levels/unlock` con motivo rápido por defecto `free_exploration` o selector desplegable opcional).
       - Si `manually_unlocked === true`: botón discreto **«Retirar desbloqueo»** (`POST /merengue/users/{id}/levels/revoke`).
       - Si `naturally_unlocked === true && !$manuallyUnlocked`: texto discreto *«Abierta por progresión»* (o *«Nivel inicial»* si no tiene requisitos).
   - **Historial reciente de desbloqueos** (tarjeta compacta al final de `tab-progress`): fecha (`Europe/Madrid`), acción (`Desbloqueado` / `Retirado`), nivel(es), motivo + nota y administrador.
2. **Listado maestro (`/merengue/users`):**
   - En la cabecera de página, añadir enlace discreto **«🔓 Gestionar niveles en bloque»** hacia `/merengue/levels`.
   - En la columna *Acciones rápidas* de cada fila, añadir enlace contextual `🔓 Niveles` (`adm-btn adm-btn-ghost adm-btn-xs`) hacia `/merengue/users/{id}#tab-progress`.
3. **Navegación superior (`views/layouts/admin.php`) y vista `/merengue/levels` (`views/admin/levels_index.php`):**
   - Añadir enlace **`🔓 Niveles`** en `.adm-nav` (`activeNav === 'levels'`).
   - Mostrar tabla/tarjetas por mundo con cada misión (`code`, `name`, badge `Jugable` / `En preparación`, requisitos, n.º completadas, n.º con desbloqueo manual, n.º jugadores activos bloqueados).
   - Formulario claro de **Desbloqueo masivo** (`POST /merengue/levels/bulk-unlock`) y **Retirada masiva de desbloqueos manuales** (`POST /merengue/levels/bulk-revoke`):
     - Selector de objetivo: una misión concreta con requisitos, todas las misiones jugables del mundo o todas las del mundo.
     - Selector de destinatarios: *«Todos los participantes activos»* (por defecto) o *«Selección manual de participantes»* (con filtro de búsqueda en cliente desde `smw-admin.js`, igual que el selector de `user_delete.php`).
     - Motivo (`reason_code`), nota breve opcional y checkbox `notify_player`.
4. **Mejora progresiva en `html/assets/js/smw-admin.js`:**
   - Asegurar que el hash `#tab-progress` (y posibles sub-anclas `#level-unlocks`) activa la pestaña *Nivel de avance*.
   - Protección anti-doble envío en formularios `[data-level-unlock-form]`.
   - Mostrar/ocultar la lista filtrable de participantes en `/merengue/levels` cuando se selecciona «Selección manual de participantes» (visible con degradación progresiva sin JS).

---

### 9. ARQUITECTURA DE ARCHIVOS ESPERADA

- **Migración SQL:**
  - `html/smw_core/database/migrations/011_admin_mission_unlocks.sql`
- **Nuevo servicio y controlador:**
  - `html/smw_core/app/Services/AdminLevelUnlockService.php`
  - `html/smw_core/app/Controllers/AdminLevelsController.php`
- **Servicios y controladores existentes (ajustes mínimos y limpios):**
  - `html/smw_core/app/Services/WorldService.php` (lectura de `user_mission_unlocks` con degradación segura, campos `naturally_unlocked` / `manually_unlocked` / `manual_unlock` y aristas activas en el mapa).
  - `html/smw_core/app/Services/GameSessionService.php` (evitar notificaciones duplicadas `mission_unlocked` en `findNewlyUnlockedMissions()`).
  - `html/smw_core/app/Services/NotificationService.php` (formateo de `'mission_admin_unlocked'`).
  - `html/smw_core/app/Controllers/AdminUsersController.php` (inyectar `AdminLevelUnlockService` y pasar `levelUnlocks` y `levelUnlockReasons` a `views/admin/user_detail.php`).
  - `html/index.php` (instanciar `AdminLevelUnlockService` y `AdminLevelsController`, inyectar donde corresponda y registrar las rutas `/merengue/levels*` y `/merengue/users/{id}/levels/*`).
- **Vistas y activos estáticos (CSP-compliant):**
  - `html/smw_core/views/admin/levels_index.php` (nueva vista de desbloqueo/reversión en bloque).
  - `html/smw_core/views/layouts/admin.php` (enlace `🔓 Niveles` en la navegación).
  - `html/smw_core/views/admin/user_detail.php` (controles individuales, acciones por mundo e historial en `tab-progress`).
  - `html/smw_core/views/admin/users_index.php` (acceso rápido a `/merengue/levels` y enlace `🔓 Niveles` por fila hacia `#tab-progress`).
  - `html/smw_core/views/missions/detail.php` (distintivo amable cuando la misión fue abierta especialmente para el participante).
  - `html/assets/css/smw-admin.css` y `html/assets/js/smw-admin.js`.
- **Configuración y documentación:**
  - `html/smw_core/config/config.example.php` (añadir `rate_limits.admin_level_unlock`).
  - `html/smw_core/docs/ADMIN.md` (documentar el módulo de desbloqueo de niveles, migración `011`, diferencia frente a progreso completado, reversibilidad y auditoría).

---

### 10. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y documenta explícitamente:

1. **Sintaxis PHP (`php -l`)** sin errores ni advertencias en todos los archivos PHP nuevos o modificados.
2. **Aislamiento y seguridad:**
   - Un visitante anónimo o jugador autenticado recibe redirección a `/merengue/login` en todas las rutas `/merengue/levels*` y `/merengue/users/{id}/levels/*`.
   - Peticiones `GET` sobre endpoints de mutación (`/unlock`, `/revoke`, `/bulk-unlock`, `/bulk-revoke`) devuelven `405 Method Not Allowed`.
   - `POST` sin CSRF válido o con `reason_code` / `scope` fuera de lista blanca no modifica ninguna fila y registra `admin_level_unlock_failed`.
   - Cero `<script>` inline, cero `onclick`/`onsubmit` y compatibilidad total con `script-src 'self'`.
   - Cabeceras `Cache-Control: no-store...` y `X-Robots-Tag: noindex, nofollow` presentes en todas las respuestas nuevas.
3. **Comportamiento funcional real en juego y mapa:**
   - Un jugador que **no** ha completado `TFN-01` (Aeropuerto) tiene `TFN-02` (Hotel Hard Rock) bloqueada; tras desbloquearle `TFN-02` desde `/merengue`, el mapa `/worlds/tenerife` muestra `TFN-02` disponible (sin 🔒 y con ruta activa), `/worlds/tenerife/missions/tenerife-hard-rock-adeje/play` abre el selector de fases y `POST /api/v1/game-sessions/start` permite jugar Pin-Pon y Snorkel.
   - El desbloqueo **no** altera `completed_missions`, `completed_phases`, `progress_percent` ni otorga `STAMP-TFN-HARDROCK` hasta que el jugador complete realmente las fases.
   - Si el jugador completa las fases de `TFN-02`, recibe el sello legítimamente y su progreso se contabiliza normalmente.
   - **Reversibilidad:** si se retira el desbloqueo manual de una misión no completada, vuelve a `locked`, cualquier `game_sessions` activa de esa misión pasa a `invalidated` y el siguiente intento de `submit`/`start` es rechazado, pero sin borrar progreso previo ni sellos.
   - **Idempotencia:** intentar desbloquear una misión ya abierta naturalmente, ya completada o ya desbloqueada manualmente no duplica filas ni produce errores SQL.
   - **Desbloqueo en bloque (`/merengue/levels`):** desbloquear una misión para «Todos los participantes activos» solo crea filas para quienes la tenían bloqueada, respeta el checkbox de notificación interna y permite revertir los overrides manuales sin afectar a quienes la completaron por mérito propio.
4. **Degradación segura, privacidad y no regresión:**
   - Sin aplicar aún `011_admin_mission_unlocks.sql`, `/worlds/tenerife` y `/merengue/users/{id}` siguen cargando sin error 500 y muestran aviso claro de migración pendiente en los controles de desbloqueo.
   - `audit_logs` registra los eventos con `actor_admin_id` y **sin PII** (`email`, `birth_date`, `age`, contraseñas ni tokens).
   - Eliminar una cuenta desde `AdminUserManagementService` elimina en cascada sus filas de `user_mission_unlocks` sin error FK.
