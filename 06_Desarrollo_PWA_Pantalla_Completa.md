# SUPER MARTA WORLD — PROMPT DE DESARROLLO · PWA A PANTALLA COMPLETA SIN MARCOS
## Conversión a Progressive Web App inmersiva (Edge-to-Edge) para móvil, tablet y escritorio

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto frontend especialista en PWA (Progressive Web Apps)**, desarrollador **PHP 8.4/8.5 + Apache** y experto en **seguridad web y ergonomía táctil**.

Vamos a convertir **Super Marta World** en una **PWA instalable a pantalla completa y sin marcos** (*frameless / edge-to-edge*), de modo que al abrirse desde la pantalla de inicio en móvil, tablet o escritorio se comporte como una consola/app nativa, sin barra de direcciones ni cromado del navegador, respetando las áreas seguras de pantalla (*notch*, *Dynamic Island*, barras gestuales) y manteniendo intactas la seguridad, las sesiones y el aislamiento de los minijuegos.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (estética 16 bits original, prohibición de sprites de terceros y apartado 29 sobre propósito humano y bienestar emocional de menores).
- `html/.htaccess` y `html/index.php`.
- `html/smw_core/config/config.example.php` (especialmente el bloque `security.csp` y las cookies de sesión/tokens).
- `html/smw_core/app/Security/SecurityHeaders.php` y `html/smw_core/app/Security/SessionManager.php`.
- `html/smw_core/views/layouts/main.php` y `html/smw_core/views/components/header.php`.
- `html/smw_core/views/missions/play.php` y `html/smw_core/views/missions/partials/hard_rock_map.php`.
- `html/assets/css/smw-base.css`, `html/assets/css/smw-phase2.css` y `html/assets/css/smw-world.css`.
- `html/assets/js/smw-base.js` y `html/assets/js/smw-game-host.js`.
- `html/assets/images/merengue-cap.svg`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 + HTTPS).
- **Raíz pública real:** `html/` (`RewriteBase /`, dominio `https://www.super-marta-world.com`), con el núcleo privado bloqueado en `html/smw_core/`.
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Node.js, sin Vite/Webpack ni Workbox CLI en producción. Todo debe ser **HTML5, CSS3, JavaScript vanilla, PHP nativo y activos estáticos** listos para subir tal cual.
- **CSP estricta (`script-src 'self'`):** está **prohibido** añadir bloques `<script>` inline en `main.php` ni manejadores `onclick="..."`. Toda lógica de registro del Service Worker, detección de modo PWA e instalación debe residir en archivos JS externos bajo `html/assets/js/`.
- **Originalidad visual:** todos los iconos de la app y la pantalla offline deben ser 100% originales basados en la identidad de Super Marta World (`merengue-cap.svg` y paleta 16-bit).

---

### 3. REQUISITOS FUNCIONALES: PWA A PANTALLA COMPLETA SIN MARCOS

#### 3.1. Web App Manifest (`html/manifest.webmanifest`)

Crea `html/manifest.webmanifest` con configuración válida y optimizada para experiencia inmersiva sin marcos:

- `id`: `"/"`
- `name`: `"Super Marta World"`
- `short_name`: `"Super Marta"` (≤ 12 caracteres para evitar recortes en pantalla de inicio).
- `description`: `"Universo de aventuras y minijuegos 16-bit para explorar en familia y con amigos."`
- `lang`: `"es"` y `dir`: `"ltr"`
- `start_url`: `"/?source=pwa"` (nota: `HomeController::index()` ya redirige automáticamente al usuario autenticado hacia `/worlds/tenerife`).
- `scope`: `"/"`
- `display`: `"fullscreen"`
- `display_override`: `["fullscreen", "standalone", "minimal-ui"]`
  - *Nota técnica realista de plataforma:* en Android (Chrome/Edge/Samsung Internet) `fullscreen` abre en modo inmersivo real sin barras del navegador ni del sistema; en escritorio y en iOS/iPadOS (donde Apple aplica sus meta tags propios) recae limpiamente en `standalone` sin barra de URL ni pestañas. Documenta este comportamiento real sin prometer comportamientos que iOS no soporta.
- `orientation`: `"any"` (obligatorio: el mapa de Tenerife y los minijuegos como Pin-Pon, Snorkel o Pilotwings funcionan tanto en vertical como en horizontal; no forzar un único bloqueo global).
- `theme_color`: `"#152b59"` (coherente con `--smw-sky-top`).
- `background_color`: `"#090d1a"` (evita destellos blancos al lanzar la splash screen).
- `categories`: `["games", "entertainment", "kids"]`

#### 3.2. Iconografía PWA completa (`html/assets/icons/`)

