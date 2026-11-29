# Base de Datos — Fase 2 (MySQL 8)

## Scripts SQL
1. `html/smw_core/database/migrations/001_phase1_infrastructure_check.sql`: verificación inicial de Fase 1 (`_smw_schema_health`).
2. `html/smw_core/database/migrations/002_phase2_users_social.sql`: esquema completo de Fase 2 (11 tablas `InnoDB`, `utf8mb4_unicode_ci`, claves foráneas, índices y `CHECK`).
3. `html/smw_core/database/migrations/003_phase2_session_version.sql`: migración incremental idempotente para añadir `users.session_version` si la tabla `users` existía previamente sin dicha columna.
4. `html/smw_core/database/seeds/001_bootstrap_first_invite.sql`: semilla opcional de arranque inicial para phpMyAdmin (crea una cuenta fundadora sin contraseña por defecto y un código de invitación inicial `SMW-BOOT-2026`).
5. `html/smw_core/database/migrations/004_phase3_worlds_missions_games.sql`: esquema de Fase 3 (9 tablas para mundos, misiones, fases, requisitos, progreso, sesiones de juego y recompensas).
6. `html/smw_core/database/seeds/002_seed_world_tenerife.sql`: semilla idempotente del mundo **Isla de Tenerife** con sus 9 misiones, fases, requisitos semi-abiertos y sellos de viaje.
7. `html/smw_core/database/migrations/005_persistent_auth_tokens.sql`: tabla `auth_refresh_tokens` para mantener sesiones persistentes con Access Token de 1 día y Refresh Tokens rotativos con detección de reutilización.
8. `html/smw_core/database/migrations/006_mission_hard_rock_adeje.sql`: migración idempotente de la misión Hotel Hard Rock Adeje y sus fases (`ping-pong` y `snorkel`).
9. `html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql`: tabla `admins`, `audit_logs.actor_admin_id`, telemetría `users.last_seen_at` / `total_play_seconds`, `game_sessions.active_seconds` / `last_heartbeat_at` y tabla diaria `user_playtime_daily`.
10. `html/smw_core/database/migrations/008_replace_age_with_birth_date.sql`: migración idempotente que sustituye la columna estática `users.age` por `users.birth_date` (`DATE NULL`), realiza el *backfill* retroactivo desde `created_at` (`DATE_SUB(DATE(created_at), INTERVAL age YEAR)`), elimina la restricción `chk_users_age_range` y borra definitivamente la columna `age`.
11. `html/smw_core/database/migrations/009_user_suggestions.sql`: tabla `user_suggestions` (InnoDB / `utf8mb4_unicode_ci`) para el **Taller de Ideas (`/ideas`)** y su bandeja en `/merengue/suggestions`, con `ON DELETE CASCADE` sobre `users.id` (compatible automáticamente con la eliminación irreversible de cuentas), `ON DELETE SET NULL` sobre `admins.id`, metadatos técnicos mínimos (`context_json`) y respuestas unidireccionales (`admin_public_reply`) separadas de notas internas privadas (`admin_internal_note`).

Todos los scripts son importables directamente desde phpMyAdmin y utilizan zona horaria UTC (`SET time_zone = '+00:00'`), igual que `SMW\Core\Database`.

## Tablas incorporadas en Fase 2
1. `users`: cuentas de jugador, `player_id` único, nickname y email normalizados, `password_hash`, `session_version`, `birth_date` privada (`DATE NULL`, introducida en migración `008` en sustitución de `age`), `avatar_key`, `account_status`, `email_verified_at` e `invited_by_user_id`.
2. `email_verification_tokens`: hashes SHA-256 de tokens de verificación (`expires_at`, `used_at`, FK `users.id` `ON DELETE CASCADE`).
3. `password_reset_tokens`: hashes SHA-256 de tokens de recuperación (`expires_at`, `used_at`, FK `users.id` `ON DELETE CASCADE`).
4. `invitations`: `code_hash` único, `code_display`, creador, límites de uso (`CHECK max_uses >= 1 AND usage_count <= max_uses`), caducidad UTC y estado.
5. `invitation_uses`: historial inmutable de usos (`uq_invitation_uses_invited_user`, FK `ON DELETE RESTRICT` sobre `invitations`).
6. `friendship_requests`: solicitudes de amistad (usuarios distintos validados en `SocialService`) y estados (`pending`, `accepted`, `rejected`, `cancelled`).
7. `friendships`: relaciones bidireccionales con orden canónico (`user_a_id < user_b_id` garantizado por `SocialService::canonicalPair`) y clave única `(user_a_id, user_b_id)`.
8. `user_blocks`: bloqueos unidireccionales `(blocker_user_id, blocked_user_id)` con prevención de autobloqueo en `SocialService`.
9. `notifications`: notificaciones internas discretas por usuario e índice por `(user_id, is_read, created_at)`.
10. `rate_limits`: cubos de limitación de peticiones en MySQL con limpieza acotada oportunista (sin necesidad de Cron).
11. `audit_logs`: trazabilidad de acciones críticas sin almacenar contraseñas, tokens completos ni valores de `birth_date`.

## Despliegue seguro de la migración `008` en producción (phpMyAdmin + SFTP)
Dado que la migración `008_replace_age_with_birth_date.sql` elimina la columna `users.age` y el código PHP actualizado consulta exclusivamente `users.birth_date`, conviene coordinar el despliegue en una ventana breve de baja actividad para evitar errores transitorios `Unknown column 'age'` o `Unknown column 'birth_date'`:

1. **Respaldo previo obligatorio:** en phpMyAdmin, exporta la tabla `users` completa (estructura + datos en formato SQL) antes de ejecutar ningún cambio.
2. **Importar la migración `008`:** importa `html/smw_core/database/migrations/008_replace_age_with_birth_date.sql` desde phpMyAdmin. El script es totalmente idempotente:
   - Añade `users.birth_date DATE NULL` tras `session_version` si no existe.
   - Migra automáticamente las filas con `age IS NOT NULL` conservando el mes y día de `created_at` (`DATE_SUB(DATE(created_at), INTERVAL age YEAR)`), dejando `NULL` cuando `age IS NULL` y ajustando los años bisiestos (29 de febrero → 28 de febrero) sin error en MySQL 8.
   - Elimina la restricción `CHECK` `chk_users_age_range` antes de borrar la columna `age`.
   - Elimina definitivamente la columna `age`.
3. **Subida sincronizada por SFTP:** inmediatamente después de completar la importación SQL, sube por SFTP todos los archivos PHP modificados en `html/smw_core/` (incluido `app/Validators/BirthDateValidator.php`) y `html/assets/css/smw-admin.css`.
4. **Verificación post-despliegue:** comprueba en phpMyAdmin (`SHOW CREATE TABLE users;` y una consulta sobre `id, nickname, created_at, birth_date`), verifica el login/renovación de sesión, revisa `/profile` y `/profile/edit`, comprueba que `/players/{player_id}` no expone la fecha ni la edad y valida el listado y la ficha en `/merengue`.
5. **Nota sobre `CHECK` en MySQL 8:** no se añade ninguna restricción `CHECK` con `CURDATE()`/`NOW()` sobre `birth_date` (MySQL 8 prohíbe funciones no deterministas en `CHECK`); la validación de calendario real y rango lógico de 4–120 años en `Europe/Madrid` se centraliza en `SMW\Validators\BirthDateValidator`.
