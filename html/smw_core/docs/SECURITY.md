# Seguridad y Privacidad — Fase 2 (PHP 8.5 + MySQL 8)

## Medidas implementadas
- **Contraseñas:** hashing con Argon2id (respaldo Bcrypt coste 12). Nunca en texto plano ni enviadas por correo.
- **Tokens:** generación con `random_bytes(32)` y almacenamiento exclusivo de su hash SHA-256 en base de datos, con caducidad UTC y un solo uso (verificación, recuperación y refresh tokens rotativos).
- **Sesiones persistentes:** cookies `HttpOnly`, `SameSite=Lax`, `Secure` en producción/HTTPS, `session.use_strict_mode=1`, regeneración de ID en login y cambio de clave, Access Token firmado HMAC-SHA256 de 1 día (`SMW_ACCESS`), Refresh Token rotativo en `auth_refresh_tokens` (`SMW_REFRESH`) con detección de reutilización y revocación de familia, e invalidación global de sesiones y tokens activos mediante `users.session_version` al cambiar o restablecer contraseña.
- **SQL Injection:** consultas preparadas PDO (`ATTR_EMULATE_PREPARES => false`) en toda la aplicación.
- **Condiciones de carrera:** transacciones MySQL con `SELECT ... FOR UPDATE` en registro con invitación, verificación, recuperación, cambio de clave, invitaciones, amistades y bloqueos.
- **CSRF y XSS:** token CSRF verificado en todas las operaciones `POST` que modifican estado, escape de salida con `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` y redirecciones internas validadas en `Response::redirect()`.
- **Protección de archivos en `html/`:** bloqueo de `smw_core/` y archivos ocultos en `html/.htaccess` (sin modificarlo), `.htaccess` `Require all denied` / `Deny from all` e `index.php` 403 en todas las subcarpetas de `smw_core/`.
- **Rate Limiting sin Cron:** tabla `rate_limits` en MySQL usando `REMOTE_ADDR` (no cabeceras `X-Forwarded-For` falsificables) y limpieza acotada oportunista.
- **Privacidad de menores:** sin chat abierto ni mensajería privada, sin mecánicas de presión emocional, fecha de cumpleaños privada por defecto (con cálculo dinámico de edad y sin registrar la fecha en `audit_logs`), búsqueda de jugadores exclusivamente mediante `player_id` y ocultación de perfiles públicos al usuario bloqueado sin revelar el bloqueo.

## Limitaciones documentadas
- **SMTP pendiente de contraseña:** `config.local.php` ya incluye `smtp.buzondecorreo.com:465` (SSL) y `no-reply@super-marta-world.com`, pero hasta completar `smtp_password` y `'configured' => true`, no saldrán correos reales de verificación ni recuperación.
- **IP compartidas (NAT/CGNAT):** la limitación de peticiones por IP comparte contador si varios jugadores navegan tras la misma red pública o operador móvil.
- **Sin eliminación oportunista de logs antiguos fuera de tráfico web:** la rotación de archivos `.log` y purga de `rate_limits` se ejecuta oportunistamente durante peticiones reales al no existir Cron.
- **Cambio de correo electrónico:** no habilitado en esta fase (requiere flujo de verificación dedicado).
- **Cumplimiento normativo (LOPDGDD / RGPD menores):** las medidas técnicas de minimización y privacidad por defecto no sustituyen el asesoramiento legal ni los consentimientos parentales que pudieran aplicar según el uso real de la plataforma.
