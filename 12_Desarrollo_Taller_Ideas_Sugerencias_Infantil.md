# SUPER MARTA WORLD — PROMPT DE DESARROLLO · «TALLER DE IDEAS» (BUZÓN VISUAL Y GUIADO DE SUGERENCIAS INFANTIL)

## Asistente visual paso a paso pensado para niños (`/ideas`) que ayuda a describir mejoras, ideas nuevas o fallos con tarjetas ilustradas, pistas contextuales y preguntas guiadas adaptativas, más bandeja de gestión y respuesta unidireccional en `/merengue/suggestions`

---

### 1. ROL Y CONTEXTO

Actúa como **analista funcional, diseñador UX especializado en productos digitales infantiles (6–12 años), arquitecto de software full-stack senior en PHP 8.4/8.5 + MySQL 8 + JavaScript Vanilla y especialista en seguridad web y privacidad de menores**.

En **Super Marta World**, los jugadores son principalmente niños y familias que exploran mundos y minijuegos (como Tenerife y el Hotel Hard Rock con Ping-Pong y Snorkel). Actualmente no existe un canal integrado para que los jugadores puedan proponer ideas de mejora o avisar si algo les cuesta o no funciona.

Un formulario clásico de «Asunto + Cuadro de texto» no funciona bien con niños: intimida, les cuesta explicar *dónde* ocurrió algo o *qué* desean, y genera mensajes demasiado vagos para el administrador.

Vamos a implementar el **«Taller de Ideas» (`/ideas`)**, una experiencia **muy visual, lúdica, accesible y guiada paso a paso** que:

1. **Acompaña al niño paso a paso** con la mascota/guía de **Super Marta World** (`merengue-cap.svg`) y una barra de progreso visual tipo mapa de aventura (5 pasos cortos de 1 toque).
2. **Adapta las preguntas y ayudas dinámicamente:** según el tipo de sugerencia y el lugar del juego elegidos, muestra etiquetas tocables («pistas rápidas»), preguntas cortas con ejemplos claros y botones de inicio de frase para ayudarle a expresar su necesidad sin quedarse en blanco.
3. **Muestra una «Tarjeta de Idea» antes de enviar** para que el niño vea cómo ha quedado construida su sugerencia y celebre el envío.
4. **Ofrece seguimiento transparente sin abrir un chat:** en «Mis ideas enviadas» el niño ve solo sus propias ideas con estados comprensibles (*Recibida*, *Leída*, *¡En marcha!*, *¡Hecha realidad!*) y puede recibir un mensaje breve de agradecimiento/respuesta desde `/merengue` vía `/notifications`, **siempre unidireccional** (sin hilos de chat).
5. **Integra una bandeja completa en `/merengue/suggestions`** con KPIs, filtros, contexto técnico seguro (móvil/tablet/escritorio, modo PWA, ruta de origen), cambio de estado, notas internas privadas y plantillas de respuesta rápida en 1 clic.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (§16 Panel `/merengue`, §19 Privacidad y seguridad, §29 Propósito humano y bienestar emocional).
- `html/index.php` (instanciación de servicios/controladores y registro de rutas).
- `html/smw_core/config/config.example.php` (`rate_limits`, `security.csp`, `app.timezone`).
- `html/smw_core/database/migrations/` (en especial `002_phase2_users_social.sql`, `004_phase3_worlds_missions_games.sql`, `007_admin_panel_and_user_analytics.sql`, `008_replace_age_with_birth_date.sql` y la última migración disponible para confirmar el número correlativo siguiente y los tipos de PK/FK de `users`, `admins`, `worlds`, `missions` y `notifications`).
- `html/smw_core/app/Services/WorldService.php`, `NotificationService.php`, `AuditLogger.php`, `RateLimiter.php`, `AdminAuthService.php` y `AdminUserManagementService.php`.
- `html/smw_core/app/Security/Csrf.php` y `SessionManager.php`.
- `html/smw_core/views/layouts/main.php`, `html/smw_core/views/components/header.php` y `html/smw_core/views/layouts/admin.php`.
- `html/assets/css/smw-base.css`, `html/assets/css/smw-phase2.css`, `html/assets/css/smw-admin.css`.
- `html/assets/js/smw-base.js` y `html/assets/js/smw-admin.js`.
- `html/sw.js` (precacheo y exclusiones PWA).

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Node.js, sin librerías externas ni CDNs.
- **CSP estricta (`script-src 'self'`, `img-src 'self' data:`):**
  - Prohibido añadir `<script>` inline o atributos `onclick="..."`, `onchange="..."`, `onsubmit="..."`.
  - Toda la interactividad del asistente debe vivir en `html/assets/js/smw-suggestions.js` (y la vista de administración en `html/assets/js/smw-admin.js`), cargados con `defer` y enlazados mediante atributos `data-*`.
