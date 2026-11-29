# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MAPAS INMERSIVOS LIMPIOS (AEROPUERTO + HOTEL HARD ROCK)
## Simplificación visual del HUD común, integración del recuadro clásico de retos sobre el mapa y migración del Hotel Hard Rock a vista *full-bleed*

---

### 1. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5, MySQL 8, seguridad web y diseñador UX/UI retro 16 bits.

En iteraciones anteriores se implantó la base de mapas inmersivos *full-bleed* para etapas multi-fase (`_mission_map_chrome.php`, `mission_map_registry.php`, `smw-mission-map.js` y `body.smw-page-mission-map` en `smw-world.css`), pero quedan **tres ajustes visuales y estructurales clave** para que la experiencia sea totalmente limpia, coherente y uniforme en todas las etapas multi-fase de Tenerife:

1. **Limpiar el chrome común de los mapas inmersivos (`_mission_map_chrome.php`):**
   - **Eliminar el botón flotante independiente `← Tenerife` (`.smw-mission-hud-nav`) en vista normal:** el usuario ya dispone de `🗺️ Tenerife` permanentemente en la barra del menú superior (`views/components/header.php`). Mantener un botón extra arriba a la izquierda ensucia el mapa y compite visualmente con el cielo y el Teide. Solo debe mostrarse un enlace discreto `← Tenerife` **integrado dentro del propio recuadro flotante del mapa** cuando el menú superior esté oculto (es decir, en modo pantalla completa `is-fullscreen` o vista rotada 90° `is-rotated-landscape`).
   - **Recuperar el recuadro clásico de retos integrado dentro del mapa:** sustituir la barra horizontal larga con chips repetidos (`✈️ Vuelo ▶`, `🪂 Salto ▶`, `🏅 Retos 0/2`) por el **recuadro compacto clásico 16-bit de progreso y sello** que existía originalmente (`0/2 retos del aeropuerto` / `0/2 retos del resort`, porcentaje `0%`, barra de progreso 16-bit y pill del sello `🔒 / 🏅 Sello de ...`), integrado directamente como una placa flotante translúcida sobre el océano en la **esquina inferior derecha del mapa** (dejando 100% libres el cielo, el Teide, el sol sonriente, la isla y los nodos de juego, y equilibrando simétricamente el cartel de madera de la esquina inferior izquierda).
   - **Mantener acceso limpio al detalle bajo demanda:** integrar el botón `⛶` de pantalla completa (y `↺ Normal` cuando esté rotado) dentro de la cabecera del mismo recuadro, y permitir abrir el modal accesible de detalle de retos/puntuaciones/fragmentos/Ficha al pulsar la pill del sello o un botón discreto integrado en el recuadro (sin añadir bloques ni tarjetas externas).
2. **Migrar la Etapa 2 — Hotel Hard Rock Adeje (`hard_rock_map.php`) al mismo modo inmersivo limpio:**
   - Actualmente `hard_rock_map.php` todavía muestra tarjeta contenedora (`smw-card`), barra superior (`← Mapa de Isla de Tenerife`, `Ficha`, `⛶ Pantalla completa`), título y descripción (`Hotel Hard Rock (Adeje)`), marco con bordes (`.smw-hr-map-frame`), leyenda inferior y las 2 tarjetas grandes con scroll debajo del plano (`.smw-hr-quick-grid`).
   - Hay que **quitar el título, los marcos, la barra superior y todo lo que hay debajo del plano**, activar `'immersive' => true` en `mission_map_registry.php` y extender las capas de cielo/horizonte/océano de su SVG para que se muestre **análogo al mapa de Tenerife y al Aeropuerto**, usando el mismo chrome común `_mission_map_chrome.php` y el mismo controlador `smw-mission-map.js`.
3. **Mantener el Aeropuerto de Tenerife (`airport_map.php`) igual de limpio y sin regresiones:**
   - Hereda automáticamente el nuevo chrome simplificado: sin título visible, sin nada debajo del plano, sin caja `← Tenerife` arriba a la izquierda, con el recuadro clásico de retos (`X/2 retos del aeropuerto` + barra + sello `Sello de Llegada · Tenerife Sur`) integrado en la esquina inferior derecha sobre el mar y conservando intactos sus 2 nodos (`✈️`, `🪂`), 4 POIs y el *easter egg* de Padre e Hijo en la puerta de Llegadas (`"Bienvenid@, esperamos que te diviertas!"`).

