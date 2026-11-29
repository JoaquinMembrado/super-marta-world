# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MAPA INMERSIVO DE ETAPA MULTI-FASE
## Rediseño visual full-bleed del Aeropuerto de Tenerife (Etapa 1) y arquitectura común para etapas con más de una fase

---

### 1. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5, MySQL 8, seguridad web y diseñador UX/UI retro 16 bits.

Actualmente, el plano de la **Etapa 1 — Aeropuerto de Tenerife** (`slug = 'tenerife-aeropuerto'`, código `TFN-01`, módulo `tenerife-airport`) en `html/smw_core/views/missions/partials/airport_map.php` se renderiza encapsulado dentro de una tarjeta (`smw-card`), con barra superior tradicional, cabecera de textos largos, marco con bordes y sombra (`.smw-hr-map-frame`), leyenda inferior fija y un grid de tarjetas debajo que obliga a hacer scroll.

Por contraste, el **mapa de la Isla de Tenerife** (`html/smw_core/views/world/map.php` con `body.smw-page-world-map`) ofrece una experiencia **100% visual, sin marcos ni textos extensos, a pantalla completa continua (*full-bleed*)**, con un HUD compacto flotante y soporte de orientación horizontal en móvil/tablet.

El objetivo de esta tarea es doble:

1. **Rediseñar el acceso visual de la Etapa 1 (Aeropuerto de Tenerife)** para quitar marcos, cajas y bloques de texto, convirtiéndolo en un **mapa visual inmersivo *full-bleed* análogo al plano de Tenerife y al modo pantalla completa**, con el **resumen de los retos y el avance de la etapa integrado** directamente en un HUD flotante sobre el mapa.
2. **Establecer la arquitectura común y reutilizable de «Mapa Inmersivo de Etapa Multi-Fase»** (registro compartido, parciales comunes de HUD/modal/orientación, estilos `body.smw-page-mission-map` y controlador JS genérico `smw-mission-map.js`), de forma que **toda futura etapa con más de una fase** herede este patrón visual sin duplicar código ni romper las misiones existentes.

Antes de crear o modificar cualquier archivo, lee y respeta íntegramente:

- `0_fase.md` (en especial las secciones **3.1**, **12.3.1**, **21.3** y **26** sobre el estándar obligatorio de mapas visuales inmersivos multi-fase).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md`, `html/smw_core/docs/DEVELOPMENT.md` y `html/smw_core/docs/ARCHITECTURE.md`.
- `html/smw_core/app/Controllers/WorldController.php` (cómo `showWorld()` activa `bodyClass => 'smw-page-world-map'` y cómo `playMission()` despacha las vistas de misión).
- `html/smw_core/views/layouts/main.php` (uso de `$bodyClass`, header y footer).
- `html/smw_core/views/world/map.php` y `html/assets/js/smw-world-map.js` (referencia directa del diseño *full-bleed*, HUD flotante, modal accesible, pantalla completa y bloqueo/rotación horizontal en móvil/tablet).
- `html/smw_core/views/missions/play.php`.
- `html/smw_core/views/missions/partials/airport_map.php` y `html/assets/js/smw-airport-map.js`.
- `html/assets/css/smw-world.css` (secciones de `body.smw-page-world-map`, `.smw-hr-*` y `.smw-ap-*`).
- **Imagen de referencia del plano:** `referencias/aeropuerto-tenerife-plano.jpg`.

**No reconstruyas la infraestructura, ni los minijuegos, ni la base de datos.** Debes integrarte limpiamente sobre el núcleo existente.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys (hosting compartido convencional).
- **Tecnologías:** PHP 8.4 / 8.5 (`declare(strict_types=1);`), MySQL 8, Apache, HTML5, CSS3, JavaScript vanilla y SVG 2D autocontenido.
- **Despliegue:** SFTP (sin migraciones SQL; no requiere cambios en base de datos).
- **Restricciones estrictas:** Sin Composer, sin SSH, sin Cron, sin Node.js en producción, sin CDNs externos, sin fuentes remotas ni librerías externas.
- **Aislamiento, seguridad y privacidad:**
  - Ningún archivo de `html/smw_core/` debe exponerse directamente por HTTP.
  - Escape HTML sistemático en PHP (`$e(...)` con `ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`).
  - Prevención estricta de XSS en JS: insertar textos de POIs, diálogos y estados exclusivamente mediante `textContent` (nunca `innerHTML`).
  - Mantener intacta la privacidad del *easter egg* de Llegadas (100% SVG pixel art original, sin fotografías reales ni nombres reales).

---

### 3. QUÉ SE ELIMINA Y QUÉ SE TRANSFORMA EN LA ETAPA 1 (AEROPUERTO DE TENERIFE)

#### 3.1. Elementos que DEBEN eliminarse de la vista del aeropuerto

Al acceder a `/worlds/tenerife/missions/tenerife-aeropuerto/play` (sin `?phase=`):

- **Sin tarjeta contenedora exterior:** eliminar `<section class="smw-card smw-hr-stage ...">` y los límites de ancho/padding de `.smw-main.smw-container`.
- **Sin cabecera de texto ni descripciones largas:** eliminar `.smw-hr-topbar`, `<header class="smw-hr-header">` (kicker, título H1 en bloque, párrafo `short_description` y caja externa `.smw-hr-progress-box`). El escenario visual habla por sí mismo (apoyado en el cartel de madera 16-bit `AEROPUERTO DE TENERIFE · TFN-01 · SUR` del propio SVG y en un `<h1 class="smw-sr-only">` solo para lectores de pantalla).
- **Sin marco de mapa ni bordes:** eliminar `.smw-hr-map-frame` con su `border: 4px solid`, `border-radius`, `box-shadow` y relleno interior.
- **Sin leyenda inferior fija:** eliminar `.smw-map-legend` / `.smw-hr-legend`.
- **Sin tarjetas de respaldo debajo del mapa:** eliminar `.smw-hr-quick-grid` (el acceso rápido táctil y el resumen de los retos pasan a vivir integrados en el HUD flotante y, en detalle completo, en el modal accesible de retos).
- **Sin capa de cielo genérica ni footer en esta pantalla:** ocultar `.smw-sky-layer` y `.smw-footer` cuando `body.smw-page-mission-map` está activo, exactamente igual que hace `body.smw-page-world-map` en el mapa de Tenerife.

#### 3.2. Presentación visual *full-bleed* análoga al plano de Tenerife y pantalla completa

1. **Ocupación total del viewport desde la entrada:**
   - Al entrar en la etapa, el escenario `<section id="smw-mission-stage" class="smw-mission-stage smw-ap-stage" data-smw-mission-map="1">` ocupa el 100% del espacio disponible (`height: 100dvh`, `overflow: hidden`, sin scroll vertical ni horizontal), con el header global compacto arriba exactamente igual que en `/worlds/tenerife` (y ocultando el header global al pulsar `⛶` pantalla completa o al activar el modo rotado 90° en móvil).
2. **Continuidad visual sin franjas ni cortes (cielo + horizonte + océano de borde a borde):**
   - Mantener intacta la ilustración 16-bit fiel a `referencias/aeropuerto-tenerife-plano.jpg` ya creada en `airport_map.php`: Pico del Teide nevado con mar de nubes, nubes derivando, sol sonriente, terminal de Llegadas, torre de control con radar animado, hangar, pista `08` con luces secuenciales y avioneta, manga de viento, cala con faro y muelle, diana de salto, aros dorados, paracaídas, cartel de madera `AEROPUERTO DE TENERIFE · TFN-01 · SUR`, los **2 nodos interactivos** (`✈️ Vuelo · Avioneta` y `🪂 Salto · Paracaídas`), los **4 POIs clicables** y el **easter egg secreto de Padre e Hijo** en la puerta de Llegadas (mostrando exactamente `"Bienvenid@, esperamos que te diviertas!"`).
   - **Técnica obligatoria de extensión *full-bleed* del SVG:**
     - En `airport_map.php`, el escenario tiene horizonte dividido en `y = 148` (cielo arriba, Atlántico abajo). Para que el mapa se vea completamente inmersivo en cualquier relación de aspecto (pantallas ultrawide 21:9, 16:9, 4:3, tablets y móviles horizontales) **sin barras negras, sin marcos ni costuras verticales**, aplicar `overflow: visible` al `<svg>` dentro de un `.smw-mission-stage` con `overflow: hidden`, y extender las capas de fondo del SVG más allá del `viewBox="0 0 1000 620"` (por ejemplo, `x="-1400" width="3800"`, cielo desde `y="-900"` hasta `y="148"`, tramado `apSkyDither` y línea de horizonte de `-1400` a `2400`, y océano `apOceanGrad` + olas `apOceanWaves` de `y="148"` hasta `height="1600"`).
     - Mantener `preserveAspectRatio="xMidYMid meet"` para que toda la isla-aeródromo, el cartel, el Teide, el sol y los nodos queden siempre íntegramente visibles y centrados dentro del viewport sin recortarse jamás.
     - Configurar además un degradado de respaldo en `.smw-mission-stage` acorde con la paleta cielo/océano del aeropuerto.

#### 3.3. Resumen de retos con el avance integrado sobre el mapa (HUD flotante 16-bit)

El diseño del HUD debe seguir la misma limpieza, translucidez y estética 16-bit de `.smw-world-hud` en `views/world/map.php`, evitando tapar el Teide, el sol, los 2 nodos de juego ni el cartel de madera inferior izquierdo:

1. **Ancla flotante superior izquierda (regreso rápido al mundo):**
   - Contenedor flotante compacto (`.smw-mission-hud-nav`, translucidez oscura 16-bit `rgba(17, 22, 43, 0.82)` con `backdrop-filter: blur(6px)` y borde `#3b4b80`) con el botón directo **`← Tenerife`** (enlace a `/worlds/tenerife`, con `aria-label="Volver al mapa de Isla de Tenerife"`).