- **Privacidad de menores y entorno sin chat abierto (RGPD):**
  - **Cero muro público:** ningún jugador puede ver las ideas de otros jugadores; `/ideas` solo muestra las sugerencias del usuario autenticado.
  - **Cero chat bidireccional:** el administrador puede actualizar el estado y dejar una respuesta breve opcional, pero el niño no puede responder dentro de un hilo conversacional.
  - **Cero subida de archivos o fotos:** prohibido `<input type="file">`. El apoyo visual expresivo se resuelve exclusivamente mediante tarjetas ilustradas, iconos, pistas rápidas y preguntas guiadas.
  - **Aviso amigable anti-PII visible en el paso de escritura:** recordar con tono cercano que no escriba su nombre real, teléfono, correo, dirección ni colegio.
  - **Cero PII en logs:** no volcar el texto libre ni datos personales en `storage/logs/*.log` ni en `audit_logs.metadata_json` (solo IDs, categoría, lugar y estado).
- **Cabeceras HTTP y PWA:**
  - `/ideas` y todas las rutas `/merengue/suggestions*` deben devolver `Cache-Control: no-store, no-cache, must-revalidate, private` y `X-Robots-Tag: noindex, nofollow`.
  - Mantener `/ideas` y `/merengue/*` excluidos de la caché HTML en `html/sw.js`, añadiendo únicamente los nuevos activos estáticos (`smw-suggestions.css`, `smw-suggestions.js`) al precache e incrementando `CACHE_NAME`.
- **Compatibilidad del layout:**
  - Si `html/smw_core/views/layouts/main.php` todavía no admite `$extraStyles` y `$extraScripts` opcionales, añadir ese soporte de forma segura y escapada para cargar `smw-suggestions.css` y `smw-suggestions.js` solo en `/ideas`.

---

### 3. EXPERIENCIA DE USUARIO INFANTIL: «TALLER DE IDEAS» (`/ideas`)

#### 3.1. Accesos y estética
- **Acceso desde la app:**
  - Añadir enlace `💡 Ideas` en `html/smw_core/views/components/header.php` (en el menú desplegable de perfil para mantener limpia la barra superior en móvil, o como acceso destacado) y un enlace amigable en el pie de página (`smw-footer`) cuando el jugador esté autenticado: *«💡 ¿Tienes una idea para mejorar el juego?»* que pase `?from={ruta_actual_permitida}` para preseleccionar automáticamente el lugar en el Paso 2.
