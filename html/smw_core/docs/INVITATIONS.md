# Sistema de Invitaciones

## 1. Funcionamiento general
- Gestionado desde `/invitations` (`GET /invitations`, `POST /invitations/create`, `POST /invitations/revoke`).
- Cada código sigue el formato `SMW-XXXX-XXXX` generado con `random_int()` y almacenado con `code_hash` (SHA-256) y `code_display` para consulta, enlace compartible y copiado por el creador.
- Durante el registro, `InvitationService::lockAndValidateForRegistration()` bloquea la fila (`SELECT ... FOR UPDATE`) para impedir que registros simultáneos consuman más usos de los permitidos.

## 2. Enlace corto `/invite/{code}` y previsualización en `/register`
- Cada invitación activa dispone de un enlace canónico construido con `InvitationService::buildInviteUrl()`:
  - Ejemplo: `https://www.super-marta-world.com/invite/SMW-7K4P-9X2M`.
- Tanto `GET /invite/{code}` como `GET /register?invite=...` normalizan el código recibido y realizan una consulta de solo lectura (`InvitationService::previewForRegistration()`), protegida contra enumeración mediante `rate_limits.invitation_preview` (30 peticiones / 600 s por IP, con degradación segura si se supera).
- **Experiencia de llegada:**
  - Si el código está activo y el invitador no está suspendido, se muestra la tarjeta de bienvenida *«¡[Nickname] te ha invitado a Super Marta World!»* con su avatar público y el campo `invitation_code` ya completado (siempre editable).
  - Si la invitación está caducada, agotada, revocada o no existe, se muestra un aviso claro sin revelar datos privados de ningún usuario.
  - Si el visitante ya tiene sesión iniciada, redirige directamente a `/worlds/tenerife`.
- **Metadatos y cabeceras de privacidad:** `/invite/{code}` y `/register?invite=...` incluyen etiquetas Open Graph (`og:title`, `og:description`, `og:image`, `og:url`) para previsualizaciones limpias en WhatsApp/Telegram y devuelven `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, no-cache, must-revalidate, private` y `Referrer-Policy: no-referrer`.

## 3. Compartición móvil, WhatsApp y Tarjeta QR local (sin terceros)
- Desde `/invitations` (tanto en el bloque destacado tras generar una invitación como en cada invitación con estado `active`):
  - **Compartir (nativo):** usa `Web Share API` (`navigator.share({ title, text, url })`) cuando el dispositivo lo soporta, sin duplicar la URL en el texto. Se oculta automáticamente en navegadores sin soporte.
  - **WhatsApp:** enlace directo `https://wa.me/?text=...` pre-formado en servidor (funciona incluso sin JavaScript).
  - **Tarjeta QR descargable (`smw-qr.js` + `smw-invitations.js`):**
    - Generador **ISO/IEC 18004** 100% en JavaScript Vanilla (Versiones 1–10, modo Byte UTF-8, corrección de errores nivel **`H`** — 30% de redundancia, GF(256)/Reed-Solomon y evaluación de las 8 máscaras), sin APIs externas ni CDNs.
    - Renderizada en `<canvas>` a alta resolución (`900 × 1140` px) con estética 16-bit de Super Marta World, emblema central `merengue-cap` (<= 20% del área de la matriz), *quiet zone* >= 4 módulos, pie visible con **`super-marta-world.com`** y el código `SMW-XXXX-XXXX`.
    - Permite descargar el PNG (`super-marta-world-invitacion-SMW-XXXX-XXXX.png`) y, en dispositivos compatibles (`navigator.canShare({ files })`), compartir directamente la imagen PNG.
  - **Copiar enlace** y **Copiar código** con confirmación accesible `aria-live="polite"`.
- Las invitaciones `exhausted`, `expired` o `revoked` ocultan todas las acciones de compartición y QR.

## 4. Envío opcional por correo electrónico (cero retención de PII)
- El formulario `POST /invitations/create` incluye un campo opcional `recipient_email` para crear y enviar la invitación por correo en un solo paso (`Mailer::sendInvitationEmail()`).
- Antes de crear el código en base de datos se validan: formato RFC del correo (rechazando `\r`, `\n`, `\0`), disponibilidad del transporte SMTP (`Mailer::isReady()`) y límites dedicados `invitation_email_cooldown` (1 / 30 s) e `invitation_email_send` (5 / hora) por usuario.
- Si el envío SMTP falla una vez creado el código, la invitación se conserva y se muestra en pantalla junto con su enlace y QR con un aviso claro.
- **Privacidad estricta:** la dirección de correo destinataria **nunca** se guarda en MySQL (`invitations`, `audit_logs.metadata_json`), ni en `storage/logs/*.log`, ni en los mensajes flash de sesión. En `audit_logs` solo se registra `invitation_email_sent` o `invitation_email_failed` con `{"channel":"email"}`.

## 5. Reglas configurables (`config.example.php` / `config.local.php`)
- `invitations.max_active_per_user`: máximo de invitaciones activas simultáneas por jugador (por defecto `10`).
- `invitations.max_total_per_user`: máximo histórico por jugador (`25`).
- `invitations.max_uses_per_code`: usos máximos permitidos por código (`5`).
- `invitations.default_ttl_days` (`14`) / `max_ttl_days` (`90`) / `allow_no_expiration` (`true`).
- `invitations.allow_creator_revoke` (`true`).
- `rate_limits.invitation_preview`, `rate_limits.invitation_email_cooldown`, `rate_limits.invitation_email_send` e `invitation_create`.

## 6. Revocación, caducidad e historial
- Las fechas de caducidad se calculan y comparan estrictamente en `UTC` (formateadas en `Europe/Madrid` solo a efectos visuales en el correo de invitación).
- El creador puede revocar sus invitaciones activas; esto impide futuros registros y genera una notificación discreta (`invitation_revoked`), conservando intactos los registros históricos de `invitation_uses`.
