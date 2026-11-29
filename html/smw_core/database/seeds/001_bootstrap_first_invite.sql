-- Super Marta World — Arranque inicial opcional (phpMyAdmin)
-- Uso: como el registro exige obligatoriamente un código de invitación válido,
-- ejecuta este script UNA SOLA VEZ tras importar las migraciones del esquema
-- actualizado (incluyendo `008_replace_age_with_birth_date.sql`, donde `users.age`
-- fue sustituido por `users.birth_date`) para disponer de una cuenta fundadora
-- y un primer código de invitación reutilizable.
--
-- IMPORTANTE:
-- 1) Cambia 'tu-correo@super-marta-world.com' por tu correo real ANTES de ejecutar.
-- 2) La cuenta fundadora se inserta con password_hash no utilizable ('!BOOTSTRAP_RESET_REQUIRED!'),
--    sin contraseña por defecto: podrás establecer tu contraseña real desde /password/forgot
--    cuando hayas configurado smtp_password en smw_core/config/config.local.php, o usar el código
--    de invitación 'SMW-BOOT-2026' para registrar nuevas cuentas desde /register.
-- 3) Cambia o revoca el código 'SMW-BOOT-2026' tras completar el alta inicial.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO `users` (
    `player_id`,
    `nickname`,
    `nickname_normalized`,
    `email`,
    `email_normalized`,
    `password_hash`,
    `session_version`,
    `birth_date`,
    `avatar_key`,
    `account_status`,
    `email_verified_at`,
    `invited_by_user_id`,
    `created_at`,
    `updated_at`
)
SELECT
    'SMW-PAPA01',
    'Papa',
    'papa',
    'jmembradoillueca@gmail.com',
    'jmembradoillueca@gmail.com',
    '!BOOTSTRAP_RESET_REQUIRED!',
    1,
    DATE_SUB(DATE(UTC_TIMESTAMP()), INTERVAL 45 YEAR),
    'marta_explorer',
    'active',
    UTC_TIMESTAMP(),
    NULL,
    UTC_TIMESTAMP(),
    UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM `users` LIMIT 1);

INSERT INTO `invitations` (
    `code_hash`,
    `code_display`,
    `inviter_user_id`,
    `max_uses`,
    `usage_count`,
    `expires_at`,
    `status`,
    `created_at`
)
SELECT
    SHA2('SMW-BOOT-2026', 256),
    'SMW-BOOT-2026',
    u.`id`,
    5,
    0,
    DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY),
    'active',
    UTC_TIMESTAMP()
FROM `users` u
WHERE u.`player_id` = 'SMW-PAPA01'
  AND NOT EXISTS (
      SELECT 1 FROM `invitations` WHERE `code_hash` = SHA2('SMW-BOOT-2026', 256)
  )
LIMIT 1;