Genera los iconos PNG nítidos (pixel-art sin borrosidad) a partir del diseño original de `html/assets/images/merengue-cap.svg` y guárdalos como archivos estáticos listos para SFTP:

- `icon-192.png` (`192x192`, `purpose: "any"`)
- `icon-512.png` (`512x512`, `purpose: "any"`)
- `icon-maskable-192.png` (`192x192`, `purpose: "maskable"`, con fondo opaco `#152b59` y margen de seguridad ≥ 20% para que Android no recorte el gorro en círculos/squircles).
- `icon-maskable-512.png` (`512x512`, `purpose: "maskable"`, mismas reglas de zona segura).
- `apple-touch-icon-180.png` (`180x180`, fondo opaco `#152b59`, sin transparencia, para evitar esquinas negras en iOS/iPadOS).

*(Si utilizas un script local en PHP/GD o Python para rasterizarlos con escalado nearest-neighbor, guárdalo si procede en `smw_core/scripts/` o asegúrate de entregar los PNG finales generados en `html/assets/icons/` para que el hosting no necesite ejecutar nada.)*

#### 3.3. Metadatos de pantalla completa en `<head>` (`html/smw_core/views/layouts/main.php`)

Actualiza `views/layouts/main.php` para añadir:

- `<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">`
- `<link rel="manifest" href="/manifest.webmanifest">`
- `<meta name="theme-color" content="#152b59">`
- `<meta name="mobile-web-app-capable" content="yes">`
- `<meta name="apple-mobile-web-app-capable" content="yes">`
- `<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">`
- `<meta name="apple-mobile-web-app-title" content="Super Marta">`
- `<link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/apple-touch-icon-180.png">`
- Enlace al nuevo script externo `html/assets/js/smw-pwa.js` con `defer`.

#### 3.4. Diseño verdaderamente «Sin Marcos» (Edge-to-Edge) y Safe Areas

En `smw-base.css`, `smw-world.css` (o un nuevo `html/assets/css/smw-pwa.css` cargado en `main.php`) y `smw-pwa.js`:

1. **Detección del modo App instalada:**
   - CSS mediante `@media (display-mode: fullscreen), (display-mode: standalone)`.
   - JS detectando `window.matchMedia('(display-mode: fullscreen)').matches || window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true`, aplicando la clase `smw-pwa-standalone` en `<html>` y `<body>` (y actualizándola si cambia el `display-mode`).
2. **Respeto estricto de áreas seguras (`safe-area-inset-*`):**
   - Definir variables CSS `--smw-safe-top`, `--smw-safe-right`, `--smw-safe-bottom`, `--smw-safe-left` usando `env(safe-area-inset-*, 0px)`.
   - Aplicarlas en `.smw-header`, `.smw-main`, `.smw-game-shell.is-fullscreen` y controles flotantes/inferiores para que el *notch*, la *Dynamic Island*, los bordes curvos y la barra gestual inferior nunca tapen botones, mapas ni HUDs.
3. **Eliminación de marcos web en modo PWA:**
   - Usar `min-height: 100dvh` en `body.smw-body` y `overscroll-behavior-y: none` en `html, body` para evitar el rebote elástico y el *pull-to-refresh* accidental durante el juego.
   - En modo `fullscreen`/`standalone`:
     - Ocultar `.smw-footer` (o colapsarlo completamente) para eliminar cromado de sitio web clásico y dar protagonismo al universo del juego.
     - Hacer la cabecera `.smw-header` más compacta, *sticky* en la parte superior e integrada con `--smw-safe-top` sin sombras/márgenes desperdiciados.
     - En móvil y tablet dentro de la PWA, hacer que las tarjetas principales de mapas (Mapa de Tenerife y Plano del Hotel Hard Rock) y contenedores de juego aprovechen el ancho completo (*edge-to-edge*, reduciendo paddings externos y bordes gruesos perimetrales innecesarios).
     - Aplicar `-webkit-tap-highlight-color: transparent` y `user-select: none` únicamente en elementos de navegación/botones/HUD, **manteniendo siempre seleccionables** los textos de códigos de invitación, ID de jugador (`SMW-XXXXXX`) e inputs.
4. **Integración con `smw-game-host.js` y minijuegos:**
   - Verificar que al lanzar cualquier minijuego (`/worlds/.../play?phase=...`) dentro de la PWA:
     - El modo `is-fullscreen` + `mobile_immersive` ocupe el 100% real (`100vw` × `100dvh`) sin dobles bordes ni barras sobrantes.
     - Al pulsar **«✕ Salir»** dentro de un minijuego inmersivo en modo PWA, no deje al jugador atrapado ni ante un marco vacío incómodo: debe regresar limpiamente a la vista de selector de fases / plano del hotel o mostrar controles claros de vuelta al mapa.
     - Si el usuario solicita pantalla completa nativa (`requestFullscreen`) en Android/Desktop, gestionar el fallback silencioso en iOS Safari sin errores en consola.
