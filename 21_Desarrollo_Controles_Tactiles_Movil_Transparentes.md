# SUPER MARTA WORLD — PROMPT DE DESARROLLO · CONTROLES TÁCTILES MÓVILES TRANSPARENTES UNIFICADOS

## Joystick virtual híbrido transparente a la izquierda y botones transparentes a la derecha sobre el lienzo en todos los minijuegos, adaptación transparente del control deslizante de Pin-Pon, reubicación móvil del minimapa de Kayak y componente reutilizable en el SDK (`SMW-GAME-PROTOCOL-1.0`)

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador senior de videojuegos HTML5 Canvas (estética retro 16 bits, JavaScript vanilla sin librerías externas), especialista en ergonomía táctil móvil/infantil (multitouch, Pointer Events, PWA) y seguridad web en iframes sandbox**.

Vamos a auditar y unificar la experiencia táctil móvil de **todos los minijuegos activos de Super Marta World** para que el jugador disfrute de una **vista limpia a pantalla completa del lienzo** (tanto en navegador normal como en modo pantalla completa inmersivo) con **controles transparentes estilo glassmorphism retro 16-bit superpuestos sobre la imagen**:

- **Mano izquierda:** un **joystick virtual híbrido transparente** (visible en reposo abajo a la izquierda, con recentrado suave bajo el pulgar si el jugador apoya cerca dentro del cuadrante inferior izquierdo).
- **Mano derecha:** **botones circulares transparentes** en arco ergonómico de pulgar adaptados a las acciones de cada juego.
- **Excepción específica — Pin-Pon en la Terraza (`ping-pong.html`):** conservar el **control deslizante existente** (`◀ DESLIZA AQUÍ ▶` + botón `⚡ GOLPE`), pero rediseñado como **capa transparente superpuesta directamente sobre la pista** (sin barra inferior opaca ni botones `◀ ▶` en móvil).
- **Caso especial — Kayak en Los Gigantes (`kayak-cuevas-delfines.html`):** en móvil/tablet con controles táctiles activos, **reubicar el minimapa a la esquina superior derecha** (debajo de la barra HUD) para liberar por completo la esquina inferior derecha al pulgar derecho.
- **Reutilización para futuros minijuegos:** crear un módulo ligero compartido `smw-touch-controls.js` inyectado automáticamente por `GameSandboxController.php` (junto a `smw-game-sdk.js`), actualizar la plantilla `starter-minigame` y documentar la norma en `GAME_INTEGRATION_PROTOCOL.md`.

Antes de crear o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (estética retro 16 bits original, accesibilidad y ergonomía infantil).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (`SMW-GAME-PROTOCOL-1.0`, modo pantalla completa inmersivo móvil).
- `html/smw_core/app/Controllers/GameSandboxController.php` (inyección inline de `smw-game-sdk.js` y CSP del iframe sandbox).
- `html/smw_core/games/sdk/smw-game-sdk.js`.
- `html/assets/js/smw-game-host.js` (detección de `isMobileImmersiveViewport()`, eventos `SMW_HOST_STATE`).
- `html/sw.js` (en caso de modificar `html/assets/js/smw-game-host.js`, actualizar versión de caché).
- `html/smw_core/games/templates/starter-minigame/index.html`.
- Los **6 minijuegos activos** del proyecto:
  1. `html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html`
  2. `html/smw_core/games/missions/tenerife-airport/salto-paracaidas.html`
  3. `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html`
  4. `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html`
  5. `html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html`
  6. `html/smw_core/games/missions/tenerife-kayak-los-gigantes/kayak-cuevas-delfines.html`

**Regla de oro:** no alteres la lógica de validación en servidor (`GameChallengeRegistry.php`, `GameSessionService.php`), ni el protocolo de envío de telemetría/puntuaciones, ni los controles de teclado/ratón/gamepad en PC. Esta mejora actúa exclusivamente sobre la capa de interfaz y entrada táctil, manteniendo intacta la jugabilidad y equidad de las partidas.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + HTTPS), despliegue **100% por SFTP**.
- **Sin dependencias externas:** prohibido Node.js, npm, Vite/Webpack, nipplejs u otras librerías externas, fuentes remotas o CDNs. Todo debe ser **JavaScript vanilla + CSS propio**.
- **CSP estricta del iframe sandbox (`GameSandboxController.php`):**
  `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src 'none'; connect-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none';`
  - El nuevo módulo `html/smw_core/games/sdk/smw-touch-controls.js` debe inyectarse **inline** por `GameSandboxController.php` justo después de `smw-game-sdk.js` (nunca mediante `<script src="...">` externo).
  - Sus estilos deben inyectarse de forma segura creando una única etiqueta `<style id="smw-touch-controls-style">` (compatible con `style-src 'unsafe-inline'`).
