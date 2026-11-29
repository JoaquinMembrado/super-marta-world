# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN AEROPUERTO DE TENERIFE
## Plano interactivo 16-bit del Aeropuerto de Tenerife Sur e integración en plataforma

---

### 1. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5, MySQL 8, seguridad web, diseño UX/UI retro 16 bits e ilustración vectorial SVG interactiva.

Vamos a mejorar visualmente el acceso a la **primera misión jugable** del Mundo 1 (**Isla de Tenerife**) en **Super Marta World**: **Aeropuerto de Tenerife** (`slug = 'tenerife-aeropuerto'`, código `TFN-01`, módulo `tenerife-airport`).

Actualmente, al entrar en `/worlds/tenerife/missions/tenerife-aeropuerto/play` (sin parámetro `?phase=`), el jugador ve el selector genérico de tarjetas de fases. El objetivo es sustituirlo por un **plano interactivo ilustrado en estilo pixel art 16 bits**, equivalente en calidad, arquitectura y usabilidad al plano ya implementado para la Etapa 2 (**Hotel Hard Rock Adeje**).

Antes de crear o modificar cualquier archivo, lee y respeta íntegramente:

- `0_fase.md` (especificación maestra, estética 16 bits original, seguridad, privacidad y diseño positivo para menores).
- `html/smw_core/views/missions/play.php` (sistema extensible de `$customSelectorPartials` y etiquetas de retorno).
- `html/smw_core/views/missions/partials/hard_rock_map.php` (referencia directa de arquitectura SVG, HUD, POIs, nodos, accesibilidad y tarjetas rápidas).
- `html/assets/js/smw-hard-rock-map.js` (patrón de interactividad, POIs seguros con `textContent`, sincronización tarjeta-nodo y pantalla completa).
- `html/assets/css/smw-world.css` (sección final del plano interactivo del Hotel Hard Rock y estilos compartidos de mapas).
- `html/assets/js/smw-game-host.js` (uso de `data-selector-label` al celebrar victoria o salir de pantalla completa).
- `html/smw_core/database/seeds/002_seed_world_tenerife.sql` (para verificar nombres, `phase_code`, fragmentos y sello reales de `tenerife-aeropuerto`).
- **Imagen de referencia del plano:** `referencias/aeropuerto-tenerife-plano.jpg`.

