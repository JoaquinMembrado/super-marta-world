# Instalación mediante SFTP dentro de `html/` (PHP 8.5 + MySQL 8)

## Requisitos del servidor
- PHP **8.5** (con extensiones `pdo_mysql`, `openssl`, `mbstring`, `session`, `json`).
- MySQL **8.0** (`InnoDB`, `utf8mb4_unicode_ci`).
- Apache con `mod_rewrite` y HTTPS activo.
- Sin Composer, sin SSH y sin Cron.

## Pasos de despliegue
1. **No elimines ni modifiques** las carpetas originales de la raíz del hosting (`cgi-bin`, `data`, `errors`, `html`, `logs`, `tmp`) ni modifiques `html/.htaccess` salvo necesidad acreditada del proyecto.
2. **Sube todo el contenido de la carpeta `html/`** dentro de la carpeta `html/` del servidor mediante SFTP:
   - `html/index.php`
   - `html/.htaccess`
   - `html/assets/`
   - `html/smw_core/`
3. **Importa la base de datos en phpMyAdmin** en este orden:
   1. `html/smw_core/database/migrations/001_phase1_infrastructure_check.sql`
   2. `html/smw_core/database/migrations/002_phase2_users_social.sql`
   3. *(Solo si ya existía una tabla `users` previa)* `html/smw_core/database/migrations/003_phase2_session_version.sql`
   4. *(Opcional para el primer arranque)* Edita el correo de `html/smw_core/database/seeds/001_bootstrap_first_invite.sql` e impórtalo una sola vez para disponer de la cuenta fundadora y el código de invitación inicial `SMW-BOOT-2026`.
   5. *(Fase 3 — Mundos y Minijuegos)* `html/smw_core/database/migrations/004_phase3_worlds_missions_games.sql`
   6. *(Fase 3 — Mapa Isla de Tenerife)* `html/smw_core/database/seeds/002_seed_world_tenerife.sql`
4. **Configura `html/smw_core/config/config.local.php`**:
   - Verifica los datos de conexión MySQL (`db.*`).
   - Completa `'smtp_password'` con la contraseña real de `no-reply@super-marta-world.com` y cambia `'configured' => true` dentro de `'mail'` (`smtp.buzondecorreo.com`, puerto `465`, cifrado `'ssl'`).
   - Mantén `'env' => 'production'` y `'debug' => false`.
5. **Permisos recomendados por SFTP:** Carpetas en `0755` y archivos en `0644`.
6. **Pruebas obligatorias tras subir:**
   - Visita `https://www.super-marta-world.com/smw_core/config/config.local.php` -> debe devolver **403 Forbidden** (nunca el contenido).
   - Visita `https://www.super-marta-world.com/smw_core/database/migrations/002_phase2_users_social.sql` -> debe devolver **403 Forbidden**.
   - Visita `https://www.super-marta-world.com/` -> debe mostrar la pantalla inicial de Super Marta World.
   - Visita `https://www.super-marta-world.com/infra/salud` -> debe devolver JSON con `"database_connected": true` y `php_version` 8.5.x.