2. **HUD flotante principal integrado (zona superior derecha o dock superior equilibrado, `.smw-mission-hud`):**
   - **A. Progreso global de la etapa (análogo a `.smw-hud-progress` de Tenerife):**
     - Contador real de retos completados (`0/2`, `1/2`, `2/2`) + porcentaje (`0%`, `50%`, `100%`).
     - Barra de progreso compacta 16-bit (`role="progressbar"`, relleno verde-dorado).
     - Indicador del sello de la etapa (`🏅` si obtenido / `🔒` si pendiente, con `title` y `aria-label` indicando `Sello de Llegada · Tenerife Sur`).
   - **B. Resumen interactivo de los retos integrado en el HUD (`.smw-hud-challenges`):**
     - Lista compacta horizontal de chips interactivos (uno por cada fase activa real desde MySQL):
       - En Aeropuerto: **`✈️ Vuelo`** y **`🪂 Salto`**.
     - Cada chip es un `<a href="/worlds/tenerife/missions/tenerife-aeropuerto/play?phase=...">` que muestra de un vistazo:
       - Icono de fase (`✈️` / `🪂`).
       - Nombre corto (`Vuelo` / `Salto`).
       - Estado visual codificado por borde y marcador compacto:
         - `available`: borde dorado `#f7c948` + indicador `▶` o punto dorado.
         - `in_progress`: borde celeste `#38bdf8` + indicador `◐`.
         - `completed`: borde verde `#4ade80` + check `✓` (y mejor puntuación compacta opcional en escritorio, p. ej. `95`).
     - **Sincronización bidireccional:** al pasar el ratón o enfocar con teclado un chip del HUD, se resalta visualmente (`is-highlighted`) su nodo correspondiente en el SVG, y viceversa.
     - En viewports muy bajos o estrechos (móvil horizontal `< 540px` de altura o modo rotado), los chips se compactan elegantemente (icono + estado + etiqueta corta concisa) para ocupar mínimo espacio y no estorbar el mapa.
   - **C. Controles compactos del mapa (análogos a `.smw-hud-actions` de Tenerife):**
     - **Botón `🏅 Retos`** (o `📋 Retos` con badge `X/Y`, análogo a `🏅 Sellos` de `world/map.php`): abre el **modal accesible de Retos y Sello** de la etapa.
     - **Botón `⛶`** (pantalla completa, cambia a `✕` cuando está activa, con `aria-pressed` y `title`).
     - **Botón `↺ Normal`** (`hidden` por defecto, visible solo cuando está activo el respaldo rotado 90° en móvil).

#### 3.4. Modal accesible de «Retos y Sello» (detalle bajo demanda, análogo al modal de Sellos de Tenerife)

Al pulsar el botón `🏅 Retos` del HUD se abre un modal retro 16-bit (`#smw-mission-challenges-modal`, mismo lenguaje visual y accesibilidad que `#smw-stamps-modal` en `world/map.php`):