Antes de crear o modificar cualquier archivo, lee y respeta íntegramente:

- `0_fase.md` (secciones **3.1**, **12.3.1**, **21.3** y **26**).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md`, `DEVELOPMENT.md` y `ARCHITECTURE.md`.
- `html/smw_core/views/components/header.php` (confirmación del acceso `🗺️ Tenerife` siempre visible en menú).
- `html/smw_core/views/missions/partials/mission_map_registry.php`.
- `html/smw_core/views/missions/partials/_mission_map_chrome.php`.
- `html/smw_core/views/missions/partials/airport_map.php`.
- `html/smw_core/views/missions/partials/hard_rock_map.php`.
- `html/assets/css/smw-world.css` (secciones `.smw-page-world-map`, `.smw-hr-*`, `.smw-ap-*` y `.smw-page-mission-map`).
- `html/assets/js/smw-mission-map.js` y `html/assets/js/smw-hard-rock-map.js`.
- **Imágenes de referencia:** `referencias/aeropuerto-tenerife-plano.jpg` y `referencias/hotel-hard-rock-plano.jpg`.

**No reconstruyas la infraestructura, ni los minijuegos, ni la base de datos.**

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys (hosting compartido convencional).
- **Tecnologías:** PHP 8.4 / 8.5 (`declare(strict_types=1);`), MySQL 8, Apache, HTML5, CSS3, JavaScript vanilla y SVG 2D autocontenido.
- **Despliegue:** SFTP (sin migraciones SQL; no se toca base de datos).
- **Restricciones estrictas:** Sin Composer, sin SSH, sin Cron, sin Node.js en producción, sin CDNs externos, sin fuentes remotas ni librerías externas.
- **Seguridad y privacidad:**
  - Escape HTML sistemático en PHP (`$e(...)`).
  - Prevención estricta de XSS en JS: usar únicamente `textContent` (nunca `innerHTML`) para POIs y diálogos.
  - Mantener intacta la privacidad del *easter egg* en `airport_map.php` (100% SVG pixel art, sin foto real ni nombres reales).

---

### 3. ESPECIFICACIÓN VISUAL Y FUNCIONAL DETALLADA

#### 3.1. Limpieza total del escenario (Aeropuerto, Hotel Hard Rock y futuras etapas multi-fase)

En toda etapa con `'immersive' => true` (ahora tanto `tenerife-aeropuerto` como `tenerife-hard-rock-adeje`):

- **Sin título visible ni descripciones:** mantener únicamente `<h1 class="smw-sr-only">` para lectores de pantalla. El nombre de la etapa ya forma parte de la propia ilustración del mapa (cartel de madera 16-bit en la esquina inferior izquierda).
- **Sin nada debajo del plano:** eliminar por completo leyendas inferiores (`.smw-map-legend`), bloques de tarjetas inferiores (`.smw-hr-quick-grid`), marcos/bordes (`.smw-hr-map-frame`), contenedores `.smw-card` y el `.smw-footer`. La pantalla es 100% mapa (`height: 100dvh; overflow: hidden;`, cero scroll).
- **Sin botones sueltos de retorno encima del mapa en vista normal:**
  - Eliminar por completo el bloque flotante superior izquierdo `.smw-mission-hud-nav` (`← Tenerife`). En vista normal el jugador vuelve al mapa de la isla con el botón `🗺️ Tenerife` del menú superior de la plataforma.
  - **Excepción automática de usabilidad en pantalla completa / modo rotado:** cuando el menú superior global se oculta (`body.smw-fullscreen-active` o `body.smw-map-rotated-active`), mostrar automáticamente un enlace compacto `← Tenerife` integrado dentro de la fila de controles del propio recuadro de retos para que el usuario siempre pueda salir hacia la isla con un toque.

#### 3.2. Recuadro clásico de retos integrado en el mapa (`_mission_map_chrome.php`)

Rediseñar el bloque `hud` de `_mission_map_chrome.php` para que muestre **un único recuadro compacto flotante 16-bit** (`.smw-mission-progress-hud`), fiel al diseño del recuadro clásico anterior pero integrado visualmente sobre el mapa:

1. **Ubicación limpia sobre el océano (esquina inferior derecha):**
   - `position: absolute; right: max(0.75rem, env(safe-area-inset-right)); bottom: max(0.75rem, env(safe-area-inset-bottom)); z-index: 20;`
   - **Por qué en la esquina inferior derecha:** tanto en `referencias/aeropuerto-tenerife-plano.jpg` como en `referencias/hotel-hard-rock-plano.jpg` (y como norma general de composición de islas isométricas), la esquina inferior derecha es mar abierto. Así se deja **100% despejado todo el cielo, el Pico del Teide, el sol sonriente, los edificios, la pista, las piscinas y todos los nodos de juego**, y se equilibra visualmente con el cartel de madera 16-bit de la esquina inferior izquierda.
   - Estética 16-bit translúcida coherente con el universo: fondo `rgba(11, 15, 31, 0.86)`, `backdrop-filter: blur(6px)`, borde `2px solid #3b4b80`, `border-radius: 10px`, sombra retro `0 4px 0 rgba(9, 13, 26, 0.85)`, ancho compacto (`width: min(295px, calc(100vw - 1.5rem))`, adaptándose todavía más compacto en móvil horizontal).
