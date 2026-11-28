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

## 4. Login, recuperación, cambio de contraseña y sesiones persistentes
- Hashing de contraseñas mediante `PASSWORD_ARGON2ID` (respaldo `PASSWORD_BCRYPT` coste 12).
- `SessionManager::regenerate(true)` tras cada login y cambio de contraseña para prevenir fijación de sesión, con `security.session_lifetime` alineado a 1 día (`86400` s).
- **Sesión persistente mediante Access Token (1 día) + Refresh Token rotativo (`AuthTokenService`):**
  - Al iniciar sesión se emiten dos cookies `HttpOnly`, `SameSite=Lax` y `Secure` en producción/HTTPS:
    - `SMW_ACCESS`: Access Token firmado con HMAC-SHA256 (`HS256`) y vigencia de **1 día (`86400` s)** con `sub`, `ver` (`session_version`), `fid` (`family_id`), `jti`, `iat` y `exp`.
    - `SMW_REFRESH`: Refresh Token opaco de 256 bits (`random_bytes(32)`) con vigencia deslizable de **30 días (`2592000` s)**, almacenado exclusivamente como hash SHA-256 en `auth_refresh_tokens`.
  - Si la sesión PHP caduca o se reinicia el navegador, `AuthService::currentUser()` restaura automáticamente la sesión desde `SMW_ACCESS` (mientras esté vigente) o rotando `SMW_REFRESH` de forma transparente (generando un nuevo `SMW_ACCESS` de 1 día y un nuevo `SMW_REFRESH` de 30 días en la misma familia).
  - La rotación incluye ventana de gracia de 30 segundos (`security.refresh_grace_seconds`) para peticiones concurrentes y **detección de reutilización**: si un refresh token ya rotado se reutiliza fuera de la ventana de gracia, se revoca toda la familia y se exige nuevo inicio de sesión.
  - Endpoint explícito opcional: `POST /api/v1/auth/refresh` (protegido por CSRF y rate limiting).
  - Al cerrar sesión (`POST /logout`), se revoca la familia del dispositivo actual y se borran ambas cookies sin cerrar sesión en otros dispositivos.
- Recuperación (`GET/POST /password/forgot` y `GET/POST /password/reset`): respuesta neutra sin enumeración de cuentas, tokens SHA-256 de un solo uso, caducidad configurable (`mail.password_reset_ttl_minutes`, 60 min) e invalidación de tokens previos y de todas las sesiones y refresh tokens activos mediante incremento de `users.session_version` y revocación masiva en `auth_refresh_tokens`.
- Cambio de contraseña autenticado (`GET/POST /profile/password`): exige contraseña actual, valida fortaleza de la nueva clave, incrementa `session_version`, revoca todos los refresh tokens previos (cerrando el resto de dispositivos), regenera la sesión actual y emite un nuevo par de tokens para el dispositivo en curso.