- **Cabecera:** Título de la etapa (`✈️ Aeropuerto de Tenerife`), insignia `TFN-01 · Sur · Llegada`, pill de avance (`X / Y retos completados`), enlace discreto `Ficha` (`/worlds/tenerife/missions/tenerife-aeropuerto`) y botón cerrar `✕`.
- **Cuerpo:**
  - Tarjetas compactas de cada fase real de la etapa con nombre completo, descripción corta, estado (`Disponible` / `En curso` / `Completada`), mejor puntuación (`🏆 X/100` si existe), fragmento (`★ AER-1V4` / `★ AER-6P9` o pendiente) y botón de acción directo (`▶ Jugar Vuelo`, `▶ Continuar ...`, `↻ Repetir ...`).
  - Bloque del sello de recompensa (`STAMP-TFN-AIRPORT` — *Sello de Llegada · Tenerife Sur*) indicando si está conseguido (`✓ Tuyo`) o pendiente (`Completa los 2 retos para desbloquearlo`).
- Cierre mediante botón `✕`, clic en el fondo oscuro o tecla `Escape`, restaurando el foco al botón que lo abrió.

#### 3.5. Cuadro de diálogo flotante de POIs y Easter Egg

- Transformar `#smw-mission-poi-panel` en un **cuadro de diálogo retro 16-bit flotante sobre el mapa** (posicionado `position: absolute` en la parte inferior centrada con margen seguro `env(safe-area-inset-bottom)`, ancho máximo `min(540px, calc(100% - 1.5rem))`, fondo oscuro translúcido `#0b0f1f`, borde dorado `#f7c948` y sombra 16-bit).
- Permanece `hidden` hasta que el jugador pulsa uno de los 4 POIs (`📡 Torre de Control`, `🧳 Terminal`, `🛩️ Hangar`, `🌋 Mirador`) o el **easter egg secreto de Padre e Hijo** en la puerta de Llegadas (`👋 Llegadas · Comité de Bienvenida` → `"Bienvenid@, esperamos que te diviertas!"`).
- No desplaza ni redimensiona el SVG al abrirse/cerrarse.

#### 3.6. Orientación horizontal y pantalla completa en móvil/tablet (paridad con Tenerife)

- Incluir el mismo comportamiento probado de `world/map.php` + `smw-world-map.js`:
  - Detección de móvil/tablet táctil en orientación vertical → muestra el overlay `#smw-orientation-overlay` invitando a girar el dispositivo en horizontal para explorar el plano de la etapa en grande.
  - Botón `⛶ Pantalla completa horizontal` (intenta Fullscreen API + `screen.orientation.lock('landscape')` con fallback CSS viewport fijo).
  - Enlace de respaldo `Tengo el giro bloqueado: ver mapa rotado` (`is-rotated-landscape` 90°, ocultando el header global y mostrando `↺ Normal` en el HUD).
  - Al girar físicamente el dispositivo a horizontal, el modo rotado se desactiva automáticamente.

---

### 4. ARQUITECTURA COMÚN Y REUTILIZABLE PARA TODAS LAS ETAPAS MULTI-FASE

Esta implementación debe sentar la base común exigida por `0_fase.md` (sección 12.3.1) y `GAME_INTEGRATION_PROTOCOL.md` (sección 6) para que **cualquier nueva etapa con más de una fase** se construya en pocos pasos y con comportamiento idéntico:

1. **Registro centralizado de mapas de etapa (`html/smw_core/views/missions/partials/mission_map_registry.php` o configuración compartida):**
   - Devuelve una tabla declarativa por `mission_slug` / `game_module` con:
     - `partial`: ruta al parcial de la etapa (ej. `airport_map.php`, `hard_rock_map.php`).
     - `immersive`: booleano (`true` para etapas con mapa *full-bleed* sin marcos como `tenerife-aeropuerto`; `false` por ahora para `tenerife-hard-rock-adeje` para no alterar Hard Rock fuera del alcance de esta tarea, quedando listo para cambiar a `true` cuando se migre).
     - `page_title_prefix`: ej. `'Plano del aeropuerto: '`, `'Plano del hotel: '`.
     - `back_label`: ej. `'← Plano del aeropuerto'`.
     - `celebration_label`: ej. `'← Volver al plano del aeropuerto'`.
   - Tanto `WorldController::playMission()` como `views/missions/play.php` consumen este mismo registro (eliminando duplicación de arrays de slugs/etiquetas entre controlador y vista).
   - Cuando `$selectedPhase === null` y la etapa registrada tiene `'immersive' => true`, `WorldController::playMission()` pasa `'bodyClass' => 'smw-page-mission-map'` a `renderPage(...)`.