- **Identidad visual y usabilidad infantil:**
  - Coherente con la estética 16-bit/aventura de **Super Marta World** (colores vivos y cálidos, alto contraste WCAG AA, botones táctiles grandes `>= 48px × 48px`, bordes redondeados generosos, tipografía muy legible sin bloques densos de texto).
  - **Guía acompañante (bocadillo de Merengue):** en la parte superior del asistente, la gorra de Merengue (`merengue-cap.svg`) muestra un mensaje corto de 1–2 frases que cambia en cada paso para animar y orientar al niño (ej.: *«¡Hola, [Nickname]! Cuéntame tu idea paso a paso, ¡es súper fácil!»*).
  - **Indicador de progreso visual (5 paradas):** `1. Tipo → 2. Lugar → 3. Emoción → 4. Tu idea → 5. ¡Enviar!`, permitiendo pulsar en pasos ya completados para corregir sin perder lo escrito.
  - **Mejora progresiva:** usar controles HTML semánticos reales (`<input type="radio">`, `<input type="checkbox">`, `<textarea>`, `<form method="post" action="/ideas">`) estilizados como tarjetas táctiles para que sea 100% accesible por teclado/lector de pantalla y funcional incluso con degradación controlada.

#### 3.2. Flujo guiado en 5 pasos (ayudando al niño a describir su necesidad)

##### Paso 1 — ¿Qué quieres contarnos hoy? (`category`, obligatorio)
Tarjetas grandes con icono llamativo, título corto y micro-subtítulo:
1. ✨ **Una idea nueva** (`new_idea`) — *«Un juego, un mundo, un avatar o algo divertido»*
2. 🛠️ **Algo no funciona** (`bug`) — *«Un fallo, algo atascado o que se ve raro»*
3. 🎨 **Mejorar algo que existe** (`improvement`) — *«Hacerlo más divertido, bonito o fácil»*
4. ❓ **Algo me lió o costó** (`confusion`) — *«No supe dónde pulsar o qué había que hacer»*
5. ❤️ **¡Algo me encantó!** (`praise`) — *«Dinos qué te gusta más para hacer más cosas así»*

*(Al tocar una tarjeta en móvil/escritorio, se marca con efecto visual alegre y habilita/destaca el botón «Siguiente ➜»).*

##### Paso 2 — ¿En qué lugar de Super Marta World? (`area_code`, obligatorio)
Tarjetas visuales dinámicas construidas a partir de los mundos/misiones activos en BD (`WorldService`) más las secciones fijas de la plataforma:
- 🗺️ **Mapa de Tenerife** (`world_tenerife`)
- 🏨 **Hotel Hard Rock** (`mission_hard_rock`) — *si el niño elige esta tarjeta, desplegar suavemente sub-chips opcionales de sus fases/minijuegos: `🏓 Ping-Pong`, `🤿 Snorkel`, `🗺️ Plano del hotel`, `🏨 Todo el hotel`* (`sub_area_code`)
- 👤 **Mi perfil y avatares** (`profile_avatars`)
- 🤝 **Amigos e invitaciones** (`friends_invitations`)
- 🔔 **Avisos y menú / App móvil** (`navigation_pwa`)
- 🌍 **¡Un mundo o juego nuevo!** (`new_world_or_game`)
- ⭐ **En general / Toda la web** (`general`)

*(Si el jugador llega con `?from=/worlds/tenerife/missions/hard-rock-adeje`, preseleccionar automáticamente el lugar correspondiente y avisarle: «Veo que vienes del Hotel Hard Rock, ¿tu idea es sobre ese lugar?»).*

##### Paso 3 — ¿Cómo de importante es o cómo te sentiste? (`feeling_code`, obligatorio)
Las tarjetas de este paso **se adaptan automáticamente** a la categoría elegida en el Paso 1:
- **Si eligió `bug` o `confusion`:**
  - 🛑 **No pude seguir jugando** (`blocker`) — *«Me bloqueó del todo»*
  - 😕 **Me molestó un poco** (`annoying`) — *«Pude seguir, pero costó»*
  - 🤔 **Solo era un detallito** (`minor`) — *«Algo pequeño que noté»*
- **Si eligió `new_idea`, `improvement` o `praise`:**
  - 🤩 **¡Sería súper épico!** (`super_excited`) — *«¡Me haría muchísima ilusión!»*
  - 😊 **Estaría muy guay** (`nice_to_have`) — *«Me gustaría verlo algún día»*
  - 💡 **Es un pequeño retoque** (`small_tweak`) — *«Una mejora rápida»*