2. **Contenido exacto del recuadro (idéntico en claridad al anterior, sin sobrecarga):**
   - **Fila superior (título de avance + porcentaje + controles integrados):**
     - Texto de estado real desde MySQL (configurable por etapa vía `$missionMapMeta['progress_noun']`, ej. `'retos del aeropuerto'` / `'retos del resort'`):
       - Si todas las fases están completadas: **`¡2/2 retos superados!`**
       - Si faltan fases: **`0/2 retos del aeropuerto`** / **`0/2 retos del resort`**
     - Porcentaje destacado en dorado: **`0%` / `50%` / `100%`**.
     - Controles compactos pegados a la derecha de esa misma fila (o en una micro-barra integrada del recuadro):
       - Enlace **`← Tenerife`** (con clase `.smw-hud-back-fullscreen`, **oculto por defecto en vista normal** y visible automáticamente solo en `.is-fullscreen` y `.is-rotated-landscape` cuando se esconde el menú superior).
       - Botón **`⛶`** de pantalla completa (cambia a `✕` cuando está activa, `aria-pressed`, `title`).
       - Botón **`↺`** (`hidden` por defecto, visible solo en modo rotado 90°).
   - **Fila central (barra de progreso 16-bit):**
     - `.smw-progress-track` con `.smw-progress-fill` (`role="progressbar"`, `aria-valuenow`, degradado verde-dorado).
   - **Fila inferior (pill del sello interactiva):**
     - Muestra el sello real de la etapa con el mismo aspecto que antes:
       - Pendiente: **`🔒 Sello de Llegada · Tenerife Sur`** / **`🔒 Sello del Resort · Hard Rock Adeje`**
       - Conseguido: **`🏅 Sello de Llegada · Tenerife Sur`** / **`🏅 Sello del Resort · Hard Rock Adeje`** (en estilo `smw-pill-ok`).
     - Esta pill (convertida en `<button type="button" id="smw-mission-challenges-open-btn">` con `aria-haspopup="dialog"` y un sutil indicador `ⓘ` o `▾` al hacer hover) abre el **modal accesible de Retos y Sello** (`#smw-mission-challenges-modal`) para quien quiera consultar descripciones completas, mejores puntuaciones `/100`, fragmentos (`AER-1V4`/`AER-6P9` o `HRK-3P1`/`HRK-8S5`) o abrir la `Ficha` de la misión, **sin añadir ningún botón extra ni chips duplicados en el mapa**.
3. **Diálogo flotante de POIs y Easter Egg (`#smw-mission-poi-panel`):**
   - Para que nunca colisione con el recuadro de retos (inferior derecha) ni con el cartel de madera (inferior izquierda), posicionar `#smw-mission-poi-panel` centrado en la **parte superior** (`top: max(0.75rem, env(safe-area-inset-top)); left: 50%; transform: translateX(-50%);`) como un cuadro de diálogo retro 16-bit discreto, flotante y cerrable con `✕` o `Escape`.
4. **Compactación en móvil horizontal (`@media (max-height: 540px)` y `.is-rotated-landscape`):**
   - Reducir ligeramente paddings, tipografía y ancho del recuadro de retos inferior derecho (ej. `max-width: 240px`, padding compacto) para que jamás invada los nodos del plano incluso en pantallas de teléfono de 360–400 px de alto en horizontal.

#### 3.3. Migración completa del Hotel Hard Rock Adeje (`hard_rock_map.php`) a mapa inmersivo *full-bleed*