2. **Parcial reutilizable de interfaz de mapa de etapa (`html/smw_core/views/missions/partials/_mission_map_chrome.php` o dos parciales ligeros `hud` + `overlays`):**
   - Encapsula el markup estándar común a toda etapa multi-fase inmersiva:
     - `<h1 class="smw-sr-only">` accesible.
     - Ancla flotante superior izquierda (`← Mapa de <Mundo>`).
     - HUD flotante integrado (progreso `X/Y` + `%` + barra + icono sello + chips interactivos de retos generados dinámicamente a partir de `$phases` y `$mapNodesConfig` + botón modal `🏅 Retos` + `⛶` + `↺ Normal`).
     - Cuadro de diálogo flotante de POIs/easter eggs (`#smw-mission-poi-panel`).
     - Modal accesible de Retos y Sello (`#smw-mission-challenges-modal`).
     - Overlay de orientación horizontal móvil/tablet (`#smw-orientation-overlay`).
   - Cada parcial específico de etapa (en este caso `airport_map.php`) solo define su configuración (`$mapNodesConfig`, `$airportPois`, metadatos de escena) y su ilustración `<svg>`, delegando todo el chrome interactivo al componente común.

3. **Controlador JavaScript compartido (`html/assets/js/smw-mission-map.js`):**
   - Script vanilla JS autocontenido (sin dependencias), activado sobre `[data-smw-mission-map="1"]`, reutilizable por cualquier futura etapa multi-fase:
     - Gestión de pantalla completa (Fullscreen API + respaldo CSS viewport fijo + `screen.orientation.lock/unlock`).
     - Detección móvil/tablet vertical + overlay de orientación + respaldo CSS rotado 90° (alineado con `smw-world-map.js`).
     - Apertura/cierre accesible del modal de Retos y Sello (clic fuera, `Escape`, restauración de foco).
     - Apertura/cierre del diálogo flotante de POIs y *easter eggs* (buscando `.smw-map-poi, .smw-map-easter-egg` o clases compatibles, escribiendo estrictamente con `textContent`).
     - Sincronización bidireccional `is-highlighted` entre los chips del HUD (`[data-hud-phase-code]`) y los nodos del SVG (`[data-phase-code]`).
   - En `airport_map.php` cargar `/assets/js/smw-mission-map.js` en lugar de `smw-airport-map.js` (eliminar o dejar sin uso `smw-airport-map.js` indicando claramente en la guía SFTP si se retira del servidor).

4. **Estilos compartidos en `html/assets/css/smw-world.css`:**
   - Añadir la sección modular para `body.smw-page-mission-map` compartiendo la misma base *full-bleed* de `body.smw-page-world-map` (`100dvh`, `overflow: hidden`, ocultación de `.smw-sky-layer` y `.smw-footer`, compactación del header en `@media (max-height: 540px)`, ocultación del header en pantalla completa/rotación, modal y overlay de orientación).
   - Estilos limpios para `.smw-mission-stage`, `.smw-mission-canvas`, `.smw-mission-svg` (`overflow: visible`), `.smw-mission-hud-nav`, `.smw-mission-hud`, `.smw-hud-challenges`, `.smw-hud-challenge-chip` (estados `available`, `in_progress`, `completed`, `is-highlighted`), `.smw-mission-poi-panel` flotante y media queries responsive (`<= 900px`, `<= 640px`, `max-height: 540px`, modo rotado y `prefers-reduced-motion: reduce`).
   - **Sin tocar ni romper** los estilos existentes de `body.smw-page-world-map` (mapa de Tenerife) ni de `.smw-hr-*` (Hotel Hard Rock).

---

### 5. ALCANCE EXCLUIDO

En esta tarea **NO** modifiques:

- Los minijuegos `html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html` ni `salto-paracaidas.html`.
- `html/smw_core/views/missions/partials/hard_rock_map.php` ni `html/assets/js/smw-hard-rock-map.js` (se conservan intactos y funcionando sin regresiones; su migración al patrón inmersivo común quedará preparada para una iteración dedicada).
- `html/smw_core/views/world/map.php` ni `html/assets/js/smw-world-map.js` (salvo que necesites compartir selectores CSS sin alterar su comportamiento visual).
- La lógica de negocio en `WorldService.php`, `GameChallengeRegistry.php`, `GameSandboxController.php`, ni la base de datos MySQL.

---

### 6. INSPECCIÓN PREVIA OBLIGATORIA Y FORMA DE TRABAJO

Antes de editar o crear archivos:

1. Inspecciona todos los archivos listados en la sección 1 y `referencias/aeropuerto-tenerife-plano.jpg`.
2. Presenta brevemente:
   - Resumen de la inspección y verificación de cómo `world/map.php` implementa el modo *full-bleed* y la orientación horizontal.
   - Lista exacta de archivos a crear, modificar o retirar.
   - Confirmación de que no se requieren cambios SQL ni modificaciones en minijuegos ni en el plano del Hotel Hard Rock.
3. Implementa los cambios de forma limpia, modular, accesible y fiel a la estética 16 bits de Super Marta World.

---

### 7. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN

La tarea se considerará completa cuando:

- [ ] Al entrar en `/worlds/tenerife/missions/tenerife-aeropuerto/play` (sin `?phase=`), el **Aeropuerto de Tenerife** se muestre como un **mapa visual inmersivo *full-bleed*** análogo al mapa de Tenerife y al modo pantalla completa: sin tarjetas contenedoras, sin marcos/bordes exteriores, sin cabecera textual larga, sin leyenda fija inferior, sin tarjetas con scroll debajo y sin footer.
- [ ] El cielo, el horizonte y el Atlántico del SVG se extiendan sin cortes de borde a borde en cualquier proporción de pantalla (escritorio ancho, portátil, tablet y móvil horizontal), manteniendo la isla-aeródromo fiel a `referencias/aeropuerto-tenerife-plano.jpg` íntegramente visible y centrada.
- [ ] El **resumen de los retos y el avance de la etapa** (`0/2`, `1/2`, `2/2`, `%`, estado del sello `STAMP-TFN-AIRPORT` y chips clicables `✈️ Vuelo` / `🪂 Salto` sincronizados con los nodos del mapa) aparezcan integrados en un HUD flotante compacto sobre el mapa sin tapar el Teide, el sol, los nodos ni el cartel de madera.
- [ ] El botón `🏅 Retos` del HUD abra un **modal accesible retro 16-bit** con el detalle completo de las fases (descripciones, mejores puntuaciones, fragmentos `AER-1V4` / `AER-6P9`, botones de juego/repetición, sello y acceso a `Ficha`), cerrándose con `✕`, clic exterior o `Escape`.
- [ ] Los **2 nodos principales** (`✈️` y `🪂`), los **4 POIs decorativos** y el **easter egg secreto** de Padre e Hijo en la puerta de Llegadas (`"Bienvenid@, esperamos que te diviertas!"`) sigan funcionando exactamente igual, mostrando sus mensajes en un **diálogo flotante** sobre el mapa sin deformar el plano y utilizando `textContent`.
- [ ] El modo **pantalla completa (`⛶`)** y el **control de orientación horizontal en móvil/tablet** (overlay de giro + respaldo rotado 90° + botón `↺ Normal`) funcionen con paridad respecto al mapa de Tenerife.
- [ ] La arquitectura de mapa inmersivo de etapa (`mission_map_registry.php`, parcial común de chrome/HUD/overlays, CSS `body.smw-page-mission-map` y `smw-mission-map.js`) quede lista y desacoplada para reutilizarse automáticamente en futuras etapas con más de una fase.
- [ ] Desde dentro de cualquiera de las 2 fases y en la celebración de victoria, el regreso siga mostrando `← Plano del aeropuerto` / `← Volver al plano del aeropuerto`.
- [ ] La sintaxis PHP (`php -l`) y JS esté verificada, sin regresiones en `/worlds/tenerife` ni en `/worlds/tenerife/missions/tenerife-hard-rock-adeje/play`.
- [ ] Se entreguen instrucciones claras de subida por SFTP (archivos creados, modificados y retirados) indicando qué se ha verificado localmente y qué queda por probar en producción.