##### Paso 4 — ¡Cuéntanos tu idea sin quedarte en blanco! (Constructor asistido)
Esta es la pieza clave para guiar al niño. Combina **dos ayudas visuales progresivas**:

1. **Etiquetas rápidas tocables («Elige hasta 3 pistas» — `quick_tags`, opcional pero muy visual):**
   Chips grandes que cambian según la categoría del Paso 1:
   - `new_idea`: `Más niveles`, `Nuevo minijuego`, `Nuevos avatares`, `Más premios y sellos`, `Nuevo mundo`, `Sonidos o música`, `Jugar con amigos`.
   - `bug`: `No carga`, `Un botón no funciona`, `Se quedó congelado`, `No sumó mis puntos`, `Se ve cortado en pantalla`, `Se mueve raro`.
   - `improvement`: `Muy difícil`, `Muy fácil`, `Más instrucciones`, `Más colores y dibujos`, `Más rápido`, `Mejor en móvil/tablet`.
   - `confusion`: `No sabía dónde pulsar`, `No entendí las reglas`, `Hay mucho texto`, `No encontraba mi misión`.
   - `praise`: `Los dibujos`, `El minijuego`, `Los premios`, `El mapa`, `Los avatares`.

2. **Preguntas cortas guiadas con botones «Empieza mi frase» (`prompt_primary` obligatorio, `prompt_secondary` opcional):**
   En lugar de un cuadro genérico, las etiquetas, placeholders y botones de inicio de frase se adaptan a la categoría:
   - Para `bug`:
     - Pregunta 1: **«¿Qué estabas haciendo?»** (máx. 300 chars; starter chips: *«Estaba jugando a...»*, *«Pulsé el botón de...»*, *«Al entrar en...»*).
     - Pregunta 2 (opcional): **«¿Qué pasó que no debería pasar?»** (máx. 300 chars; starter chips: *«Se quedó parado y...»*, *«No me dejó...»*, *«Desapareció...»*).
   - Para `new_idea`:
     - Pregunta 1: **«¿Cómo imaginas tu idea?»** (máx. 300 chars; starter chips: *«Me gustaría que hubiera...»*, *«Imaginad un juego donde...»*, *«Estaría genial poder...»*).
     - Pregunta 2 (opcional): **«¿Qué es lo más divertido de esta idea?»** (máx. 300 chars).
   - Para `improvement`:
     - Pregunta 1: **«¿Qué cambiarías para que sea mejor?»** (máx. 300 chars; starter chips: *«Cambiaría...»*, *«Haría más fácil...»*, *«Añadiría...»*).
     - Pregunta 2 (opcional): **«¿Cómo te gustaría que quedase?»** (máx. 300 chars).
   - Para `confusion`:
     - Pregunta 1: **«¿Qué parte te costó entender?»** (máx. 300 chars; starter chips: *«No sabía cómo...»*, *«Me lié cuando...»*).
     - Pregunta 2 (opcional): **«¿Qué pista te habría ayudado?»** (máx. 300 chars).
   - Para `praise`:
     - Pregunta 1: **«¿Qué es lo que más te gustó?»** (máx. 300 chars; starter chips: *«Me encantó cuando...»*, *«Lo mejor fue...»*).
     - Pregunta 2 (opcional): **«¿De qué te gustaría ver más?»** (máx. 300 chars).
   - *(Al pulsar un starter chip, se inserta suavemente al inicio del campo si está vacío o al final con espacio, y coloca el foco para seguir escribiendo).*
   - **Validación amigable para niños pequeños:** si el niño ha marcado al menos 1 pista rápida (`quick_tags`), exigir un mínimo muy suave en `prompt_primary` (p. ej., **5 caracteres**); si no marcó ninguna pista, exigir al menos **10 caracteres**, mostrando un aviso cariñoso (*«Cuéntanos un poquito más para que podamos entender bien tu idea»*).
   - **Recordatorio de privacidad visible:** píldora suave con escudo 🛡️: *«¡Recuerda! No escribas tu nombre real, teléfono, colegio ni dirección.»*

