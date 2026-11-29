# SUPER MARTA WORLD — PROMPT DE DESARROLLO · COMPARTIR INVITACIONES POR MÓVIL / WHATSAPP, ENLACE DIRECTO, TARJETA QR Y ENVÍO POR E-MAIL

## Enlace corto `/invite/{code}` con pre-relleno y bienvenida en `/register`, compartición nativa móvil y WhatsApp, tarjeta QR descargable con `super-marta-world.com` (100% sin dependencias externas) y envío opcional por correo electrónico con cero retención de PII

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8 + JavaScript Vanilla y especialista en seguridad web, UX móvil y privacidad de menores**.

En **Super Marta World**, el sistema de invitaciones (`/invitations`) ya permite a los jugadores autenticados generar códigos `SMW-XXXX-XXXX` con límite de usos y caducidad, copiarlos al portapapeles y revocarlos, y `/register` ya admite `?invite=` por query string. Sin embargo, compartir una invitación desde el móvil sigue siendo manual y poco amigable: requiere copiar el código, escribir el mensaje a mano y pedir al invitado que entre en la web y pegue el código.

Vamos a evolucionar el flujo completo de invitaciones para ofrecer una experiencia moderna, segura y pensada para móvil y escritorio:

1. **Enlace corto compartible `/invite/SMW-XXXX-XXXX`:** al abrirlo lleva directamente al registro con el código ya completado y un aviso amigable indicando quién invita (o el motivo claro si el enlace caducó, se agotó o fue revocado), además de metadatos Open Graph para una previsualización cuidada en WhatsApp y otras apps.
2. **Compartición instantánea en móvil y WhatsApp:** botón nativo del sistema operativo (`Web Share API` para WhatsApp, Telegram, SMS, AirDrop, etc.), botón directo de **WhatsApp** (`wa.me`) y botón **Copiar enlace**, disponibles tanto nada más crear la invitación como en cada invitación activa del listado.
3. **Tarjeta QR bonita y descargable con `super-marta-world.com`:** generada 100% en cliente sin dependencias externas ni APIs de terceros, con estética **Super Marta World**, emblema central (`merengue-cap`), alta corrección de errores (nivel `H`), pie visible con **`super-marta-world.com`** y el código, lista para escanear en persona, descargar en PNG o compartir como imagen desde el móvil.
4. **Envío opcional por correo electrónico al crear la invitación:** campo opcional de e-mail dentro del formulario *«Generar nuevo código»* (crear y enviar en un solo paso), usando el `Mailer` SMTP existente, con protección anti-spam y **cero retención del correo del destinatario** en base de datos, logs y auditoría.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§5 Registro, §6 Sistema de invitaciones, §19 Privacidad y seguridad).
- `html/index.php` (instanciación de servicios/controladores y registro de rutas).
- `html/smw_core/config/config.example.php` (`app.url`, `mail`, `invitations`, `rate_limits`, `security.csp`).
- `html/smw_core/app/Core/Router.php`, `Response.php` y `View.php`.
- `html/smw_core/app/Security/SecurityHeaders.php`.
- `html/smw_core/app/Services/InvitationService.php`, `Mailer.php`, `RateLimiter.php` y `AuditLogger.php`.
- `html/smw_core/app/Controllers/InvitationController.php` y `AuthController.php`.
- `html/smw_core/views/layouts/main.php`.
- `html/smw_core/views/invitations/index.php` y `html/smw_core/views/auth/register.php`.
- `html/assets/js/smw-base.js`, `html/assets/css/smw-base.css`, `html/assets/css/smw-phase2.css`.
- `html/assets/images/merengue-cap.svg` y `html/assets/icons/icon-192.png` / `icon-512.png`.
- `html/sw.js` (precacheo y exclusiones PWA).
- `html/smw_core/docs/INVITATIONS.md`, `SECURITY.md`, `README.md` y `CHANGELOG.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Node.js ni librerías externas.
- **Cero CDNs y cero APIs externas de QR:** queda **terminantemente prohibido** llamar a servicios externos (como `api.qrserver.com`, Google Charts o CDNs de librerías JS) para generar el QR. Además de romper la CSP, filtraría códigos privados de invitación a terceros. El generador de QR debe vivir íntegramente en archivos propios bajo `html/assets/js/`.
- **CSP estricta (`script-src 'self'`, `img-src 'self' data:`):**
  - Prohibido añadir `<script>` inline o atributos `onclick="..."`, `onsubmit="..."`, `onload="..."`.
  - Toda la lógica interactiva (compartir, WhatsApp, copiar enlace, modal QR, renderizado Canvas y descarga/compartición PNG) debe residir en archivos JS propios bajo `html/assets/js/` enlazados con `defer` y manejados mediante atributos `data-*`.
- **Sin migración SQL obligatoria:** el esquema actual de `invitations` ya dispone de `code_display`, `code_hash`, `inviter_user_id`, `max_uses`, `usage_count`, `expires_at` y `status`. Como **no** se almacena el e-mail del destinatario en base de datos, **no** se requiere ninguna nueva migración SQL.
- **Privacidad estricta (RGPD y protección de menores):**
  - El e-mail destinatario introducido en el formulario de invitación **nunca** debe persistirse en MySQL, ni en `audit_logs.metadata_json`, ni en `storage/logs/*.log`, ni almacenarse innecesariamente en sesión.
  - En las rutas públicas `/invite/{code}` y `/register?invite=...`, **nunca** exponer `email`, `player_id`, `birth_date`, `inviter_user_id` ni historial de usos; únicamente el `nickname` público (y opcionalmente la ruta del avatar público) cuando el código sea actualmente **válido**.
- **SEO y cabeceras en rutas de invitación:** `/invite/{code}` y `/register?invite=...` deben devolver `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, no-cache, must-revalidate, private` y `Referrer-Policy: no-referrer` para evitar que buscadores indexen enlaces privados o que el código se filtre por cabecera `Referer`.

---

### 3. ENLACE CORTO `/invite/{code}` Y EXPERIENCIA DE LLEGADA EN `/register`

#### 3.1. Construcción canónica del enlace compartible
Añade en `html/smw_core/app/Services/InvitationService.php` un método reutilizable:
- `buildInviteUrl(string $codeDisplay): string`
  - Toma `rtrim((string) $this->config->get('app.url', 'https://www.super-marta-world.com'), '/')` y construye `{baseUrl}/invite/{code_display}` (con el código normalizado y escapado con `rawurlencode()`).
  - Ejemplo real: `https://www.super-marta-world.com/invite/SMW-7K4P-9X2M`.
  - Devuelve también `invite_url` en cada fila de `listByCreator()` y en el resultado exitoso de `createInvitation()` (junto a `invitation_id`, `code_display` y `expires_at`).

#### 3.2. Ruta pública `/invite/{code}` y compatibilidad con `/register?invite=...`
- Registra en `html/index.php`:
  - `GET /invite/{code}` → `$authController->showRegisterFromInvite($req, $params)` (nota: `Router::compilePattern()` ya acepta `[a-zA-Z0-9_-]+`, compatible con `SMW-XXXX-XXXX` en mayúsculas o minúsculas).
- Inyecta `InvitationService` en `AuthController` (`html/index.php` y constructor de `AuthController`).
- Tanto `GET /invite/{code}` como `GET /register?invite=...` deben compartir un único flujo privado en `AuthController`:
  1. Si `$this->auth->currentUser() !== null`, redirigir a `/worlds/tenerife` (comportamiento coherente con `/register`).
  2. Normalizar el código recibido mediante `InvitationService::normalizeCode($rawCode)`.
  3. Si el código no está vacío, aplicar un límite defensivo anti-enumeración en `RateLimiter` (`invitation_preview`, por IP, ej. `30` peticiones / `600` s, bloqueo `600` s):
     - Si el límite se supera, **no** bloquear el registro ni lanzar error 500: simplemente omitir la consulta de previsualización (`invitePreview = null`) y mostrar el formulario normal con el código pre-rellenado (degradación segura).
  4. Consultar `InvitationService::previewForRegistration(string $rawCode): array` (solo lectura, sin `FOR UPDATE` ni consumo de usos):
     - Devuelve:
       - `'state'`: `'valid' | 'expired' | 'exhausted' | 'revoked' | 'invalid'`
       - `'code_display'`: código normalizado
       - `'inviter_nickname'`: `?string` (**solo** relleno si `state === 'valid'` y el invitador no está `suspended`)
       - `'inviter_avatar_url'`: `?string` (ruta pública `/assets/images/avatars/...` resuelta desde `config.profile.avatars`, **solo** si `state === 'valid'`)
     - Si `expires_at` está en el pasado pero `status` en BD sigue `'active'`, reportar `'state' => 'expired'` sin requerir escritura innecesaria en GET.
  5. Renderizar directamente `auth/register` (sin salto de redirección extra en `/invite/{code}`, para mantener la URL limpia en el móvil y facilitar la lectura de Open Graph por WhatsApp/Telegram) con:
     - `$old['invitation_code']` ya pre-rellenado con el código normalizado.
     - `$invitePreview` con el resultado de `previewForRegistration()`.
     - Cabeceras de respuesta HTTP:
       - `X-Robots-Tag: noindex, nofollow`
       - `Cache-Control: no-store, no-cache, must-revalidate, private`
       - `Referrer-Policy: no-referrer`

#### 3.3. Aviso visual en `views/auth/register.php` y metadatos Open Graph
- **En `html/smw_core/views/auth/register.php`:**
  - Si `$invitePreview['state'] === 'valid'`: mostrar sobre el formulario una tarjeta/alerta amigable (`smw-invite-banner smw-invite-banner-valid`) con el avatar público del invitador (si existe) y el mensaje:
    - *«¡**[Nickname]** te ha invitado a Super Marta World!»*
    - *«Tu código de invitación ya está completado. Solo crea tu personaje para comenzar la aventura.»*
  - Si `$invitePreview['state']` es `'expired'`, `'exhausted'`, `'revoked'` o `'invalid'`: mostrar una alerta clara (`smw-alert smw-alert-warn`) indicando el motivo específico (caducada, agotada, revocada o no válida) y recordando que puede introducir otro código válido en el campo inferior.
  - Mantener siempre editable `<input id="invitation_code" ...>` para permitir correcciones manuales.
- **En `html/smw_core/views/layouts/main.php`:**
  - Añadir soporte opcional para `$ogMeta` (`array<string, string>`, escapado con `$e(...)`) dentro de `<head>` y `$extraScripts` (`array<int, string>`) antes de `</body>`.
  - En `/invite/{code}` (y `/register?invite=...`), pasar metadatos Open Graph para que WhatsApp, Telegram o iMessage muestren una tarjeta bonita al compartir el enlace:
    - `og:type`: `website`
    - `og:site_name`: `Super Marta World`
    - `og:title`: si `valid`, `¡{Nickname} te invita a Super Marta World!`; en caso contrario, `Invitación a Super Marta World`
    - `og:description`: `Únete a la aventura en Super Marta World. Entra con tu invitación y crea tu personaje en segundos.`
    - `og:image`: `{baseUrl}/assets/icons/icon-512.png`
    - `og:url`: `{baseUrl}/invite/{code}`

---

### 4. COMPARTICIÓN MÓVIL, WHATSAPP Y TARJETA QR BONITA (`super-marta-world.com`)

#### 4.1. Generador QR puro en JavaScript (`html/assets/js/smw-qr.js`)
Crea un módulo JavaScript Vanilla autónomo (`window.SMWQR`, sin dependencias, compatible con `script-src 'self'`) que implemente generación real de códigos QR según **ISO/IEC 18004**:
- **Modo Byte (UTF-8)** con selección automática de versión (**Versiones 1 a 10**, más que suficiente para URLs de hasta ~115 bytes en nivel `H`).
- **Corrección de errores nivel `H` (30% de redundancia)** obligatoria para garantizar lectura instantánea incluso con el emblema central superpuesto.
- Implementación completa y verificada de:
  - Codificación de bits (modo `0100`, longitud, datos, terminador, padding `0xEC`/`0x11`).
  - Polinomios generadores y bloques **Reed-Solomon en GF(256)** con polinomio primitivo `0x11D` (incluyendo intercalado correcto de bloques de datos y bloques de corrección para versiones 2–10 en nivel `H`).
  - Patrones de búsqueda (finder), separadores, patrones de alineamiento por versión, timing patterns, dark module, información de formato (con BCH 15,5 y máscara `0x5412`) e información de versión (BCH 18,6 para versiones >= 7).
  - Evaluación de las **8 máscaras estándar** aplicando las 4 reglas de penalización ISO para elegir la matriz óptima más fácil de escanear.
- API limpia expuesta en `window.SMWQR`:
  - `encode(text, eccLevel = 'H')` → devuelve `{ version, size, modules }` (matriz booleana `size × size`).

#### 4.2. Tarjeta QR estética y escaneable (`html/assets/js/smw-invitations.js`)
Crea `html/assets/js/smw-invitations.js` (cargado solo en `/invitations` vía `$extraScripts`, junto a `smw-qr.js`) para dibujar una **tarjeta QR de alta resolución en `<canvas>` (`900 × 1140` px)** con la identidad visual 16-bit de **Super Marta World**:

- **Composición visual de la tarjeta QR:**
  1. **Fondo y marco:** degradado nocturno de aventura (`#152b59` → `#234c8c` → `#171e38`), doble marco estilo pixel-art con borde dorado (`#f7c948`) y sombra profunda (`#090d1a`), más discretas estrellas decorativas en las esquinas superiores.
  2. **Cabecera:**
     - Título principal en dorado: **`SUPER MARTA WORLD`**
     - Subtítulo en azul cielo (`#38bdf8`): **`¡INVITACIÓN DE AVENTURA!`**
     - Línea de contexto en blanco suave: **`Te invita {Nickname}`**
  3. **Bloque central del QR (prioridad absoluta a la legibilidad de cámara):**
     - Panel interior blanco puro (`#ffffff`) con esquinas redondeadas limpias y borde sutil (`#f7c948` / `#3b4b80`).
     - **Zona tranquila (*quiet zone*) obligatoria** de al menos **4 módulos** en blanco puro alrededor de los 4 lados del QR.
     - Módulos QR dibujados con alto contraste (`#11162b` sobre `#ffffff`) con alineación exacta a píxel entero (evitar difuminado sub-píxel).
     - **Emblema central:** caja redondeada blanca con borde oscuro/dorado centrada sobre el QR mostrando el icono de la gorra (`/assets/images/merengue-cap.svg` con carga segura y respaldo a `/assets/icons/icon-192.png` o dibujo vectorial en Canvas si la imagen fallase). El emblema **nunca** debe superar el **18–20% del área total** de la matriz QR (respetando con margen el 30% de corrección de nivel `H`).
  4. **Pie de marca (requisito obligatorio):**
     - Pastilla destacada con el dominio **`super-marta-world.com`** bien legible (tipografía nítida en alto contraste).
     - Código legible en tipografía monoespaciada dorada: **`SMW-XXXX-XXXX`**.
     - Microcopy inferior: *«Escanea el QR para entrar con tu código ya completado»*.
- **Dato codificado en el QR:** exactamente la URL completa de invitación (`https://www.super-marta-world.com/invite/SMW-XXXX-XXXX`), de modo que cualquier cámara móvil iOS/Android abra el navegador directamente en la página con el código rellenado.

#### 4.3. Acciones de compartición en `/invitations` y Modal QR
En `html/smw_core/views/invitations/index.php` (sin JS inline, usando `data-invite-code`, `data-invite-url`, `data-inviter-name`):

1. **Bloque destacado tras crear una invitación (`$createdCode` / `$createdInviteUrl`):**
   - Mostrar el código `SMW-XXXX-XXXX` y el enlace corto completo `https://www.super-marta-world.com/invite/SMW-XXXX-XXXX`.
   - Barra de acciones rápidas lista para un solo toque en móvil:
     - **Compartir** (dispara `navigator.share({ title, text, url })`; si el navegador no soporta Web Share API, se oculta automáticamente mediante clase CSS/JS para no mostrar botones inútiles).
     - **WhatsApp** (enlace `<a href="https://wa.me/?text=..." target="_blank" rel="noopener noreferrer">` pre-formado en servidor para funcionar incluso sin JS).
     - **Ver QR bonito** (abre el modal con la tarjeta QR lista para escanear, descargar o compartir como imagen).
     - **Copiar enlace** y **Copiar código** (con feedback accesible `aria-live="polite"`).
2. **Listado de «Códigos generados»:**
   - Para cada invitación con `status === 'active'`, ofrecer en una fila de acciones compacta y responsive:
     - **Compartir** (nativo móvil si hay soporte `navigator.share`)
     - **WhatsApp**
     - **QR** (abre el modal QR para ese código concreto)
     - **Copiar enlace**
     - **Copiar código**
     - **Revocar** (manteniendo el formulario POST CSRF existente)
   - Para invitaciones `exhausted`, `expired` o `revoked`, **ocultar** las acciones de compartir y QR (evitando que el usuario comparta enlaces que ya no funcionan).
3. **Modal accesible de Tarjeta QR (único reutilizable en `views/invitations/index.php`):**
   - Elemento `<dialog id="smw-qr-modal" class="smw-qr-modal">` (con cierre por botón `×`, tecla `Escape` y clic en el fondo; fallback accesible si un navegador antiguo no soporta `showModal()`).
   - Muestra el `<canvas>` de la tarjeta QR escalado responsivamente para móvil y escritorio, más los botones:
     - **Descargar QR (PNG):** descarga `super-marta-world-invitacion-SMW-XXXX-XXXX.png` desde `canvas.toBlob()` (o `toDataURL('image/png')`).
     - **Compartir imagen QR:** visible únicamente si el dispositivo soporta Web Share API con archivos (`navigator.canShare && navigator.canShare({ files: [pngFile] })`), permitiendo mandar directamente la tarjeta PNG por WhatsApp, Telegram o AirDrop junto al texto y enlace.
     - **Enviar por WhatsApp** y **Copiar enlace** como accesos rápidos dentro del propio modal.
4. **Texto pre-rellenado al compartir:**
   - **Web Share API (`navigator.share`):**
     - `title`: `Invitación a Super Marta World`
     - `text`: `¡Hola! Te invito a jugar conmigo en Super Marta World. Entra con este enlace y tu código ya estará completado:`
     - `url`: `{inviteUrl}` *(no repetir la URL dentro de `text` para evitar enlaces duplicados en iOS/Android/WhatsApp)*.
   - **Botón directo de WhatsApp (`https://wa.me/?text=...`):**
     - `¡Hola! Te invito a jugar conmigo en Super Marta World. Entra con este enlace y tu código ya estará completado: {inviteUrl}` (codificado con `rawurlencode()` en PHP).

---

### 5. ENVÍO OPCIONAL DE INVITACIÓN POR E-MAIL (FORMULARIO DE CREACIÓN)

Siguiendo estrictamente la definición funcional y de privacidad:

#### 5.1. Formulario «Generar nuevo código» en `views/invitations/index.php`
- Añadir dentro del formulario `POST /invitations/create` (y **solo** ahí, sin añadir formularios extra por fila en el listado) un campo opcional:
  - `<label for="recipient_email">Enviar por correo electrónico (opcional)</label>`
  - `<input id="recipient_email" name="recipient_email" type="email" maxlength="190" autocomplete="off" placeholder="amigo@ejemplo.com" value="<?= $e($old['recipient_email'] ?? '') ?>">`
  - `<small>Si introduces un correo, le enviaremos automáticamente la invitación con enlace directo y código. Por privacidad, no guardamos esta dirección.</small>`
- Añadir `data-prevent-double-submit` al `<form method="post" action="/invitations/create">` y `data-submitting-label="Generando..."` al botón submit (reutilizando la protección ya existente en `smw-base.js` para evitar dobles envíos durante la latencia SMTP).
- Si `!$mailConfigured` (`!$mailer->isReady()`), mostrar un aviso discreto bajo el campo informando de que el envío SMTP no está activo actualmente y que puede dejarse vacío para compartir por enlace, WhatsApp o QR.

#### 5.2. Validación, Rate Limiting y orden transaccional en `InvitationController::create()`
Cuando el campo `recipient_email` venga relleno (`trim(...) !== ''`), ejecutar **antes** de crear la invitación en BD para no malgastar cupos de invitación ante errores del usuario:
1. **Validación estricta del correo:**
   - Rechazar cualquier carácter de control (`\r`, `\n`, `\0`) para prevenir inyección de cabeceras SMTP.
   - Longitud máxima 190 caracteres y validación con `filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)`.
   - Si no es válido → responder `422` mostrando error claro y preservando `max_uses`, `ttl_days` y `recipient_email` en el formulario, **sin crear** la invitación.
2. **Verificación de servicio SMTP:**
   - Si `!$mailer->isReady()` → responder `422` indicando que el correo no está configurado en el servidor y que deje el campo vacío si desea generar el código y compartirlo por enlace o QR, **sin crear** la invitación.
3. **Rate limiting dedicado para envío de correos de invitación:**
   - Añadir en `html/smw_core/config/config.example.php` (y usar valores por defecto seguros en código por si `config.local.php` no los tiene todavía):
     - `'invitation_preview' => ['max_hits' => 30, 'window_seconds' => 600, 'block_seconds' => 600]`
     - `'invitation_email_cooldown' => ['max_hits' => 1, 'window_seconds' => 30, 'block_seconds' => 30]`
     - `'invitation_email_send' => ['max_hits' => 5, 'window_seconds' => 3600, 'block_seconds' => 1800]`
   - Comprobar primero `invitation_email_cooldown` y `invitation_email_send` con clave `'user:' . $userId` (además del `invitation_create` existente). Si se supera alguno → responder `429` con el tiempo de espera (`retry_after`) **sin crear** la invitación.
4. **Creación de la invitación y envío SMTP:**
   - Crear la invitación con `InvitationService::createInvitation(...)`.
   - Llamar a `Mailer::sendInvitationEmail(...)` con `$recipientEmail`, `$user['nickname']`, `$codeDisplay`, `$inviteUrl`, `$expiresAtUtc` y `$maxUses`.
   - **Si el correo se envía correctamente:**
     - Auditar vía `AuditLogger::log($userId, 'invitation_email_sent', 'invitation', (string) $invId, ['channel' => 'email'], $ip)`.
     - Guardar flash PRG con mensaje de éxito (*«Código de invitación generado y enviado por correo electrónico correctamente.»*), `createdCode` y `createdInviteUrl` (**sin** guardar el e-mail del destinatario en el flash ni en sesión).
   - **Si el envío SMTP falla tras crear la invitación (degradación segura):**
     - Auditar vía `AuditLogger::log($userId, 'invitation_email_failed', 'invitation', (string) $invId, ['channel' => 'email'], $ip)`.
     - **Conservar** la invitación creada y redirigir con `createdCode`, `createdInviteUrl` y un aviso claro (`warningMessage`): *«Código generado correctamente, pero no se ha podido enviar el correo electrónico en este momento. Puedes compartir el enlace o el QR directamente desde aquí.»*

#### 5.3. Plantilla HTML en `Mailer::sendInvitationEmail()`
Añadir en `html/smw_core/app/Services/Mailer.php`:
- `sendInvitationEmail(string $toEmail, string $inviterNickname, string $codeDisplay, string $inviteUrl, ?string $expiresAtUtc, int $maxUses): bool`
- Diseño coherente con `sendVerificationEmail()` y `sendPasswordResetEmail()` (fondo `#121629`, tarjeta `#1d2442`, borde `#f7c948`, botón CTA `#38bdf8`):
  - **Asunto:** `{appName} — ¡{inviterNickname} te ha invitado a jugar!` (limpiando saltos de línea `\r`/`\n` del nickname).
  - **Contenido:**
    - Saludo amigable indicando qué jugador (`$inviterNickname`) envía la invitación.
    - Botón principal **«Aceptar invitación y crear mi personaje»** apuntando a `$inviteUrl` (`/invite/SMW-XXXX-XXXX`).
    - Caja visual destacada con el código `SMW-XXXX-XXXX` por si prefiere introducirlo manualmente en `super-marta-world.com/register`.
    - Información de caducidad formateada en la zona horaria configurada (`Europe/Madrid`, ej. `dd/mm/yyyy HH:mm`) o *«Sin caducidad»*.
    - Enlace completo en texto plano como respaldo.
    - Nota de privacidad al pie: si no esperaba este mensaje puede ignorarlo, y **Super Marta World no almacena su dirección de correo** salvo que decida registrarse.
- **Regla estricta de cero PII en logs:** verificar que `Mailer` no registre nunca `$toEmail` en `storage/logs/*.log` ni en `audit_logs`.

---

### 6. ARQUITECTURA DE ARCHIVOS ESPERADA

Organiza los cambios siguiendo exactamente las convenciones y arquitectura del proyecto:

- **Servicios y correo:**
  - `html/smw_core/app/Services/InvitationService.php`: inyectar `Mailer` (o exponer helpers limpios), añadir `buildInviteUrl()`, `previewForRegistration()`, enriquecer `createInvitation()` (`invitation_id`, `expires_at`, `invite_url`) y `listByCreator()` (`invite_url`).
  - `html/smw_core/app/Services/Mailer.php`: añadir `sendInvitationEmail()`.
- **Controladores y rutas:**
  - `html/smw_core/app/Controllers/InvitationController.php`: inyectar `Mailer` y `AuditLogger` (o delegar el envío en `InvitationService`), validar/limitar `recipient_email` en `create()`, manejar `warningMessage` y `createdInviteUrl` en flash PRG, pasar `mailConfigured`, `old` y `$extraScripts` a `invitations/index`.
  - `html/smw_core/app/Controllers/AuthController.php`: inyectar `InvitationService`, añadir `showRegisterFromInvite(Request $request, array $params)`, unificar previsualización de invitación entre `/invite/{code}` y `/register?invite=...`, pasar `$invitePreview`, `$ogMeta` y cabeceras `X-Robots-Tag` / `Cache-Control` / `Referrer-Policy`.
  - `html/index.php`: actualizar inyecciones de `AuthController` / `InvitationController` (o `InvitationService`) y registrar `GET /invite/{code}`.
- **Vistas y layout:**
  - `html/smw_core/views/layouts/main.php`: soporte opcional seguro de `$ogMeta` en `<head>` y `$extraScripts` antes de `</body>`.
  - `html/smw_core/views/invitations/index.php`: campo opcional `recipient_email`, `data-prevent-double-submit`, banner de alerta de aviso (`warningMessage`), bloque de compartición rápida tras creación, botones de compartir / WhatsApp / QR / copiar enlace en cada invitación activa y modal `<dialog id="smw-qr-modal">`.
  - `html/smw_core/views/auth/register.php`: tarjeta de bienvenida de invitación válida (`¡[Nickname] te ha invitado!`) o aviso claro si caducó/agotó/revocó/no es válida.
- **Frontend estático (CSP estricta, sin CDNs):**
  - `html/assets/js/smw-qr.js` (nuevo): codificador ISO/IEC 18004 puro en JS Vanilla con corrección de errores nivel `H`.
  - `html/assets/js/smw-invitations.js` (nuevo): renderizado de la tarjeta QR bonita en `<canvas>` con `super-marta-world.com` y `merengue-cap`, descarga PNG, Web Share API (enlace e imagen PNG), WhatsApp y manejo del modal QR.
  - `html/assets/css/smw-phase2.css`: estilos responsive móvil-primero para la barra de compartición, botón WhatsApp, modal QR, tarjeta de invitación en `/register` y mensajes de aviso.
  - `html/sw.js`: añadir `/assets/js/smw-qr.js` y `/assets/js/smw-invitations.js` a `PRECACHE_URLS` e incrementar `CACHE_NAME` (de `smw-static-v2` a `smw-static-v3`), manteniendo `/invite/*` fuera de caché HTML.
- **Configuración y documentación:**
  - `html/smw_core/config/config.example.php`: añadir `rate_limits.invitation_preview`, `rate_limits.invitation_email_cooldown` y `rate_limits.invitation_email_send`.
  - `html/smw_core/docs/INVITATIONS.md`, `html/smw_core/docs/SECURITY.md`, `html/smw_core/README.md` y `html/smw_core/CHANGELOG.md`: documentar enlace corto `/invite/{code}`, compartición móvil/WhatsApp, tarjeta QR local sin terceros y envío por e-mail sin retención de PII.

---

### 7. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y reporta explícitamente:

1. **Sintaxis PHP (`php -l`)** sin errores ni advertencias en todos los archivos PHP creados o modificados.
2. **Enlace corto `/invite/{code}` y `/register?invite=...`:**
   - Acceder como visitante anónimo a `/invite/SMW-XXXX-XXXX` con un código activo pre-rellena el campo `invitation_code`, muestra el aviso *«¡[Nickname] te ha invitado!»* y permite completar el registro normalmente.
   - Probar códigos en minúsculas (`smw-xxxx-xxxx`), caducados, agotados, revocados e inexistentes: muestran aviso claro sin filtrar datos privados y permiten editar el campo manualmente.
   - Acceder autenticado a `/invite/SMW-XXXX-XXXX` redirige limpiamente a `/worlds/tenerife`.
   - Comprobar en respuesta HTTP las cabeceras `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store...`, `Referrer-Policy: no-referrer` y las etiquetas `<meta property="og:...">` en el `<head>`.
3. **Validez real y escaneabilidad del QR (`smw-qr.js` + `smw-invitations.js`):**
   - Verificar que el QR codifica exactamente la URL `https://www.super-marta-world.com/invite/SMW-XXXX-XXXX` con nivel de corrección `H` (30%), quiet zone >= 4 módulos y emblema central <= 20% del área.
   - Validar el PNG generado/descargado con un lector QR real (o decodificador estándar) confirmando que decodifica exactamente la URL de invitación sin errores y que la tarjeta muestra claramente **`super-marta-world.com`**, el código y la estética de Super Marta World.
4. **Compartición móvil y WhatsApp:**
   - En móvil (o emulación con `navigator.share`): el botón **Compartir** abre la hoja nativa sin duplicar la URL y, si `navigator.canShare({ files })` está disponible, **Compartir imagen QR** adjunta el archivo PNG.
   - En escritorio o navegadores sin Web Share API: el botón **WhatsApp** (`https://wa.me/?text=...`), **Copiar enlace**, **Copiar código** y **Descargar QR (PNG)** funcionan perfectamente sin errores de consola.
   - Las invitaciones `exhausted`, `expired` y `revoked` no muestran botones de compartir ni QR.
5. **Envío por e-mail y cero retención de PII:**
   - Crear una invitación sin e-mail funciona igual que antes (100% no regresión).
   - Enviar un e-mail inválido o con SMTP desactivado o superando `invitation_email_send` / `invitation_email_cooldown` devuelve error claro (`422` / `429`) **sin crear** una invitación en BD.
   - Si SMTP falla tras crear la invitación, la invitación se conserva, aparece en pantalla con su enlace/QR y se muestra aviso claro.
   - Inspeccionar BD (`invitations`, `audit_logs`) y `storage/logs/`: confirmar que la dirección de e-mail destinataria **no aparece en ningún registro ni fichero de log**.
6. **Seguridad, CSP y PWA:**
   - Cero `<script>` inline, cero `onclick`/`onsubmit`, cero peticiones a dominios externos (100% compatible con `script-src 'self'` y `img-src 'self' data:`).
   - `sw.js` actualizado a nueva versión de caché con los dos nuevos archivos JS precacheados y sin cachear nunca HTML de `/invite/*` ni `/invitations`.