- **Origen opaco (`sandbox="allow-scripts"` sin `allow-same-origin`):**
  - El iframe tiene origen `null`; cualquier acceso directo a `localStorage` o `sessionStorage` puede lanzar `SecurityError`. Todo acceso a almacenamiento local debe evitarse o protegerse estrictamente con `try { ... } catch (_) {}`, manteniendo el estado del toggle táctil en memoria de sesión como garantía principal.
- **Compatibilidad PWA e iOS/Android:**
  - Respetar siempre `env(safe-area-inset-top)`, `env(safe-area-inset-right)`, `env(safe-area-inset-bottom)` y `env(safe-area-inset-left)`.
  - Prevenir scroll accidental, rebote elástico, zoom por doble toque, selección de texto y menú contextual al mantener pulsado (`touch-action: none`, `user-select: none`, `-webkit-user-select: none`, `-webkit-touch-callout: none`, `preventDefault()` en `contextmenu` sobre los controles).
- **Sin migraciones SQL necesarias:** esta fase no modifica la base de datos.

---

### 3. ARQUITECTURA COMÚN: MÓDULO REUTILIZABLE `SMWTouchControls`

#### 3.1. Inyección automática en el Sandbox (`GameSandboxController.php`)
- Crea el archivo **`html/smw_core/games/sdk/smw-touch-controls.js`** que exponga el namespace global **`window.SMWTouchControls`**.
- En **`html/smw_core/app/Controllers/GameSandboxController.php`**, inyecta `smw-touch-controls.js` inline justo después de `smw-game-sdk.js` (si el archivo existe), siguiendo exactamente el mismo patrón seguro actual.
- En **`html/assets/js/smw-game-host.js`** y **`html/smw_core/games/sdk/smw-game-sdk.js`** (opcional y 100% retrocompatible): añade la propiedad booleana `touch_device` al payload `SMW_HOST_STATE` para complementar la detección interna del iframe; si se modifica `smw-game-host.js`, incrementa `CACHE_NAME` en `html/sw.js`.

#### 3.2. Detección inteligente de dispositivo y toggle manual en PC
Implementa en `SMWTouchControls` un detector unificado `detectTouchDevice(hostState)`:
- Devuelve `true` si se cumple cualquiera de:
  - `window.matchMedia('(pointer: coarse)').matches`
  - `window.matchMedia('(hover: none)').matches && (navigator.maxTouchPoints > 0 || 'ontouchstart' in window)`
  - `hostState && (hostState.mobile_immersive || hostState.touch_device)`
  - Viewport estrictamente móvil: `Math.min(window.innerWidth, window.innerHeight) <= 540`
  - O si el usuario ha activado el botón manual de controles táctiles.
- **Regla de visibilidad:**
  - **En móvil y tablet táctil:** los controles táctiles se muestran **siempre superpuestos sobre el lienzo del juego** durante el gameplay activo, **tanto en vista normal como en pantalla completa inmersiva** (eliminando las barras inferiores opacas que hoy recortan la imagen).
  - **En PC (escritorio con ratón/teclado):** los controles táctiles permanecen **ocultos por defecto** para ofrecer un lienzo limpio, pero todos los juegos incorporan un **botón discreto en su barra superior de herramientas** (`🕹️` con `title="Mostrar/ocultar controles táctiles"` y `aria-pressed`) que permite activarlos o desactivarlos manualmente en cualquier momento (útil para portátiles 2-en-1, pantallas táctiles de escritorio o pruebas).
  - **Ocultación automática en overlays:** cuando se muestra una pantalla de configuración inicial, pausa, cinemática de embarque o resultados (`setVisible(false)`), la capa de controles táctiles se oculta y libera todos los punteros activos (`reset()`), evitando pulsaciones fantasma o que tape botones de los modales.