1. **Activar modo inmersivo en `html/smw_core/views/missions/partials/mission_map_registry.php`:**
   - Cambiar `'immersive' => true` en `$hardRockConfig` (`tenerife-hard-rock-adeje` / `tenerife-hard-rock`).
2. **Refactorizar `html/smw_core/views/missions/partials/hard_rock_map.php`:**
   - Sustituir `<section id="smw-hardrock-stage" class="smw-card smw-hr-stage">` y todo su markup externo (`.smw-hr-topbar`, `.smw-hr-header`, `.smw-hr-map-frame`, `#smw-hr-poi-panel`, `.smw-map-legend`, `.smw-hr-quick-grid`) por la estructura estándar común:
     - Definir `$missionMapMeta` (`default_name => 'Hotel Hard Rock (Adeje)'`, `default_code => 'TFN-02'`, `default_zone => 'Costa Adeje'`, `icon => '🎸'`, `default_poi_icon => '🌴'`, `progress_noun => 'retos del resort'`).
     - Envolver el `<svg>` en `<section id="smw-mission-stage" class="smw-mission-stage smw-hr-stage" data-smw-mission-map="1" ...>` invocando `_mission_map_chrome.php` con `$chromePart = 'hud'` antes de `.smw-mission-canvas` y `$chromePart = 'overlays'` después.
     - Cargar `/assets/js/smw-mission-map.js` al final (en lugar de `smw-hard-rock-map.js`).
   - **Adaptar el SVG del Hotel Hard Rock a *full-bleed* sin cortes (fiel a `referencias/hotel-hard-rock-plano.jpg`):**
     - Aplicar `class="smw-mission-svg smw-hr-svg"` (`viewBox="0 0 1000 620"`, `preserveAspectRatio="xMidYMid meet"`).
     - Cambiar `hrSkyGrad` (`y1="0" y2="146"`) y `hrOceanGrad` (`y1="146" y2="620"`) a `gradientUnits="userSpaceOnUse"`.
     - Extender las capas de fondo más allá del `viewBox` (exactamente igual que en `airport_map.php`):
       - Cielo `hrSkyGrad`: `x="-1400" y="-900" width="3800" height="1046"`.
       - Tramado `hrSkyDither`: `x="-1400" y="72" width="3800" height="74"`.
       - Línea de horizonte: `x="-1400" y="142" width="3800" height="4"`.
       - Océano `hrOceanGrad` y patrón `hrOceanWaves`: `x="-1400" y="146" width="3800" height="1600"`.
     - Añadir espuma sutil bajo los postes del cartel de madera de la esquina inferior izquierda (como en `airport_map.php`) para que se vea limpio en pantallas 4:3 más altas.
     - Actualizar las clases de los 4 POIs (`Escenario Rock`, `Azotea Torre Nirvana`, `Torre Oasis`, `Puente y Muelle`) a `smw-map-poi smw-hr-poi` apuntando a `#smw-mission-poi-panel`, y las de los 2 nodos de juego (`ping-pong` `🏓` y `snorkel` `🤿`) a `smw-mission-game-node smw-hr-game-node`.
     - Mantener intactas todas las animaciones CSS (`.smw-hr-cloud`, `.smw-hr-wave`, `.smw-hr-buoy`, `.smw-hr-sparkle`, gorro merengue flotante, pulso de nodos y `prefers-reduced-motion`).
3. **Ajuste en `airport_map.php`:**
   - Añadir `'progress_noun' => 'retos del aeropuerto'` en `$missionMapMeta`.
   - Comprobar visualmente que en `airport_map.php` el recuadro de retos en la esquina inferior derecha sobre el mar no tape el muelle/faro ni los nodos `✈️` y `🪂` (el muelle termina sobre `x≈790, y≈515`, y en el viewport real el recuadro compacto inferior derecho queda sobre el océano abierto; ajustar el ancho/margen en CSS si hace falta en resoluciones pequeñas).
4. **Limpieza de `smw-mission-map.js` y CSS:**
   - Verificar que `smw-mission-map.js` siga funcionando limpio tras eliminar los chips de retos del HUD (el script no debe fallar si no existen `[data-hud-phase-code]`, y debe seguir gestionando el modal de retos/sello, el diálogo flotante de POIs/easter egg con `textContent`, pantalla completa nativa + fallback CSS y el bloqueo/rotación horizontal 90° en móvil/tablet).
   - Limpiar en `smw-world.css` los estilos obsoletos de `.smw-mission-hud-nav` y `.smw-hud-challenges` que ya no se usen, manteniendo las animaciones `.smw-hr-*` y `.smw-ap-*` necesarias para ambos SVGs.
   - Si `html/assets/js/smw-hard-rock-map.js` y `html/assets/js/smw-airport-map.js` quedan completamente sin uso tras migrar ambos mapas a `smw-mission-map.js`, retirarlos limpiamente (y documentar su retirada en la guía SFTP).