5. **Navegación autosuficiente sin botones del navegador:**
   - Al no haber barra del navegador (especialmente en iOS standalone), auditar las vistas principales (`login`, `register`, `profile`, `friends`, `invitations`, `blocks`, `notifications`, `missions/detail`, `pages/error`) para garantizar que todas dispongan de navegación interna clara para volver atrás o al mapa principal.
   - Verificar que no haya enlaces internos que abran pestañas externas (`target="_blank"`) rompiendo la experiencia *standalone*.

---

### 4. SERVICE WORKER SEGURO (`html/sw.js`) Y EXPERIENCIA OFFLINE (`html/offline.html`)

#### 4.1. Reglas críticas de seguridad y caché (NO NEGOCIABLES)

Super Marta World gestiona cuentas de menores, sesiones autenticadas (`SMW_SESSID`, `SMW_ACCESS`, `SMW_REFRESH`), tokens CSRF embebidos en el HTML, API validada en servidor (`/api/v1/*`) y minijuegos aislados (`/games/sandbox/*`). Por tanto, `html/sw.js` **DEBE cumplir estrictamente**:

1. **NUNCA cachear:**
   - Peticiones que no sean `GET` (`POST`, `PUT`, `DELETE`, etc.).
   - Ninguna ruta `/api/*` (ni `/api/v1/estado`, ni `/api/v1/auth/refresh`, ni `/api/v1/game-sessions/*`).
   - Ninguna ruta `/games/sandbox/*` (requieren autenticación y tienen CSP propia del sandbox).
   - Ninguna respuesta HTML dinámica o autenticada (`/`, `/worlds/*`, `/profile*`, `/friends*`, `/invitations*`, `/notifications*`, `/login`, `/register`, `/logout`) — cachear HTML rompería tokens CSRF y podría exponer datos de una sesión tras cerrar sesión.
   - Respuestas con código distinto de `200` o de otro origen (`url.origin !== self.location.origin`).
2. **Qué SÍ cachear (caché versionado `smw-static-v1`):**
   - Precaché en `install`: `/offline.html` y activos públicos esenciales (`/assets/css/smw-base.css`, `/assets/css/smw-phase2.css`, `/assets/css/smw-world.css`, `/assets/js/smw-base.js`, `/assets/js/smw-pwa.js`, `/assets/images/merengue-cap.svg`, `/assets/icons/icon-192.png`).
   - Estrategia *Stale-While-Revalidate* exclusivamente para recursos estáticos públicos bajo `/assets/` (CSS, JS, SVG, PNG, iconos).
3. **Navegación (`request.mode === 'navigate'`):**
   - Ir siempre a la red (`fetch(request)`).
   - Si la red falla (sin conexión), responder con `/offline.html` desde caché.
4. **Ciclo de vida y actualizaciones limpias:**
   - En `activate`, eliminar automáticamente cualquier caché antigua cuyo nombre no coincida con la versión actual (`CACHE_NAME`).
   - No forzar recargas bruscas mientras el usuario esté jugando dentro de `/play` (evitar perder partidas activas en mitad de una actualización del SW).

#### 4.2. Página offline 16-bit (`html/offline.html`)

Crea `html/offline.html` 100% autocontenida (CSS inline y gráfico ligero o `merengue-cap.svg` precacheado) con:

- Estética 16-bit coherente con Super Marta World.
- Mensaje positivo, claro y adaptado a menores: *«¡Sin señal en la isla! Parece que ahora mismo no tienes conexión a internet. Cuando vuelva la señal, pulsa reintentar para seguir tu aventura.»*
- Botón grande y táctil **`↻ Reintentar`** (usando JS externo o recarga segura sin romper CSP; si `offline.html` se sirve estático fuera de PHP, mantener el código limpio y sin dependencias externas).

---

### 5. INSTALACIÓN DISCRETA Y RESPETUOSA (APARTADO 29 DE `0_fase.md`)

En `html/assets/js/smw-pwa.js` y `views/components/header.php` (o barra discreta opcional):