#### 3.3. Estética visual: Glassmorphism retro 16-bit sutil + Feedback háptico
Todos los controles creados por `SMWTouchControls` (y la barra deslizante de Pin-Pon) deben compartir una identidad visual coherente y limpia:

- **Estado en reposo (sin tocar):**
  - Opacidad global aproximada de **0.26** (`opacity: 0.28` en contorno/icono y fondo translúcido `rgba(10, 22, 46, 0.24)`), garantizando que el escenario del juego se vea con total claridad a través del control.
  - Desenfoque sutil `backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);`.
  - Borde fino nítido `1.5px solid rgba(226, 232, 240, 0.42)` con micro-brillo interior (`inset 0 1px 0 rgba(255, 255, 255, 0.22)`) y sombra ligera para conservar legibilidad tanto sobre cielos claros/mar turquesa como sobre lava/cuevas oscuras.
  - Tipografía pixel/monospace coherente (`"Courier New", Courier, monospace`) e iconos claros para público infantil.
- **Estado activo (al pulsar o mover):**
  - Transición rápida (`80–120 ms`) elevando la presencia visual a **~0.78–0.85** (`background: rgba(15, 34, 68, 0.56)` o tinte suave del color de acción), borde luminoso acentuado (ej. dorado `#fde047`, verde agua `#4ade80`, cian `#38bdf8`, naranja `#fb923c`, coral `#f87171`), halo sutil (`box-shadow: 0 0 14px ...`) y ligera compresión táctil (`transform: scale(0.95)`).
- **Feedback háptico suave (respetuoso y seguro):**
  - Función helper `SMWTouchControls.haptic(type)` que invoque `navigator.vibrate(...)` protegida con `try/catch` y verificación de soporte:
    - `'tap'` (botón normal): `10` ms
    - `'stick'` (al salir por primera vez de la deadzone): `8` ms
    - `'special'` (turbo, smash, abrir paracaídas, avistar delfines): `16` ms
  - Nunca lanzar errores en navegadores sin API de vibración (ej. iOS Safari o desktop).

#### 3.4. Especificación del Joystick Virtual Híbrido (Mano Izquierda)
El componente `SMWTouchControls.createOverlay(containerEl, config)` debe crear la capa `.smw-touch-layer` (`position: absolute; inset: 0; z-index: 18; pointer-events: none;`) directamente sobre el contenedor del canvas (`.pw-canvas-wrap`, `.snk-canvas-wrap`, `.ral-stage`, `.kyk-stage`) con:

1. **Zona de captura izquierda (`.smw-joy-zone`):**
   - Posicionada en el cuadrante inferior izquierdo (`left: 0; bottom: 0; width: 46%; height: 62%; pointer-events: auto; touch-action: none;`), dejando libre la barra superior HUD y sin solapar nunca la zona derecha de botones.
2. **Base y palanca del joystick (`.smw-joy-base` + `.smw-joy-knob`):**
   - **Tamaño adaptativo:**
     - Estándar móvil/tablet: base `112px × 112px`, knob `48px × 48px`, radio de recorrido útil `36–40px`.
     - Landscape compacto (`max-height: 430px`): base `96px × 96px`, knob `42px × 42px`, radio `30–34px`.
   - **Guías direccionales sutiles:** marcas mínimas (`▲ ▼ ◀ ▶` en modo `360`, o `◀ ▶` más visibles en modo `horizontal` para Buggy) integradas en el anillo base con muy baja opacidad.
   - **Comportamiento híbrido (clave de ergonomía infantil):**
     - **En reposo:** la base descansa visible (opacidad ~0.26) en la esquina inferior izquierda con margen cómodo (`left: max(18px, calc(env(safe-area-inset-left) + 14px))`, `bottom: max(18px, calc(env(safe-area-inset-bottom) + 14px))`).
     - **Al apoyar el pulgar (`pointerdown` dentro de `.smw-joy-zone`):**
       - Se captura `e.pointerId` con `setPointerCapture`.
       - Si el dedo cae cerca del anclaje (dentro de la zona izquierda), la base se **reubica suavemente** centrada bajo el punto exacto del toque (acotada dentro de márgenes seguros del contenedor para que el anillo nunca quede cortado por los bordes de pantalla), iniciando el vector en `(0, 0)` sin tirones bruscos.
     - **Al arrastrar (`pointermove` del mismo `pointerId`):**
       - Se calcula el desplazamiento `(dx, dy)` respecto al centro de la base, limitado circularmente al radio máximo `R`.
       - Se aplica **zona muerta (`deadzone`, por defecto `0.14`)** con remapeo lineal suave de `[deadzone, 1]` a `[0, 1]` para respuesta progresiva y sin saltos.
       - Si `axes === 'horizontal'` (ej. Buggy), el knob se desplaza principalmente en horizontal (con leve amortiguación vertical estética de ±25% para sentirse orgánico) y expone `x ∈ [-1, 1]`.
       - Se invoca el callback `onJoystick({ x, y, magnitude, angle, active: true })`.
     - **Al soltar (`pointerup`, `pointercancel`, `lostpointercapture` o `window.blur`):**
       - El knob vuelve al centro, la base regresa suavemente (transición ~160 ms) a su posición de reposo abajo-izquierda, baja a opacidad de reposo y emite `onJoystick({ x: 0, y: 0, magnitude: 0, angle: 0, active: false })`.