---

### 4. ALCANCE EXCLUIDO

En esta tarea **NO** modifiques:

- Ningún minijuego (`vuelo-avioneta.html`, `salto-paracaidas.html`, `ping-pong.html`, `snorkel.html`).
- El mapa principal de Tenerife (`views/world/map.php`, `smw-world-map.js`) ni sus estilos `body.smw-page-world-map`.
- El menú superior global (`views/components/header.php`) ni el footer global en el resto de páginas.
- La lógica de negocio (`WorldService.php`, `GameChallengeRegistry.php`, `GameSandboxController.php`) ni la base de datos MySQL.

---

### 5. INSPECCIÓN PREVIA OBLIGATORIA Y FORMA DE TRABAJO

Antes de editar o crear archivos:

1. Inspecciona todos los archivos listados en la sección 1 y ambas imágenes de referencia (`referencias/aeropuerto-tenerife-plano.jpg` y `referencias/hotel-hard-rock-plano.jpg`).
2. Presenta brevemente:
   - Resumen de la inspección.
   - Lista exacta de archivos a modificar y archivos obsoletos a retirar.
   - Confirmación de que no se requieren cambios SQL ni modificaciones en minijuegos ni en el mapa de Tenerife.
3. Implementa los cambios de forma limpia, modular, segura y 100% consistente entre Aeropuerto y Hotel Hard Rock.

---

### 6. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN

La tarea se considerará completa cuando:

- [ ] Tanto **Aeropuerto de Tenerife** (`/worlds/tenerife/missions/tenerife-aeropuerto/play`) como **Hotel Hard Rock Adeje** (`/worlds/tenerife/missions/tenerife-hard-rock-adeje/play`) se muestren como mapas visuales inmersivos *full-bleed* sin marcos, sin título visible encima, sin barra superior redundante y sin nada debajo del plano (sin leyenda, sin tarjetas con scroll y sin footer).
- [ ] En vista normal **no** aparezca ningún botón flotante suelto de `← Tenerife` sobre el mapa (se utiliza `🗺️ Tenerife` del menú superior); al activar pantalla completa (`⛶`) o modo rotado 90° (cuando el menú superior se oculta), aparezca automáticamente un enlace compacto `← Tenerife` integrado en el recuadro del mapa.
- [ ] El **recuadro clásico de retos** (`X/2 retos del aeropuerto` / `X/2 retos del resort`, `%`, barra de progreso 16-bit y pill del sello `🔒 / 🏅`) aparezca **integrado de forma limpia sobre el océano en la esquina inferior derecha** junto al botón `⛶`, sin tapar el Teide, el sol, las torres, la pista, las piscinas, los nodos de juego ni el cartel de madera.
- [ ] Al pulsar la pill del sello en el recuadro integrado, se abra el **modal accesible de Retos y Sello** (con mejores puntuaciones, fragmentos, botones de juego/repetición y acceso a `Ficha`), cerrándose con `✕`, clic exterior o `Escape`.
- [ ] Los 2 nodos jugables y los 4 POIs de **ambos mapas**, más el **easter egg secreto** de Padre e Hijo en el Aeropuerto (`"Bienvenid@, esperamos que te diviertas!"`), funcionen correctamente mostrando sus mensajes en el **diálogo flotante superior** sin solaparse con el recuadro de retos inferior derecho y usando `textContent`.
- [ ] El modo pantalla completa (`⛶`) y la orientación horizontal / rotación 90° en móvil y tablet funcionen por igual en ambos mapas y queden estandarizados en `_mission_map_chrome.php` y `smw-mission-map.js` para cualquier etapa multi-fase futura.
- [ ] La sintaxis PHP (`php -l`) y JS esté verificada, sin regresiones en `/worlds/tenerife` ni en los minijuegos ni en los botones de retorno (`← Plano del aeropuerto` / `← Plano del hotel`).
- [ ] Se entreguen instrucciones claras de subida por SFTP indicando todos los archivos modificados y los retirados, diferenciando lo verificado localmente de lo pendiente de comprobar en producción.
