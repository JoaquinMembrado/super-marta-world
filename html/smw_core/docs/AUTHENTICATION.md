# Autenticación, Registro, Verificación y Sesiones (Fase 2 · PHP 8.5)

## 1. Registro mediante invitación
- Rutas: `GET /register`, `POST /register`.
- Exige un código de invitación activo, no revocado, no caducado (comparado en UTC) y con usos disponibles.
- Normalización de nickname (`NicknameValidator`): recorte de espacios extremos, colapso de espacios múltiples a espacio simple, 3–20 caracteres (`[\p{L}\p{N}_-]`) y unicidad insensible a mayúsculas/minúsculas (`nickname_normalized`).
- Transacción MySQL (`AuthService::register` + `InvitationService::lockAndValidateForRegistration`): bloquea la fila de la invitación (`FOR UPDATE`), valida disponibilidad, crea el usuario con `account_status = 'pending_verification'`, genera su `player_id` único (`SMW-XXXXXX`), registra el uso en `invitation_uses` e incrementa `usage_count`. No crea amistad automática entre invitador e invitado.

## 2. Verificación de correo electrónico
- Rutas: `GET /verify-email?token=...`, `GET /verify-email/resend`, `POST /verify-email/resend`.
- Token aleatorio de 32 bytes (`random_bytes(32)`), almacenando únicamente su hash SHA-256 en `email_verification_tokens`.
- Es de un solo uso (`used_at`) y caduca según `mail.verification_ttl_hours` (24 horas por defecto). Al reenviar, los tokens anteriores no usados se invalidan.
- Mientras `email_verified_at` sea `NULL`, el usuario no puede iniciar sesión ni acceder a `/profile`, `/friends`, `/blocks`, `/invitations` ni `/notifications`. Sin autenticar únicamente pueden consultarse `/`, `/infra/salud`, `/register`, `/verify-email`, `/verify-email/resend`, `/login`, `/password/forgot`, `/password/reset` y `/players/{playerId}` (perfil público mínimo).

## 3. SMTP y configuración en `config.local.php`
El cliente nativo `SMW\Services\Mailer` soporta conexión directa por socket SSL/TLS (`smtp`) y `mail()`:
- `mail.smtp_host`: `'smtp.buzondecorreo.com'`
- `mail.smtp_port`: `465`
- `mail.smtp_encryption`: `'ssl'`
- `mail.smtp_username`: `'no-reply@super-marta-world.com'`
- `mail.from_email`: `'no-reply@super-marta-world.com'`
- **Pendiente de completar por el administrador:** sustituir `'smtp_password'` por la contraseña real del buzón en `html/smw_core/config/config.local.php` y cambiar `'configured' => true`.

## 4. Login, recuperación, cambio de contraseña y sesiones
- Hashing de contraseñas mediante `PASSWORD_ARGON2ID` (respaldo `PASSWORD_BCRYPT` coste 12).
- `SessionManager::regenerate(true)` tras cada login y cambio de contraseña para prevenir fijación de sesión.
- Cookies `HttpOnly`, `SameSite=Lax` y `Secure` en producción/HTTPS.
- Recuperación (`GET/POST /password/forgot` y `GET/POST /password/reset`): respuesta neutra sin enumeración de cuentas, tokens SHA-256 de un solo uso, caducidad configurable (`mail.password_reset_ttl_minutes`, 60 min) e invalidación de tokens previos y de todas las sesiones activas mediante incremento de `users.session_version`.
- Cambio de contraseña autenticado (`GET/POST /profile/password`): exige contraseña actual, valida fortaleza de la nueva clave, incrementa `session_version` (cerrando el resto de dispositivos) y regenera la sesión actual.