#### 3.5. Especificación de los Botones Transparentes (Mano Derecha)
En la misma capa `.smw-touch-layer`, crear el contenedor `.smw-btn-cluster` en la esquina inferior derecha (`right: max(16px, calc(env(safe-area-inset-right) + 12px))`, `bottom: max(16px, calc(env(safe-area-inset-bottom) + 12px))`):

- **Disposición ergonómica:**
  - **1 botón** (Avioneta, Paracaídas, Snorkel): botón circular principal grande (`70px × 70px`; `60px × 60px` en landscape compacto) centrado en el alcance natural del pulgar derecho.
  - **2–4 botones** (Buggy, Kayak): botón principal grande en la posición natural del pulgar (abajo-derecha) y botones secundarios (`52px–58px`) dispuestos en **arco ergonómico** arriba y a la izquierda del principal, con separación mínima de `10px` entre bordes táctiles para evitar pulsaciones erróneas con dedos pequeños.
- **Gestión multitouch impecable:**
  - Cada botón rastrea su propio `activePointerId` usando `setPointerCapture(e.pointerId)` en `pointerdown`, permitiendo mantener pulsado el joystick izquierdo + 1 o 2 botones derechos simultáneamente (ej. girar + acelerar + derrapar o turbo en Buggy).
  - Soporta dos modos:
    - `mode: 'hold'` → `onChange(true/false)` (para Turbo, Nadar continuo, Gas, Freno, Drift, Remar, Atrás).
    - `mode: 'tap'` → `onPress()` al instante en `pointerdown` (para Abrir Paracaídas, Smash/Saque, Avistar Delfines, Alinear Ruta).
  - API auxiliar para estado dinámico de botones desde cada juego: `setButtonState(id, { hidden, disabled, urgent, active, label, icon })` (imprescindible para el aviso urgente de Paracaídas, el botón contextual `🐬 AVISTAR` en Kayak o el estado `serve-ready` en Pin-Pon).

---

### 4. ESPECIFICACIÓN DETALLADA JUEGO POR JUEGO

#### 4.1. Vuelo en Avioneta (`html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html`)
- **Problema actual:** usa cruceta D-pad de 4 teclas en un footer opaco `.pw-controls` que solo se superpone en `is-mobile-immersive`; además en modo inmersivo móvil oculta `.pw-mini-tools`, haciendo inaccesible el botón `↕ Eje Y` (invertir eje vertical).
- **Adaptación requerida:**
  - Eliminar el bloque inferior `.pw-controls` del flujo normal (el `.pw-canvas-wrap` pasa a ocupar `flex: 1` con todo el alto disponible bajo `.pw-top-bar`, tanto en móvil normal como en fullscreen y en PC).
  - Mover `↕ Eje Y` (`#btn-invert-y`), `🔊 Audio` (`#btn-mute`) y el nuevo toggle discreto `🕹️` a la barra superior `.pw-top-bar` (visibles y compactos tanto en móvil como en PC, respetando la etiqueta corta en pantallas estrechas).
  - **Mano izquierda:** joystick híbrido transparente 360° conectado directamente a un vector analógico (`joyVec.dx`, `joyVec.dy`) integrado en el bucle de vuelo exactamente igual que `dragVec`, respetando `invertY` (`↕ Eje Y`). Desactivar el antiguo arrastre libre sobre el canvas cuando los controles táctiles estén activos para evitar doble entrada accidental.
  - **Mano derecha:** 1 botón circular transparente grande `⚡ TURBO` (`accent: 'amber'`, modo `hold`) conectado a `keys.turbo`.
  - Mantener 100% intactos los controles de teclado en PC (Flechas/WASD + Espacio/Shift/Enter) y actualizar los textos de ayuda para reflejar el nuevo joystick táctil + botón Turbo.

