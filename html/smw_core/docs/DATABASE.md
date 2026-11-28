# Base de Datos — Fase 2 (MySQL 8)

## Scripts SQL
1. `html/smw_core/database/migrations/001_phase1_infrastructure_check.sql`: verificación inicial de Fase 1 (`_smw_schema_health`).
2. `html/smw_core/database/migrations/002_phase2_users_social.sql`: esquema completo de Fase 2 (11 tablas `InnoDB`, `utf8mb4_unicode_ci`, claves foráneas, índices y `CHECK`).
3. `html/smw_core/database/migrations/003_phase2_session_version.sql`: migración incremental idempotente para añadir `users.session_version` si la tabla `users` existía previamente sin dicha columna.
4. `html/smw_core/database/seeds/001_bootstrap_first_invite.sql`: semilla opcional de arranque inicial para phpMyAdmin (crea una cuenta fundadora sin contraseña por defecto y un código de invitación inicial `SMW-BOOT-2026`).
5. `html/smw_core/database/migrations/004_phase3_worlds_missions_games.sql`: esquema de Fase 3 (9 tablas para mundos, misiones, fases, requisitos, progreso, sesiones de juego y recompensas).
6. `html/smw_core/database/seeds/002_seed_world_tenerife.sql`: semilla idempotente del mundo **Isla de Tenerife** con sus 9 misiones, fases, requisitos semi-abiertos y sellos de viaje.
7. `html/smw_core/database/migrations/005_persistent_auth_tokens.sql`: tabla `auth_refresh_tokens` para mantener sesiones persistentes con Access Token de 1 día y Refresh Tokens rotativos con detección de reutilización.

Todos los scripts son importables directamente desde phpMyAdmin y utilizan zona horaria UTC (`SET time_zone = '+00:00'`), igual que `SMW\Core\Database`.

## Tablas incorporadas en Fase 2
1. `users`: cuentas de jugador, `player_id` único, nickname y email normalizados, `password_hash`, `session_version`, `age` privada, `avatar_key`, `account_status`, `email_verified_at` e `invited_by_user_id`.
2. `email_verification_tokens`: hashes SHA-256 de tokens de verificación (`expires_at`, `used_at`, FK `users.id` `ON DELETE CASCADE`).
3. `password_reset_tokens`: hashes SHA-256 de tokens de recuperación (`expires_at`, `used_at`, FK `users.id` `ON DELETE CASCADE`).
4. `invitations`: `code_hash` único, `code_display`, creador, límites de uso (`CHECK max_uses >= 1 AND usage_count <= max_uses`), caducidad UTC y estado.
5. `invitation_uses`: historial inmutable de usos (`uq_invitation_uses_invited_user`, FK `ON DELETE RESTRICT` sobre `invitations`).
6. `friendship_requests`: solicitudes de amistad (usuarios distintos validados en `SocialService`) y estados (`pending`, `accepted`, `rejected`, `cancelled`).
7. `friendships`: relaciones bidireccionales con orden canónico (`user_a_id < user_b_id` garantizado por `SocialService::canonicalPair`) y clave única `(user_a_id, user_b_id)`.
8. `user_blocks`: bloqueos unidireccionales `(blocker_user_id, blocked_user_id)` con prevención de autobloqueo en `SocialService`.
9. `notifications`: notificaciones internas discretas por usuario e índice por `(user_id, is_read, created_at)`.
10. `rate_limits`: cubos de limitación de peticiones en MySQL con limpieza acotada oportunista (sin necesidad de Cron).
11. `audit_logs`: trazabilidad de acciones críticas sin almacenar contraseñas ni tokens completos.