##### Paso 5 — «¡Mira tu Tarjeta de Idea!» (Resumen visual y envío)
- Muestra una **tarjeta postal de aventura** con el resumen completo antes de enviar:
  - Icono y nombre de la categoría + lugar (+ sublugar si aplica) + emoción/importancia.
  - Pistas rápidas seleccionadas en forma de insignias.
  - Sus respuestas formateadas con claridad.
- Botones claros: `← Cambiar algo` y `🚀 ¡Enviar mi idea!`.
- Protección anti-doble envío (`data-prevent-double-submit`) + patrón PRG.
- **Celebración tras enviar:** banner de éxito festivo con animación CSS suave (respetando `@media (prefers-reduced-motion: reduce)`) agradeciendo al jugador por su `nickname` y confirmando que ya está en «Mis ideas enviadas».

#### 3.3. Sección «📬 Mis ideas enviadas» (en `/ideas`)
- Debajo del asistente (o mediante pestañas limpias «Crear nueva idea» / «Mis ideas enviadas (N)»), listar las sugerencias propias del jugador ordenadas por fecha descendente (máx. 30 más recientes).
- Cada tarjeta muestra:
  - Fecha legible (`Europe/Madrid`), categoría, lugar, pistas y resumen.
  - **Insignia de estado infantil:**
    - `new` → 📮 **Recibida** (*«Llegó al buzón del creador»*)
    - `reviewing` → 👀 **Leída** (*«El creador la está leyendo»*)
    - `planned` → 🛠️ **¡En marcha!** (*«¡Nos gusta! Vamos a prepararla»*)
    - `done` → 🎉 **¡Hecha realidad!** (*«¡Ya está en Super Marta World!»*)
    - `archived` → 💛 **Guardada** (*«¡Gracias! La guardamos en el cofre de ideas»*)
  - Si existe `admin_public_reply` no vacío: bloque destacado con la gorra de Merengue y el mensaje del creador (sin botón de responder).

---

### 4. MODELO DE DATOS Y MIGRACIÓN SQL

Comprueba el último número correlativo existente en `html/smw_core/database/migrations/` y crea la siguiente migración idempotente (p. ej., `009_user_suggestions.sql`, o el siguiente número libre si ya existiera una `009`), usando InnoDB y `utf8mb4_unicode_ci`:

```sql
CREATE TABLE IF NOT EXISTS user_suggestions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    category ENUM('new_idea', 'bug', 'improvement', 'confusion', 'praise') NOT NULL,
    area_code VARCHAR(64) NOT NULL,
    sub_area_code VARCHAR(64) NULL DEFAULT NULL,
    feeling_code VARCHAR(32) NOT NULL,
    quick_tags_json JSON NULL,
    prompt_primary TEXT NOT NULL,
    prompt_secondary TEXT NULL,
    context_json JSON NULL,
    status ENUM('new', 'reviewing', 'planned', 'done', 'archived') NOT NULL DEFAULT 'new',
    admin_public_reply VARCHAR(280) NULL DEFAULT NULL,
    admin_internal_note VARCHAR(500) NULL DEFAULT NULL,
    reviewed_by_admin_id BIGINT UNSIGNED NULL DEFAULT NULL,
    reviewed_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_suggestions_status_created (status, created_at),
    KEY idx_suggestions_user_created (user_id, created_at),
    KEY idx_suggestions_category_area (category, area_code),
    KEY idx_suggestions_feeling (feeling_code),
    CONSTRAINT fk_suggestions_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_suggestions_admin
        FOREIGN KEY (reviewed_by_admin_id) REFERENCES admins (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Notas sobre el modelo:**
- Verifica antes de ejecutar que el tipo de `users.id` y `admins.id` en las migraciones existentes coincide exactamente (`BIGINT UNSIGNED`).
- `ON DELETE CASCADE` sobre `user_id` garantiza compatibilidad automática con la eliminación irreversible de cuentas en `/merengue` (`AdminUserManagementService`).
- `context_json` guarda únicamente metadatos técnicos no personales: `device_class` (`mobile` | `tablet` | `desktop`), `display_mode` (`standalone` | `browser`), `source_path` (ruta interna validada por lista blanca, máx. 120 chars). **Nunca** guardar IP, User-Agent completo ni email.

---

### 5. SEGURIDAD, VALIDACIÓN, RATE LIMITING Y NOTIFICACIONES

1. **Autenticación y CSRF:**
   - `/ideas` (`GET`) y `/ideas` (`POST`) exigen jugador autenticado y activo (`AuthService::currentUser()`). Si no está autenticado, redirigir a `/login`.
   - Todas las mutaciones (`POST /ideas` y `POST /merengue/suggestions/{id}/update`) validan CSRF (`Csrf::validate()`) y aplican patrón PRG.
2. **Validación estricta en servidor (`SuggestionService`):**
   - Validar `category`, `area_code`, `sub_area_code`, `feeling_code` y cada elemento de `quick_tags` contra catálogos cerrados (listas blancas).
   - Recortar y limpiar caracteres de control en `prompt_primary` y `prompt_secondary`; almacenar texto plano y escapar siempre con `$e(...)` en vistas (jamás interpretar HTML).
3. **Rate limiting (`html/smw_core/config/config.example.php` + defaults seguros en código):**
   - `'suggestion_cooldown' => ['max_hits' => 1, 'window_seconds' => 60, 'block_seconds' => 60]` (clave `'user:' . $userId`).
   - `'suggestion_create' => ['max_hits' => 5, 'window_seconds' => 3600, 'block_seconds' => 1800]` (clave `'user:' . $userId`).
   - `'admin_suggestion_update' => ['max_hits' => 60, 'window_seconds' => 600, 'block_seconds' => 300]` (clave `'admin:' . $adminId`).
4. **Notificaciones al jugador (`NotificationService`):**
   - Añadir soporte en `NotificationService::formatMessage()` para el nuevo tipo `'suggestion_status_updated'`, generando mensajes alegres y seguros según el nuevo estado (`reviewing`, `planned`, `done`, `archived`) e indicando si el creador dejó una nota (enlazar en `/notifications` hacia `/ideas#my-ideas` si procede).
   - El payload de notificación solo contiene `suggestion_id`, `status`, `category` y `has_reply` (sin datos sensibles).
5. **Auditoría (`AuditLogger`):**
   - Al crear sugerencia: `AuditLogger::log($userId, 'suggestion_created', 'suggestion', (string) $id, ['category' => ..., 'area_code' => ..., 'feeling_code' => ...], $ip)`.
   - Al gestionar en `/merengue`: `AuditLogger::logAdmin($adminId, 'admin_suggestion_updated', 'suggestion', (string) $id, ['previous_status' => ..., 'new_status' => ..., 'notified_user' => ..., 'has_public_reply' => ...], $ip)`.

---

### 6. BANDEJA DE GESTIÓN EN EL PANEL `/merengue`

1. **Navegación en `html/smw_core/views/layouts/admin.php`:**
   - Añadir enlace **`Buzón de ideas`** (`/merengue/suggestions`, `$activeNav === 'suggestions'`) junto a *Usuarios y analítica*, mostrando un badge numérico discreto cuando existan sugerencias en estado `new`.