#### 4.2. Salto en Paracaídas (`html/smw_core/games/missions/tenerife-airport/salto-paracaidas.html`)
- **Problema actual:** idéntica estructura de cruceta D-pad y barra inferior opaca fuera de `is-mobile-immersive`.
- **Adaptación requerida:**
  - Eliminar la barra inferior `.pw-controls`; el lienzo `.pw-canvas-wrap` ocupa todo el espacio jugable bajo la barra superior.
  - Añadir el botón toggle `🕹️` y mantener `🔊` en la barra superior `.pw-top-bar`.
  - **Mano izquierda:** joystick híbrido transparente 360° alimentando movimiento analógico suave (`joyVec.dx`, `joyVec.dy`) tanto en caída libre hacia los aros como planeando hacia la diana tras abrir el paracaídas. Desactivar el arrastre duplicado sobre el canvas mientras la capa táctil esté activa.
  - **Mano derecha:** 1 botón circular transparente grande `🪂 ABRIR` (`accent: 'emerald'`, modo `tap`) que invoca `openParachute()`.
    - Conservar el estado `urgent` (pulso luminoso dorado/verde llamativo) cuando la altitud entra en el tramo recomendado para abrir.
    - Una vez desplegado el paracaídas, pasar el botón a estado discreto/atenuado (`disabled: true` o `label: '✓ ABIERTO'` muy translúcido) para que no distraiga ni tape la diana al aterrizar.
  - Mantener intactos los controles de teclado en PC y actualizar textos de instrucciones.

#### 4.3. Pin-Pon en la Terraza (`html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html`) — **EXCEPCIÓN EXPLÍCITA**
- **Requisito exacto:** **NO sustituir por joystick**. Conservar el control deslizante existente, pero **100% transparente sobre la imagen del juego**.
- **Problema actual:** `.pp-controls` es una barra inferior sólida `#0b1024` (y en fullscreen usa un degradado oscuro `rgba(9,14,30,0.82)`) con 3 elementos (`◀ ▶` + track + `⚡ GOLPE`) que recortan visualmente la parte inferior de la pista.
- **Adaptación requerida:**
  - Hacer que `.pp-canvas-wrap` ocupe el 100% del alto jugable bajo `.pp-top-bar` en todos los modos.
  - Convertir `.pp-controls` en un **overlay flotante transparente** (`position: absolute; left: 0; right: 0; bottom: 0; z-index: 18; background: transparent; border: 0; pointer-events: none;`) respetando `env(safe-area-inset-*)`.
  - **En móvil/tablet táctil (o cuando el toggle `🕹️` esté activo):**
    - **Ocultar los botones `◀ ▶`** (`.pp-move-btns { display: none; }`) para despejar la pista y dar más anchura y precisión a la zona deslizante.
    - **Barra deslizante transparente (`.pp-touch-track`):** estilo glassmorphism retro sutil (~25% opacidad en reposo, borde translúcido `rgba(125, 211, 252, 0.42)`, `backdrop-filter: blur(4px)`, texto discreto `◀ DESLIZA ▶` y thumb luminoso translúcido que sube de opacidad a ~78% al arrastrar). Mantiene el mapeo fluido `mapClientXToWorldX` existente, con un margen cómodo para llegar sin esfuerzo a las esquinas de la mesa.
    - **Botón `⚡ GOLPE` transparente a la derecha:** botón circular/pill glassmorphism (~28% reposo / ~82% activo + feedback háptico `'special'`), manteniendo el pulso visual `serve-ready` cuando es turno de saque del jugador (cambiando etiqueta breve a `🏓 SAQUE` y luego `⚡ GOLPE`).
    - Mantener también el deslizamiento directo sobre el canvas y toque para sacar.
  - **En PC (escritorio sin táctil):** ocultar `.pp-controls` por defecto (ratón + teclado `←/→`, `A/D`, `Espacio/↑/W` funcionan directamente sobre el lienzo limpio), con botón `🕹️` en `.pp-tools` por si se desea mostrar el control táctil transparente.
  - Ocultar la capa de controles transparentes cuando estén abiertos los overlays de setup, pausa o resultado.