**No reconstruyas la infraestructura, ni los minijuegos, ni la base de datos.** Debes integrarte limpiamente sobre el núcleo existente.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys (hosting compartido convencional).
- **Tecnologías:** PHP 8.4 / 8.5, MySQL 8 (InnoDB/UTF8MB4), Apache, HTML5, CSS3, JavaScript vanilla, SVG 2D autocontenido.
- **Despliegue:** SFTP (sin necesidad de migración SQL obligatoria, ya que las fases activas y recompensas de `tenerife-aeropuerto` ya existen en producción).
- **Restricciones estrictas:** Sin Composer, sin SSH, sin Cron, sin Node.js en producción, sin CDNs externos, sin fuentes remotas ni librerías externas.
- **Aislamiento y seguridad:**
  - Ningún archivo de `html/smw_core/` debe exponerse directamente por HTTP.
  - Escape HTML sistemático en PHP (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
  - Prevención estricta de XSS en JS: insertar textos de POIs/diálogos exclusivamente con `textContent` (nunca `innerHTML`).
  - **Privacidad:** No subir, incrustar ni referenciar ninguna fotografía real de personas. El cameo/easter egg descrito en la sección 4.4 debe dibujarse exclusivamente como sprites vectoriales pixel art 16-bit en SVG y sin incluir nombres reales.

---

### 3. OBJETIVO Y ALCANCE

Al acceder a `/worlds/tenerife/missions/tenerife-aeropuerto/play` (cuando `$selectedPhase === null`), el jugador verá el **plano interactivo 16-bit del Aeropuerto de Tenerife** con:

1. **Elección libre de las 2 fases reales ya existentes en MySQL** (en cualquier orden, sin alterar `WorldService.php`):
   - **Fase 1 (`vuelo-avioneta`):** *Pilotwings · Vuelo en avioneta sobre Tenerife* (fragmento `AER-1V4`).
   - **Fase 2 (`salto-paracaidas`):** *Pilotwings · Salto en paracaídas hacia la diana* (fragmento `AER-6P9`).
2. **Estado real sincronizado desde servidor:**
   - Estado de cada fase (`Disponible`, `En curso`, `Completada`), mejor puntuación (`score`), código de fragmento obtenido (`AER-1V4` / `AER-6P9`), progreso global (`0/2`, `1/2`, `2/2` + barra porcentual) y estado de la recompensa `STAMP-TFN-AIRPORT` (*Sello de Llegada · Tenerife Sur*).
3. **Paridad visual y funcional con `hard_rock_map.php`:**
   - HUD superior, botón de pantalla completa opcional (`⛶`), SVG interactivo 16-bit (`viewBox="0 0 1000 620"`), 4 puntos de interés decorativos clicables, 1 **easter egg secreto clicable** en la zona de Llegadas, cuadro de diálogo retro discreto, leyenda inferior y 2 tarjetas rápidas responsivas sincronizadas con los nodos del plano.
4. **Navegación coherente desde los minijuegos:**
   - Al entrar a jugar `vuelo-avioneta` o `salto-paracaidas`, los botones de regreso en `play.php` y la celebración de victoria en `smw-game-host.js` deben mostrar etiquetas naturales para esta misión: **`← Plano del aeropuerto`** y **`← Volver al plano del aeropuerto`**.

---

### 4. ESPECIFICACIÓN VISUAL Y FUNCIONAL DEL PLANO DEL AEROPUERTO

Inspecciona cuidadosamente `referencias/aeropuerto-tenerife-plano.jpg`. Implementa el plano como un **SVG interactivo 16-bit autocontenido** (`viewBox="0 0 1000 620"`, `preserveAspectRatio="xMidYMid meet"`), fiel a la composición, paleta y encanto de **isla-aeródromo isométrica de videojuegos de 16 bits (estilo mapa del mundo SNES)** mostrados en `referencias/aeropuerto-tenerife-plano.jpg`.

#### 4.1. Composición y zonas del plano (fiel a `referencias/aeropuerto-tenerife-plano.jpg`)

1. **Fondo oceánico, horizonte volcánico y cielo:**
   - Cielo azul luminoso con degradado retro y efecto sutil de tramado/bandas 16-bit.
   - **Sol pixel art sonriente** en la esquina superior derecha y nubes esponjosas con deriva horizontal muy suave.
   - **Silueta del Pico del Teide** en el horizonte superior-izquierdo/centro (cono volcánico con cumbre nevada y mar de nubes ligero) para anclar el escenario en Tenerife.
   - **Océano Atlántico** de azul intenso envolviendo la costa sur-este del mapa, con espuma costera y destellos animados de olas pixeladas.
2. **Costa y plataforma del aeródromo (zona izquierda y centro-izquierda):**
   - Terreno elevado en vista isométrica con tonos verde esmeralda, roca volcánica cálida en los acantilados/bordes, palmeras canarias, arbustos tropicales y caminos de acceso.
   - **Terminal de Llegadas · Tenerife Sur:** edificio moderno-tropical en perspectiva isométrica 16-bit con ventanales azul cielo, tejado terracota/cálido, marquesina **`LLEGADAS`**, carritos de equipaje junto a la entrada y un **cartel de bienvenida de madera** estilo 16 bits en la esquina inferior izquierda: **`AEROPUERTO DE TENERIFE · TFN-01 · SUR`**.
   - **Torre de Control TFN:** torre esbelta en perspectiva isométrica con cabina panorámica acristalada y antena/radar superior con ligero destello o rotación animada.
   - **Hangar Pilotwings:** hangar semicircular/metálico con puertas abiertas, rayas de señalización aeronáutica y emblemas originales de Super Marta World (estrella dorada / merengue alado).
   - **Pista de despegue y calle de rodaje:** gran pista de asfalto en diagonal isométrica (dirección hacia la costa/cielo), con marcas blancas (`08 / 26`), umbral de pista, luces laterales con suave parpadeo secuencial, **manga de viento (windsock)** naranja y blanca ondeando y una **avioneta 16-bit amarilla/roja** lista en la pista (o en ligero movimiento de rodaje/vuelo).
3. **Bahía Atlántica y Zona de Salto (zona derecha y centro-derecha):**
   - Calita de arena dorada, pequeño espigón/faro costero y aguas turquesas poco profundas que se funden con el Atlántico.
   - **Gran Diana de Aterrizaje Pilotwings:** plataforma/diana circular concéntrica (anillos rojo, blanco y centro dorado con estrella) sobre la costa/bahía, claramente reconocible a primera vista.
   - **Detalles aéreos sobre la bahía:** 2–3 pequeños aros dorados flotando en perspectiva y un **pequeño paracaídas pixel art** descendiendo suavemente sobre la zona de salto.
4. **Ruta aérea sugerida (visual, sin bloqueo):**
   - Una **ruta curva punteada luminosa** (con pequeños marcadores/estelas 16-bit) que nace al final de la pista (Nodo 1: Avioneta) y se arquea por el cielo/costa hasta la diana de la bahía (Nodo 2: Paracaídas).
   - Sirve únicamente como guía narrativa del viaje (*despegue -> salto*), manteniendo **ambas fases 100% desbloqueadas y seleccionables en cualquier orden**.

#### 4.2. Criterio de originalidad y derechos de autor (`0_fase.md`, sección 3.1)

- **Obligatorio:** Todos los elementos gráficos deben ser 100% originales de **Super Marta World**. No copiar sprites, logotipos, tipografías ni elementos protegidos de Nintendo/Pilotwings/Mario.
- Utilizar motivos propios de la plataforma: insignias de **gorro con merengue** (`/assets/images/merengue-cap.svg`), estrellas doradas, aros dorados originales, avioneta propia de Marta y cartelería de Tenerife.

#### 4.3. Interactividad de los 2 nodos principales de juego

Ubica ambos nodos bien separados entre sí y de los POIs, con sus coordenadas centralizadas en un array PHP de configuración (`$mapNodesConfig`) igual que en `hard_rock_map.php` para facilitar ajustes futuros:

1. **Nodo 1 — Vuelo en Avioneta (`vuelo-avioneta`):**
   - Ubicado junto a la **cabecera/zona central de la pista y el hangar** (zona centro-izquierda).
   - Icono `✈️`, etiqueta corta legible (ej. `Vuelo · Avioneta`) y subtítulo de zona (`Pista de Tenerife Sur`).
   - Enlace directo `<a href>` a `/worlds/tenerife/missions/tenerife-aeropuerto/play?phase=vuelo-avioneta`.
2. **Nodo 2 — Salto en Paracaídas (`salto-paracaidas`):**
   - Ubicado sobre la **gran diana de la bahía costera** (zona derecha).
   - Icono `🪂`, etiqueta corta legible (ej. `Salto · Paracaídas`) y subtítulo de zona (`Bahía y Diana de Salto`).
   - Enlace directo `<a href>` a `/worlds/tenerife/missions/tenerife-aeropuerto/play?phase=salto-paracaidas`.
3. **Sistema de estados idéntico a Hard Rock:**
   - `available`: medallón dorado (`#f7c948`) con anillo pulsante + gorro con merengue flotante (`/assets/images/merengue-cap.svg`).
   - `in_progress`: medallón celeste (`#38bdf8`) con pulso activo + gorro con merengue flotante.
   - `completed`: medallón verde (`#22c55e`) con insignia check dorada (`✓`), fragmento (`★ AER-1V4` / `★ AER-6P9`) y mejor puntuación si existe.

#### 4.4. Puntos de interés (4 POIs decorativos) + Easter Egg secreto (Padre e Hijo)

1. **4 POIs decorativos clicables** (medallones discretos con borde celeste, mismo comportamiento que en `hard_rock_map.php`, abriendo el cuadro de diálogo retro inferior del mapa):
   - **Torre de Control TFN (`🗼` o `📡`):** mensaje breve sobre vientos favorables en Tenerife Sur y pista libre para despegar.
   - **Terminal de Llegadas Tenerife Sur (`🧳`):** mensaje de bienvenida a la isla y comienzo de la aventura del cuaderno de sellos.
   - **Hangar Pilotwings (`🛩️`):** curiosidad sobre la avioneta revisada y los aros dorados sobre el cielo atlántico.
   - **Mirador de la Pista · Vistas al Teide (`🌋`):** pista narrativa señalando el horizonte hacia Costa Adeje y el Hotel Hard Rock (la siguiente parada tras conseguir el sello del aeropuerto).

2. **Easter Egg secreto clicable — Padre e Hijo en la Puerta de Llegadas:**
   - **Ubicación exacta:** Justo delante de la **Puerta de Llegadas de la Terminal** (próximos al cartel de bienvenida a Tenerife), mirando hacia el frente y dando la bienvenida.
   - **Integración visual sutil:** En `referencias/aeropuerto-tenerife-plano.jpg` aparecen ligeramente ampliados para facilitar su inspección, pero en el SVG final deben renderizarse **aún más pequeños y sutilmente integrados a escala arquitectónica** (aprox. 20–26 unidades SVG de altura para el padre y 16–22 para el hijo dentro del `viewBox="0 0 1000 620"`). **No** les pongas un círculo/botón llamativo de POI encima ni cartel indicador permanente: deben pasar desapercibidos a primera vista como un auténtico *easter egg* entrañable, pero reaccionar suavemente al pasar el ratón o enfocarlos con teclado (ligero brillo/escala) y tener un área clicable/táctil invisible ligeramente ampliada (ej. `<rect fill="transparent">` de al menos 36×36 unidades SVG) para que puedan pulsarse cómodamente también en móvil.
   - **Rasgos pixel art 16-bit fieles (100% SVG, sin foto real):**
     - **Padre (45 años, figura ligeramente más alta a la izquierda):** piel cálida clara, pelo corto castaño oscuro con entradas sutiles, barba oscura recortada (con un píxel/toque grisáceo sutil), sonrisa amable, **camiseta blanca con franja inferior de rayas horizontales azules**, pantalón oscuro y un brazo levantado haciendo un pequeño gesto de saludo.
     - **Hijo (13 años, figura ligeramente más baja justo a su lado):** piel cálida clara, **pelo castaño claro/rubio oscuro con flequillo despeinado hacia delante**, expresión simpática, **camiseta azul marino** (con un diminuto detalle/escudo blanco en el pecho) y pantalón oscuro.
     - Opcional muy sutil: una micro-animación suave del brazo saludando (desactivada bajo `prefers-reduced-motion: reduce`).
   - **Interacción al pulsar / activar por teclado (`Enter` o `Espacio`):**
     - Abre el mismo cuadro de diálogo retro 16-bit del mapa (sin interferir con los 2 nodos de juego).
     - Icono: `👋`
     - Título discreto (sin nombres reales): `Llegadas · Comité de Bienvenida`
     - **Texto exacto obligatorio:** `Bienvenid@, esperamos que te diviertas!`
     - `aria-label` accesible y discreto (ej.: `Saludar a las dos personas en la puerta de llegadas`).

#### 4.5. Micro-animaciones temáticas ligeras (CSS puro)

Añade animaciones ligeras y fluidas en CSS (todas detenidas automáticamente dentro de `@media (prefers-reduced-motion: reduce)`):
- Deriva lenta de nubes (`smwDriftCloud`).
- Destello suave de olas en el Atlántico.
- Giro/destello discreto del radar en la Torre de Control y parpadeo suave de las luces de pista.
- Ondeo ligero de la manga de viento.
- Balanceo/descenso suave del pequeño paracaídas decorativo sobre la bahía y sutil saludo en el easter egg de Llegadas.

#### 4.6. HUD superior, accesibilidad y respaldo responsive (móvil 360 px)

- **Barra superior (`smw-hr-topbar` o clases equivalentes):**
  - `← Mapa de Tenerife`, enlace `Ficha`, insignia `TFN-01 · Sur · Llegada` y botón `⛶ Pantalla completa` (con botón flotante `✕ Salir pantalla completa` cuando esté activo).
- **Cabecera y caja de progreso:**
  - Kicker (*Plano interactivo del aeropuerto · Elige tu reto*), título `Aeropuerto de Tenerife`, descripción corta, barra de progreso (`0/2`, `1/2`, `2/2` + `%`) y pill de recompensa `STAMP-TFN-AIRPORT`.
- **Leyenda inferior del marco del mapa:**
  - Estados (`Disponible`, `En curso`, `Completada`) + pista breve (`💡 Toca ✈️ o 🪂 para jugar, o explora el aeropuerto`). No desveles el easter egg en la leyenda para mantener la sorpresa.
- **Respaldo táctil inferior:**
  - Grid de **2 tarjetas rápidas de fase** siempre visibles debajo del plano (en 2 columnas en escritorio/tablet y 1 columna en `<= 640px`), con sincronización visual bidireccional (`is-highlighted`) entre cada tarjeta y su nodo del SVG al hacer hover/focus, botones claros (`▶ Jugar Vuelo` / `▶ Jugar Salto`, `▶ Continuar ...`, `↻ Repetir ...`), mejor puntuación y fragmento.
- **Accesibilidad:**
  - Todos los nodos, POIs y el easter egg deben ser enfocables por teclado (`<a>` con `href` o `role="button"`), con `aria-label` claros y cierre del cuadro de diálogo con botón `✕` o tecla `Escape`.

---

### 5. INTEGRACIÓN EN LA ARQUITECTURA EXISTENTE

1. **Crear el parcial del plano del aeropuerto:**
   - `html/smw_core/views/missions/partials/airport_map.php`
   - Sigue exactamente la misma firma de variables heredadas desde `play.php` (`$world`, `$mission`, `$phases`, `$rewards`, `$worldUrl`, `$worldName`, `$missionUrl`, `$playBaseUrl`, `$totalPhases`, `$completedPhases`, `$progressPercent`, `$isRepeatable`, `$e`, `$stateLabel`, `$statePillClass`, `$phaseBadgeIcon`).
2. **Registrar el selector y las etiquetas en `html/smw_core/views/missions/play.php`:**
   - Añadir `'tenerife-aeropuerto' => __DIR__ . '/partials/airport_map.php'` y `'tenerife-airport' => __DIR__ . '/partials/airport_map.php'` en `$customSelectorPartials`.
   - Actualizar `$backToSelectorLabel` y `$celebrationSelectorLabel` (por ejemplo mediante un mapa por misión/módulo) para que:
     - `tenerife-aeropuerto` / `tenerife-airport` use `← Plano del aeropuerto` y `← Volver al plano del aeropuerto`.
     - `tenerife-hard-rock-adeje` / `tenerife-hard-rock` mantenga `← Plano del hotel` y `← Volver al plano del hotel`.
     - Cualquier otra misión mantenga `← Elegir fase`.
3. **Estilos en `html/assets/css/smw-world.css`:**
   - Reutilizar al máximo las clases estructurales compartidas o definir la sección específica del plano del aeropuerto (`.smw-ap-*`) de forma limpia y modular sin alterar ningún estilo existente del mapa de Tenerife ni del Hotel Hard Rock.
   - Asegurar compatibilidad con el modo pantalla completa (nativo Fullscreen API + fallback CSS viewport fijo para iOS Safari/PWA) y `@media (prefers-reduced-motion: reduce)`.
4. **JavaScript en `html/assets/js/smw-airport-map.js`:**
   - Script vanilla JS autocontenido (sin dependencias externas), siguiendo el patrón probado de `smw-hard-rock-map.js`:
     - Apertura/cierre del panel de diálogos tanto para los **4 POIs** como para el **easter egg secreto de Llegadas**, usando `textContent`.
     - Sincronización hover/focus entre tarjetas inferiores y nodos SVG (`data-phase-code`).
     - Modo pantalla completa opcional con fallback CSS y cierre con `Escape`.
   - *(Opcional limpio)*: si prefieres evitar duplicación entre `smw-hard-rock-map.js` y `smw-airport-map.js`, puedes extraer un controlador genérico basado en `data-smw-mission-map` o mantener `smw-airport-map.js` dedicado siempre que **no se rompa nada en `hard_rock_map.php`**.
5. **Sin cambios obligatorios en SQL:**
   - Verifica `002_seed_world_tenerife.sql`: las fases `vuelo-avioneta` (`AER-1V4`) y `salto-paracaidas` (`AER-6P9`) y el sello `STAMP-TFN-AIRPORT` ya existen y funcionan. No modifiques el esquema ni obligues a ejecutar SQL en producción salvo que sea estrictamente necesario.

---

### 6. ALCANCE EXCLUIDO

En esta tarea **NO** modifiques:

- El código interno ni la jugabilidad de `html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html` ni `salto-paracaidas.html`.
- La lógica de desbloqueo de fases en `WorldService.php` ni la validación en `GameChallengeRegistry.php`.
- La política de seguridad de `GameSandboxController` (`sandbox="allow-scripts"`, `connect-src 'none'`).
- El plano ni el comportamiento de `tenerife-hard-rock-adeje` (`hard_rock_map.php`, `smw-hard-rock-map.js`), ni el sistema de usuarios, PWA, invitaciones o panel de administración.

---

### 7. INSPECCIÓN PREVIA OBLIGATORIA Y FORMA DE TRABAJO

Antes de editar o crear archivos:

1. Inspecciona todos los archivos listados en la sección 1 y `referencias/aeropuerto-tenerife-plano.jpg`.
2. Presenta brevemente:
   - Resumen de la inspección.
   - Lista exacta de archivos a crear y modificar.
   - Confirmación de que no se requiere migración SQL ni cambios en los minijuegos.
3. Implementa los cambios de forma limpia, modular, segura y fiel al estilo visual 16-bit de Super Marta World.

---

### 8. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN

La tarea se considerará completa cuando:

- [ ] Al entrar en `/worlds/tenerife/missions/tenerife-aeropuerto/play`, se muestre el **plano interactivo 16-bit del Aeropuerto de Tenerife** fiel a la composición de `referencias/aeropuerto-tenerife-plano.jpg` (vista isométrica costera con terminal, torre de control, hangar, pista `08`, Teide al fondo, bahía atlántica con faro y muelle, diana de salto y ruta aérea punteada sugerida).
- [ ] Los 2 nodos principales (**Vuelo en avioneta** `✈️` y **Salto en paracaídas** `🪂`) reflejen el estado real desde MySQL (`Disponible`, `En curso`, `Completada`), mejor puntuación y fragmento (`AER-1V4`, `AER-6P9`), permitiendo elegir y jugar en cualquier orden.
- [ ] Los 4 POIs decorativos muestren sus diálogos retro en el panel inferior sin estorbar a los nodos de juego.
- [ ] El **easter egg secreto** (padre de 45 años con barba y camiseta blanca con franja azul + hijo de 13 años con flequillo castaño claro y camiseta azul marino) aparezca muy pequeño y sutilmente integrado en la puerta de Llegadas (100% SVG 16-bit, sin foto real), y al pulsarlo muestre exactamente `"Bienvenid@, esperamos que te diviertas!"`.
- [ ] Desde dentro de cualquiera de las 2 fases y en la pantalla de victoria, el botón de regreso muestre `← Plano del aeropuerto` / `← Volver al plano del aeropuerto`.
- [ ] El plano sea 100% responsive (móvil 360 px, tablet y escritorio), accesible por teclado, soporte pantalla completa y respete `prefers-reduced-motion`.
- [ ] La sintaxis PHP (`php -l`) y JS esté verificada, sin regresiones en el mapa de Tenerife ni en el plano del Hotel Hard Rock.
- [ ] Se entreguen instrucciones claras de subida por SFTP indicando los archivos creados/modificados y qué queda pendiente de probar en producción.