2. **Listado maestro (`GET /merengue/suggestions`):**
   - **KPIs superiores:** Total de ideas, Sin leer (`new`), Fallos urgentes (`bug` + `blocker`), En marcha (`planned`), Hechas realidad (`done`).
   - **Filtros GET combinables:** Estado (`all`, `new`, `reviewing`, `planned`, `done`, `archived`), Categoría, Lugar, Impacto/Emoción y búsqueda por `nickname` / `player_id` / texto de la sugerencia.
   - **Tabla/tarjetas responsive:** ID, fecha (`Europe/Madrid`), jugador (con enlace a `/merengue/users/{user_id}`), categoría, lugar, emoción/prioridad, extracto breve, estado con badge de color y botón `Abrir`.
3. **Ficha de detalle y gestión (`GET /merengue/suggestions/{id}` y `POST /merengue/suggestions/{id}/update`):**
   - Muestra la ficha completa estructurada:
     - Datos del jugador (`nickname`, `player_id`, enlace directo a `/merengue/users/{user_id}` sin exponer el email en esta vista).
     - Categoría, lugar (+ sublugar), emoción/impacto y pistas rápidas seleccionadas.
     - Pregunta 1 y Pregunta 2 con sus encabezados originales para lectura inmediata.
     - Píldoras de contexto técnico (`móvil/tablet/escritorio`, `PWA/navegador`, ruta de origen).
   - **Formulario de gestión (`POST` + CSRF + PRG + `admin_flash`):**
     - Selector de estado (`new`, `reviewing`, `planned`, `done`, `archived`).
     - Campo **«Respuesta amigable para el jugador (opcional, máx. 280 chars)»** con **4 botones de plantilla en 1 clic** (vía `data-reply-template` en `smw-admin.js`):
       - *«¡Muchas gracias por tu idea! La hemos leído y la tendremos muy en cuenta para mejorar Super Marta World.»*
       - *«¡Gracias por avisarnos! Ya estamos revisando este fallo para dejarlo solucionado.»*
       - *«¡Nos encanta tu idea! La hemos apuntado para prepararla pronto.»*
       - *«¡Buenas noticias! Tu idea ya está lista en Super Marta World. ¡Entra a probarla!»*
     - Checkbox: **«Avisar al jugador en sus notificaciones»** (marcado por defecto cuando cambia a `planned`/`done` o se añade respuesta).
     - Campo **«Nota interna privada (solo visible en /merengue)»** (máx. 500 chars).
     - Botón `Guardar cambios`.
4. **Enlace contextual en ficha de usuario (`/merengue/users/{id}`):**
   - Mostrar un pequeño indicador con el número de ideas enviadas por ese jugador y enlace filtrado a `/merengue/suggestions?q={player_id}`.

---

### 7. ARQUITECTURA DE ARCHIVOS ESPERADA

- **Migración SQL:**
  - `html/smw_core/database/migrations/009_user_suggestions.sql` (nuevo, ajustando el número correlativo si existiera una migración previa `009`).
- **Servicios:**
  - `html/smw_core/app/Services/SuggestionService.php` (nuevo): catálogos cerrados de categorías/lugares/emociones/pistas/preguntas/estados, validación estricta, creación, listado del jugador, KPIs y gestión administrativa, emisión opcional de notificación y auditoría.
  - `html/smw_core/app/Services/NotificationService.php`: añadir formato de mensaje para `'suggestion_status_updated'`.
- **Controladores y rutas:**
  - `html/smw_core/app/Controllers/SuggestionController.php` (nuevo): `index()` (`GET /ideas`) y `create()` (`POST /ideas`).
  - `html/smw_core/app/Controllers/AdminSuggestionsController.php` (nuevo): `index()` (`GET /merengue/suggestions`), `show()` (`GET /merengue/suggestions/{id}`) y `update()` (`POST /merengue/suggestions/{id}/update`).
  - `html/index.php`: instanciar `SuggestionService`, `SuggestionController` y `AdminSuggestionsController`, y registrar rutas `GET/POST /ideas` y `GET /merengue/suggestions`, `GET /merengue/suggestions/{id}`, `POST /merengue/suggestions/{id}/update`.