#### 4.4. Snorkel en la Laguna Atlántica (`html/smw_core/games/missions/tenerife-hard-rock/snorkel.html`)
- **Problema actual:** `.snk-controls` es una barra inferior opaca con 3 botones lineales (`◀ ▼ ▶`) a la izquierda y `🏊 NADAR` a la derecha, con degradado oscuro incluso en `is-mobile-immersive`.
- **Adaptación requerida:**
  - Eliminar la barra inferior opaca; `.snk-canvas-wrap` ocupa el 100% de la altura jugable bajo `.snk-top-bar`.
  - Añadir botón toggle `🕹️` en `.snk-tools`.
  - **Mano izquierda:** joystick híbrido transparente en **modo mixto natural**:
    - Eje X (`x ∈ [-1, 1]`): movimiento horizontal suave/progresivo izquierda-derecha (si `|x| > deadzone`, escalar la aceleración/velocidad horizontal proporcionalmente a `x` para esquivar erizos y recoger tesoros con mayor precisión que un botón binario).
    - Eje Y hacia abajo (`y > 0.35`): activa inmersión rápida (`down`, equivalente a mantener `↓ / S`).
    - Eje Y hacia arriba no interfiere con la brazada clásica (mantiene la mecánica de ritmo en el botón derecho, evitando que un niño suba sin querer al moverse en horizontal).
  - **Mano derecha:** 1 botón circular transparente grande `🏊 NADAR` (`accent: 'cyan'`, modo `hold` + impulso inmediato en `pointerdown`) conectado a `performSwimStroke()` y `keys.swimHeld`.
  - Mantener intactos teclado en PC (`←/→/↓`, `WASD`, `Espacio/↑/Z`, `P`) y actualizar los textos de instrucciones/pausa.

#### 4.5. Rally Volcánico en Buggy (`html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html`)
- **Problema actual:** `.ral-touch-bar` ocupa un footer opaco fuera de fullscreen con botones binarios `◀ IZQ / ▶ DER` y 4 botones en línea a la derecha (ocultando `FRENO` en pantallas estrechas).
- **Adaptación requerida:**
  - Eliminar la barra inferior `.ral-touch-bar` del flujo normal; `.ral-stage` y `#ral-canvas` ocupan todo el espacio disponible bajo `.ral-top-bar`.
  - Añadir el botón toggle `🕹️` en `.ral-tools` (junto a `📷`, `⛽ AUTO`, `🔊`, `⏸`, `⚙`).
  - **Mano izquierda:** joystick híbrido transparente en modo **giro progresivo analógico** (`axes: 'horizontal'`):
    - Conecta directamente `joy.x ∈ [-1, 1]` al `steer` analógico de `getPlayerInput()` (el motor físico `PhysicsEngine` ya soporta dirección continua `-1..+1`, lo que mejorará muchísimo el control de curvas y derrapes en móvil frente a `◀ ▶` binarios).
  - **Mano derecha:** clúster de botones transparentes en **arco ergonómico de pulgar**:
    - **Principal (abajo-derecha, 66–70 px):** `⛽ GAS` (`accent: 'emerald'`, modo `hold`). Cuando `Auto-Gas` esté activado por defecto en móvil, mostrar un sutil indicador `AUTO` o menor énfasis visual, permitiendo igualmente pisar gas manual cuando se desactive `Auto-Gas`.
    - **Arco secundario (50–54 px):**
      - `🔥 DRIFT` (`accent: 'amber'`, modo `hold`, izquierda del gas).
      - `⚡ TURBO` (`accent: 'cyan'`, modo `hold`, diagonal superior-izquierda del gas, iluminado sutilmente cuando haya carga de turbo disponible).
      - `▼ FRENO` (`accent: 'rose'`, modo `hold`, compacto encima del gas; visible ahora también en móviles estrechos gracias a la distribución en arco sin salirse del ancho).
  - Ocultar controles táctiles durante setup, pausa y podio; mantener intactos teclado y Gamepad API en PC.