- **Prohibido** mostrar modales invasivos, interrupciones al cargar la página o mensajes de presión para instalar la app.
- Escuchar `beforeinstallprompt` (Android / Chrome / Edge): guardar el evento y mostrar un botón discreto y voluntario **`📲 Instalar app`** (por ejemplo en el menú/cabecera o tarjeta sutil cerrable).
- Al pulsar el botón, lanzar el diálogo nativo de instalación; si el usuario lo descarta, ocultarlo respetuosamente y recordar la preferencia en `localStorage` (ej. durante 14 días).
- En **iOS / iPadOS Safari** (cuando no exista `beforeinstallprompt` y `!navigator.standalone`), si el usuario pulsa el botón opcional **`📲 Instalar app`**, mostrar un pequeño panel explicativo amigable de 2 pasos (*«1. Pulsa el botón Compartir · 2. Toca "Añadir a pantalla de inicio"»*) fácil de cerrar.
- En cuanto se detecte `appinstalled` o modo `standalone`/`fullscreen`, ocultar completamente cualquier botón o aviso de instalación.

---

### 6. APACHE, CABECERAS HTTP Y CSP

1. **`html/.htaccess`:**
   - Añadir tipo MIME oficial para el manifest:
     `AddType application/manifest+json .webmanifest`
   - Asegurar cabeceras de caché adecuadas mediante `mod_headers` (si está disponible, envuelto en `<IfModule mod_headers.c>`):
     - `/sw.js`: `Cache-Control: no-cache, no-store, must-revalidate` (imprescindible para que el navegador detecte actualizaciones del Service Worker).
     - `/manifest.webmanifest`: `Cache-Control: public, max-age=3600`.
   - Mantener intactas las reglas existentes de bloqueo de `smw_core/`, archivos ocultos, redirección HTTPS y front-controller `index.php` (comprobando que `manifest.webmanifest`, `sw.js`, `offline.html` y `assets/icons/*` se sirvan como ficheros reales sin pasar por `index.php`).
2. **CSP (`html/smw_core/config/config.example.php` y verificación de `SecurityHeaders.php`):**
   - Añadir explícitamente `'worker-src' => "'self'"` y `'manifest-src' => "'self'"` a la configuración de CSP en `config.example.php` (e indicar al usuario replicarlo en `config.local.php` si sobreescribe `security.csp`).
   - Verificar que `script-src` siga siendo estrictamente `'self'` (sin `'unsafe-inline'`).

---

### 7. FORMA DE TRABAJO Y CRITERIOS DE ACEPTACIÓN

#### Inspección previa
Antes de editar archivos, entrega un breve resumen técnico con:
1. Hallazgos en `main.php`, `.htaccess`, `SecurityHeaders.php`, `config.example.php` y `smw-game-host.js`.
2. Lista exacta de archivos nuevos y archivos a modificar.
3. Confirmación de compatibilidad con la CSP y las sesiones actuales.

#### Criterios de aceptación (Checklist)
La implementación se considerará terminada cuando:

- [ ] `html/manifest.webmanifest` sea válido (JSON bien formado, `display: "fullscreen"`, `display_override: ["fullscreen", "standalone", "minimal-ui"]`, `start_url`, `scope`, colores y todos los iconos `any` + `maskable`).
- [ ] Existan todos los iconos PNG estáticos en `html/assets/icons/` (`192`, `512`, `maskable 192`, `maskable 512`, `apple-touch-icon 180`), 100% originales basados en `merengue-cap.svg`.
- [ ] `views/layouts/main.php` incluya `viewport-fit=cover`, manifest, `theme-color`, meta tags de iOS/Android y cargue `smw-pwa.js` con `defer` (cero scripts inline).
- [ ] En modo PWA instalado (`fullscreen` / `standalone`), la interfaz se vea **sin marcos web**, sin footer innecesario, respetando `env(safe-area-inset-*)`, sin *pull-to-refresh* accidental y con integración fluida de mapas y minijuegos (`smw-game-host.js`).
- [ ] `html/sw.js` se registre en ámbito `/` sin errores de CSP, cachee únicamente activos estáticos públicos + `offline.html`, y **nunca** cachee HTML autenticado, `/api/v1/*`, `/games/sandbox/*` ni peticiones `POST`.
- [ ] `html/offline.html` se muestre limpiamente cuando se navegue sin conexión.
- [ ] El botón opcional de instalación funcione en Android/Desktop (`beforeinstallprompt`), muestre ayuda discreta en iOS Safari y desaparezca automáticamente cuando ya se ejecute como PWA.
- [ ] `html/.htaccess` configure el MIME de `.webmanifest` y `no-cache` para `sw.js` sin alterar el bloqueo de `smw_core/`.
- [ ] Se verifique `php -l` en todos los archivos PHP modificados, se actualice `html/smw_core/CHANGELOG.md` y se entreguen instrucciones claras de **despliegue por SFTP** y **pruebas en producción** (DevTools → Application/Lighthouse, Android Chrome, iOS Safari «Añadir a pantalla de inicio» y Escritorio), distinguiendo claramente qué se ha verificado localmente y qué requiere prueba en Arsys bajo HTTPS real.
