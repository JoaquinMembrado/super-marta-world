# Sistema de Invitaciones

## 1. Funcionamiento general (flujo simplificado para jugadores)
- **Área de jugador (`/invitations`):** `GET /invitations`, `POST /invitations/create` y `POST /invitations/send-email`.
  - Flujo **«generar, compartir y olvidar»**: el jugador genera una invitación en un clic (sin elegir usos, caducidad ni introducir un correo previo), ni ve un historial de códigos previos ni botones de revocación.
  - Todas las invitaciones generadas por jugadores se crean en servidor con valores fijos: **`5` usos máximos** (`InvitationService::USER_DEFAULT_MAX_USES`) y **`14` días de caducidad** (`InvitationService::USER_DEFAULT_TTL_DAYS`), ignorando cualquier parámetro distinto enviado por POST.
  - Cada código sigue el formato `SMW-XXXX-XXXX` generado con `random_int()` y almacenado con `code_hash` (SHA-256) y `code_display`.
  - Durante el registro, `InvitationService::lockAndValidateForRegistration()` bloquea la fila (`SELECT ... FOR UPDATE`) para impedir que registros simultáneos consuman más usos de los permitidos.
  - Al completarse un registro con la invitación, el invitador recibe una notificación positiva en `/notifications` (`invitation_used`) y queda vinculado automáticamente como amigo del nuevo jugador.
- **Gestión administrativa (`/merengue/invitations`):**
  - El administrador dispone de visibilidad completa del histórico de invitaciones (activas, agotadas, caducadas y revocadas), filtros por estado, creador o código, detalle de jugadores registrados con cada invitación, copiado rápido del enlace en las activas y acción de **Revocar** (`POST /merengue/invitations/{id}/revoke`).
  - La revocación administrativa es silenciosa para el jugador, conserva intactos los registros históricos de `invitation_uses` y queda registrada en `audit_logs` (`admin_invitation_revoked`) con `actor_admin_id` y sin PII.

## 2. Enlace corto `/invite/{code}` y previsualización en `/register`
- Cada invitación activa dispone de un enlace canónico construido con `InvitationService::buildInviteUrl()`:
  - Ejemplo: `https://www.super-marta-world.com/invite/SMW-7K4P-9X2M`.
- Tanto `GET /invite/{code}` como `GET /register?invite=...` normalizan el código recibido y realizan una consulta de solo lectura (`InvitationService::previewForRegistration()`), protegida contra enumeración mediante `rate_limits.invitation_preview` (30 peticiones / 600 s por IP, con degradación segura si se supera).
- **Experiencia de llegada:**
  - Si el código está activo y el invitador no está suspendido, se muestra la tarjeta de bienvenida *«¡[Nickname] te ha invitado a Super Marta World!»* con su avatar público y el campo `invitation_code` ya completado (siempre editable).
  - Si la invitación está caducada, agotada, revocada o no existe, se muestra un aviso claro sin revelar datos privados de ningún usuario.
  - Si el visitante ya tiene sesión iniciada, redirige directamente a `/worlds/tenerife`.
- **Metadatos y cabeceras de privacidad:** `/invite/{code}` y `/register?invite=...` incluyen etiquetas Open Graph (`og:title`, `og:description`, `og:image`, `og:url`) para previsualizaciones limpias en WhatsApp/Telegram y devuelven `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, no-cache, must-revalidate, private` y `Referrer-Policy: no-referrer`.

## 3. Compartición inmediata en móvil, WhatsApp y Tarjeta QR local (sin terceros)
- En `/invitations`, inmediatamente tras generar la invitación (bloque flash PRG *«¡Invitación lista para compartir!»*):
  - **Compartir (nativo):** usa `Web Share API` (`navigator.share({ title, text, url })`) cuando el dispositivo lo soporta, sin duplicar la URL en el texto. Se oculta automáticamente en navegadores sin soporte.
  - **WhatsApp:** enlace directo `https://wa.me/?text=...` pre-formado en servidor (funciona incluso sin JavaScript).
  - **Tarjeta QR descargable (`smw-qr.js` + `smw-invitations.js`):**
    - Generador **ISO/IEC 18004** 100% en JavaScript Vanilla (Versiones 1–10, modo Byte UTF-8, corrección de errores nivel **`H`** — 30% de redundancia, GF(256)/Reed-Solomon y evaluación de las 8 máscaras), sin APIs externas ni CDNs.
    - Renderizada en `<canvas>` a alta resolución (`900 × 1140` px) con estética 16-bit de Super Marta World, emblema central `merengue-cap` (<= 20% del área de la matriz), *quiet zone* >= 4 módulos, pie visible con **`super-marta-world.com`** y el código `SMW-XXXX-XXXX`.
    - Permite descargar el PNG (`super-marta-world-invitacion-SMW-XXXX-XXXX.png`) y, en dispositivos compatibles (`navigator.canShare({ files })`), compartir directamente la imagen PNG.
  - **Copiar enlace** y **Copiar código** con confirmación accesible `aria-live="polite"`.

## 4. Envío opcional por correo electrónico tras generar (cero retención de PII)
- Al generarse la invitación, la tarjeta *«¡Invitación lista para compartir!»* incluye el botón **Enviar por correo** como opción de compartición adicional junto a Compartir, WhatsApp, QR y Copiar enlace/código (`POST /invitations/send-email`).
- El servidor valida que la invitación pertenezca al usuario autenticado y siga activa (`InvitationService::findActiveForCreator()`), el formato RFC del correo (rechazando `\r`, `\n`, `\0`), la disponibilidad del transporte SMTP (`Mailer::isReady()`) y los límites dedicados `invitation_email_cooldown` (1 / 30 s) e `invitation_email_send` (5 / hora) por usuario.
- Tras enviar el correo (o si ocurre algún aviso/error), la tarjeta de esa misma invitación permanece visible para seguir compartiéndola por WhatsApp, QR o enviándola a otro amigo.
- **Privacidad estricta:** la dirección de correo destinataria **nunca** se guarda en MySQL (`invitations`, `audit_logs.metadata_json`), ni en `storage/logs/*.log`, ni en los mensajes flash de sesión. En `audit_logs` solo se registra `invitation_email_sent` o `invitation_email_failed` con `{"channel":"email"}`.

## 5. Reglas configurables (`config.example.php` / `config.local.php`)
- `invitations.max_active_per_user`: máximo de invitaciones activas simultáneas por jugador (por defecto `10`). Se ha eliminado el límite histórico total para no bloquear a jugadores habituales.
- `invitations.default_max_uses`: `5` (fijado por servidor en la creación de jugador).
- `invitations.default_ttl_days`: `14` (fijado por servidor en la creación de jugador).
- `invitations.allow_creator_revoke`: `false` (revocación reservada al administrador en `/merengue/invitations`).
- `rate_limits.invitation_preview`, `rate_limits.invitation_email_cooldown`, `rate_limits.invitation_email_send`, `rate_limits.invitation_create` y `rate_limits.admin_invitation_action`.

## 6. Caducidad y sincronización de estados
- Las fechas de caducidad se calculan y comparan estrictamente en `UTC` (formateadas en `Europe/Madrid` en el correo y en `/merengue/invitations`).
- Al consultar `/merengue/invitations`, `AdminInvitationService::syncStaleStatuses()` actualiza automáticamente las invitaciones `active` caducadas o agotadas sin necesidad de Cron.