#### 4.6. Kayak con Delfines en Los Gigantes (`html/smw_core/games/missions/tenerife-kayak-los-gigantes/kayak-cuevas-delfines.html`)
- **Problema actual:** los botones táctiles ya flotan sobre el lienzo, pero son rectangulares y muy opacos (`rgba(6, 28, 52, 0.78)`), el timón es binario (`◀ ▶`) y el **minimapa abajo a la derecha** obliga a desplazar los botones derechos a posiciones menos cómodas (`bottom: 146px` o `right: 124px`).
- **Adaptación requerida:**
  - **Reubicación inteligente del minimapa en móvil/tablet:**
    - Cuando los controles táctiles estén activos (`kyk-touch-visible`), aplicar una clase/regla CSS que mueva `.kyk-minimap-wrap` a la **esquina superior derecha debajo del HUD** (`top: calc(var(--kyk-hud-bottom, 42px) + 8px); right: max(8px, env(safe-area-inset-right)); bottom: auto;`), con tamaño compacto (`108px × 108px` en portrait / `96px × 96px` en landscape compacto) y borde translúcido para no tapar el centro del campo de visión ni las cuevas.
    - En PC sin controles táctiles activos, el minimapa se mantiene exactamente en su ubicación original **abajo a la derecha**.
    - Ajustar `.kyk-goal-strip` / `.kyk-toast` si hace falta para que nunca colisionen con el minimapa superior derecho en móvil.
  - Añadir botón toggle `🕹️` en `.kyk-tools`.
  - **Mano izquierda:** joystick híbrido transparente en **modo mixto natural (2 ejes)**:
    - Eje X (`x ∈ [-1, 1]`): giro analógico suave del kayak (actualizar `KayakPhysics` para leer un `input.steer` continuo `[-1, 1]` en lugar de únicamente `-1 / 0 / +1`, manteniendo el mismo `turnRate` máximo para no alterar el equilibrio).
    - Eje Y: empujar arriba (`y < -0.35`) activa `forward` (remar adelante) y empujar abajo (`y > 0.40`) activa `reverse` (remar atrás), combinable con `OR` lógico junto a los botones derechos para que el niño pueda navegar tanto a dos manos como con el pulgar izquierdo si lo prefiere.
  - **Mano derecha (esquina inferior derecha ahora 100% libre):** clúster de botones circulares transparentes en arco ergonómico:
    - **Principal (abajo-derecha, 68 px):** `🛶 REMAR` (`accent: 'emerald'`, modo `hold`).
    - **Secundarios en arco (48–54 px):**
      - `▼ ATRÁS` (`accent: 'slate'`, modo `hold`, izquierda de Remar).
      - `↻ RUTA` (`accent: 'sky'`, modo `tap`, pequeño arriba-izquierda o junto a la barra superior, invocando `KayakPhysics.triggerAlignToRoute`).
    - **Contextual luminoso:** `🐬 AVISTAR` (`accent: 'gold'`, modo `tap`), oculto normalmente y visible con halo dorado suave justo encima de `🛶 REMAR` únicamente cuando `state.spotCandidate` esté activo.
  - Mantener ocultos los controles táctiles durante la escena de embarque inicial (`setup` / `boarding`), pausa y resultado final.

---

### 5. ACTUALIZACIÓN DE PLANTILLA Y DOCUMENTACIÓN DEL PROTOCOLO

1. **`html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md`:**
   - Añadir una subsección **§3.4. Controles táctiles transparentes obligatorios (`window.SMWTouchControls`)** explicando:
     - Inyección automática por `GameSandboxController.php`.
     - Estándar obligatorio para todo nuevo minijuego: joystick híbrido transparente a la izquierda + botones circulares transparentes a la derecha superpuestos sobre el lienzo en móvil/tablet (sin barras inferiores opacas), ocultos en PC con botón toggle `🕹️`, y soporte de casos especiales justificados (como barra deslizante transparente en juegos de raqueta/pala).
     - API resumida de `SMWTouchControls.createOverlay(...)`, `setVisible()`, `setButtonState()`, `reset()`, `isTouchActive()` y `toggleTouchOverlay()`.