- **Vistas y layouts:**
  - `html/smw_core/views/layouts/main.php`: soporte seguro opcional para `$extraStyles` y `$extraScripts`, más enlace discreto en footer para usuarios logueados.
  - `html/smw_core/views/components/header.php`: añadir enlace `💡 Ideas` en el menú de jugador autenticado.
  - `html/smw_core/views/suggestions/index.php` (nuevo): asistente visual de 5 pasos + tarjeta resumen + listado «Mis ideas enviadas».
  - `html/smw_core/views/layouts/admin.php`: pestaña `Buzón de ideas` con contador de pendientes.
  - `html/smw_core/views/admin/suggestions_index.php` (nuevo) y `html/smw_core/views/admin/suggestion_detail.php` (nuevo).
- **Estáticos (CSP estricta, sin CDNs):**
  - `html/assets/css/smw-suggestions.css` (nuevo): diseño visual infantil, tarjetas táctiles grandes, progreso tipo mapa, bocadillo de Merengue y celebración con `prefers-reduced-motion`.
  - `html/assets/js/smw-suggestions.js` (nuevo): máquina de pasos del asistente, adaptación dinámica de emociones/pistas/preguntas, starter chips y vista previa de la tarjeta resumen.
  - `html/assets/js/smw-admin.js` y `html/assets/css/smw-admin.css`: botones de plantilla de respuesta rápida y estilos de la bandeja.
  - `html/sw.js`: añadir `/assets/css/smw-suggestions.css` y `/assets/js/smw-suggestions.js` a `PRECACHE_URLS`, incrementar `CACHE_NAME` y mantener `/ideas` y `/merengue/*` fuera de caché HTML.
- **Configuración y documentación:**
  - `html/smw_core/config/config.example.php`: añadir `rate_limits.suggestion_cooldown`, `rate_limits.suggestion_create` y `rate_limits.admin_suggestion_update`.
  - `html/smw_core/docs/ADMIN.md`, `DATABASE.md`, `SECURITY.md`, `README.md` y `CHANGELOG.md`: documentar la tabla, flujo infantil y moderación en `/merengue`.

---

### 8. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN OBLIGATORIA

Antes de dar la tarea por finalizada, comprueba y valida:

1. **Sintaxis PHP:** `php -l` sin errores en todos los archivos PHP creados o modificados.
2. **Flujo infantil completo (móvil 360px, tablet y escritorio):**
   - Recorrer los 5 pasos eligiendo tanto `new_idea` como `bug`, verificando que cambian dinámicamente las emociones del Paso 3, las pistas rápidas y las preguntas/starter chips del Paso 4.
   - Preselección automática de lugar al acceder desde `?from=/worlds/tenerife/missions/hard-rock-adeje`.
   - Confirmar que la previsualización en el Paso 5 muestra toda la información organizada, que aparece en «Mis ideas enviadas» tras enviar y que la validación avisa con lenguaje amigable si falta información.
3. **Flujo de administración en `/merengue/suggestions`:**
   - Verificar KPIs, filtros, guardado de nota interna (no visible para el niño) y envío de respuesta amigable + notificación en `/notifications`.
4. **Seguridad y privacidad:**
   - Cero scripts inline, cero handlers inline, CSP intacta sin errores en consola.
   - Confirmar que un jugador A **nunca** puede ver las ideas de un jugador B ni acceder a `/merengue/suggestions`.
   - Confirmar que enviar valores manipulados (categorías/lugares/pistas fuera de lista blanca o payloads XSS en texto) es rechazado o escapado de forma segura.
   - Confirmar que `rate_limits` frena envíos repetidos con un mensaje amigable.
   - Confirmar `X-Robots-Tag: noindex, nofollow` y `Cache-Control: no-store` en `/ideas` y `/merengue/suggestions*`.