2. **`html/smw_core/games/templates/starter-minigame/index.html`:**
   - Dejar un comentario guía breve o ejemplo limpio de uso opcional de `window.SMWTouchControls` para que los futuros desarrolladores partan directamente del estándar.

---

### 6. ROBUSTEZ, EDGE CASES Y VERIFICACIÓN (QA OBLIGATORIO)

Antes de dar por finalizada la implementación, verifica sistemáticamente todos estos puntos:

1. **Multitouch real sin interferencias:** probar (con Pointer Events / simulación táctil y multitouch) mover el joystick izquierdo mientras se pulsan y sueltan botones derechos simultáneamente; soltar un dedo nunca debe cancelar el `pointerId` del otro.
2. **Cero entradas "pegadas":** al abrir pausa, completar fase, aparecer overlay de resultado, cambiar de orientación o dispararse `window.blur` / `visibilitychange`, `SMWTouchControls.reset()` limpia joystick y botones inmediatamente.
3. **Móvil Portrait y Landscape (normal y pantalla completa):**
   - Comprobar en resoluciones reales típicas (`360×740`, `390×844`, `740×360`, `844×390`, tablet `820×1180` y `1024×768`).
   - En los 6 juegos, ningún control debe quedar cortado por los bordes ni solapar el HUD superior, ni el minimapa de Kayak, ni los modales de inicio/pausa/resultado.
4. **PC / Escritorio limpio:**
   - En escritorio con ratón y teclado, los controles táctiles arrancan **ocultos** en los 6 juegos (el lienzo aprovecha el 100% del espacio).
   - Al pulsar `🕹️` en la barra superior, aparecen los controles transparentes sobre la imagen y responden correctamente incluso con ratón (Pointer Events) para facilitar pruebas y dispositivos 2-en-1; al volver a pulsar, se ocultan.
5. **Integridad de los 6 juegos y protocolo:**
   - Verificar que no haya errores en consola ni violaciones de CSP (`default-src 'none'`, `script-src 'unsafe-inline'`, `style-src 'unsafe-inline'`).
   - Verificar que `SMWGame.ready()`, `SMW_INIT`, `SMW_HOST_STATE`, `PHASE_FINISHED` y las validaciones PHP existentes siguen funcionando sin cambios.
   - En **Pin-Pon**, confirmar que el deslizamiento sobre la barra transparente y sobre el canvas permite alcanzar ambos extremos de la mesa con facilidad y que `⚡ GOLPE` / saque responde al instante.
   - En **Kayak**, confirmar que el minimapa sube a la esquina superior derecha en móvil táctil sin solapar `.kyk-top-bar`, vuelve abajo a la derecha en escritorio sin controles táctiles, y permite navegar las 4 cuevas y avistar delfines cómodamente.

---

### 7. ENTREGABLES ESPERADOS AL EJECUTAR ESTE PROMPT

1. **`html/smw_core/games/sdk/smw-touch-controls.js`** (módulo reutilizable completo: joystick híbrido transparente, botones transparentes en arco, glassmorphism retro 16-bit, háptico seguro, detector táctil + toggle PC).
2. **`html/smw_core/app/Controllers/GameSandboxController.php`** (inyección inline automática de `smw-touch-controls.js`).
3. **`html/assets/js/smw-game-host.js`**, **`html/smw_core/games/sdk/smw-game-sdk.js`** y **`html/sw.js`** (si se añade `touch_device` a `SMW_HOST_STATE`, con incremento de `CACHE_NAME`).
4. **Los 6 minijuegos actualizados:**
   - `html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html`
   - `html/smw_core/games/missions/tenerife-airport/salto-paracaidas.html`
   - `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html`
   - `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html`
   - `html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html`
   - `html/smw_core/games/missions/tenerife-kayak-los-gigantes/kayak-cuevas-delfines.html`
5. **Documentación y plantilla actualizadas:**
   - `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md`
   - `html/smw_core/games/templates/starter-minigame/index.html`
6. **Resumen final de pruebas y archivos modificados** listos para subir por SFTP a Arsys.
