# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN HOTEL HARD ROCK (PARTE 3)
## Minijuego 2: Snorkel en la Laguna Atlántica (`tenerife-hard-rock/snorkel.html`)

---

### 1. ROL Y CONTEXTO

Actúa como desarrollador senior de videojuegos arcade 2D en HTML5 Canvas (estética retro 16 bits), arquitecto PHP 8.4/8.5 y especialista en seguridad web y ergonomía táctil.

Vamos a desarrollar el **segundo minijuego jugable** de la misión **Hotel Hard Rock (Adeje)** (`tenerife-hard-rock-adeje`, fase `snorkel`) dentro de **Super Marta World**: **Snorkel en la Laguna Atlántica** (también referido en el análisis inicial como *Snorkle*).

Debes trabajar sobre la base existente y sobre lo implementado en las Partes 1 y 2 (`03_Desarrollo_Hotel_Hard_Rock_Plano_e_Integracion.md` y `04_Desarrollo_Hotel_Hard_Rock_PingPong.md`). Antes de escribir código, inspecciona:

- `0_fase.md` (estética 16 bits original, prohibición de copiar sprites protegidos, bienestar y diseño positivo para menores).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (`SMW-GAME-PROTOCOL-1.0`).
- `html/smw_core/games/sdk/smw-game-sdk.js`.
- `html/smw_core/games/missions/tenerife-airport/index.html` y `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html` (para mantener coherencia visual, controles táctiles y modo pantalla completa inmersivo `integrated_fullscreen_ui: true`).
- `html/smw_core/app/Services/GameChallengeRegistry.php`.
- `html/smw_core/app/Controllers/GameSandboxController.php`.

---

### 2. ENTORNO REAL Y RESTRICCIONES DEL SANDBOX

- **Ubicación obligatoria del minijuego:**
  `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html`
- **Aislamiento estricto (`GameSandboxController`):**
  - Se ejecuta dentro de `<iframe sandbox="allow-scripts" referrerpolicy="no-referrer">` con origen opaco `null`.
  - CSP aplicada por servidor:
    `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src 'none'; connect-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none';`
  - **100% autocontenido en un único archivo HTML:** todo el CSS (`<style>`), JavaScript (`<script>`), gráficos procedurales pixel art (Canvas 2D) y audio retro opcional (Web Audio API) deben estar dentro de `snorkel.html`.
  - **Prohibido:** recursos externos, CDNs, `fetch()`, imágenes remotas, sprites copiados de Nintendo u otras franquicias comerciales.
  - **SDK inyectado automáticamente:** `window.SMWGame`.

---

### 3. CONCEPTO Y DISEÑO DEL ARCADE SUBMARINO («SUPER MARIO BUCEADOR» 100% ORIGINAL)

El jugador se sumerge desde la calita de arena del **Hotel Hard Rock (Adeje)** en un nivel arcade **2D de desplazamiento lateral bajo el agua**, inspirado en la jugabilidad clásica y deliciosa de los niveles acuáticos de plataformas de 16 bits, pero con **gráficos, personaje, fauna y ambientación 100% originales de Super Marta World**.

#### 3.1. Física y sensación de nado (corazón del juego)

- **Gravedad submarina suave (flotabilidad):** El personaje desciende despacio de forma continua si no nada.
- **Impulso por brazada/aleta (mecánica clásica tipo buceador arcade):**
  - Cada pulsación del botón **Nadar** (`Espacio` / `↑` / `W` / botón táctil `🏊 NADAR`) genera un impulso ascendente suave, anima las aletas y suelta un racimo de burbujas pixeladas.
  - Mantener `←` / `→` (o `A` / `D`) controla la velocidad horizontal con inercia acuática natural (aceleración y frenado suaves en el agua, fáciles de dominar).
  - Pulsar `↓` / `S` permite descender ligeramente más rápido para esquivar peligros o recoger tesoros en el fondo.
  - **Límite superior (superficie):** Al rozar la superficie turquesa luminosa del agua, el nadador no sale de pantalla, hace un pequeño chapoteo y recarga automáticamente su barra de oxígeno.

#### 3.2. Estética 16-bit del arrecife volcánico de Costa Adeje

- **Protagonista original pixel art:**
  - Aventurero/a de Super Marta World equipado con **gafas de buceo, tubo de snorkel, aletas y el característico gorro rojo con merengue** (adaptado al agua), con varios frames de animación de nado, giro izquierda/derecha, parpadeo de invulnerabilidad al recibir un toque y pose de celebración al cruzar la meta.
- **Capas de paralaje en Canvas 2D (60 FPS):**
  1. **Fondo lejano:** Agua azul profundo con rayos de sol diagonales danzando desde la superficie y silueta lejana del muelle/acantilado costero.
  2. **Plano intermedio:** Arcos de roca volcánica basáltica (muy característicos de Tenerife), bancos de pececillos decorativos diminutos y algas ondulantes.
  3. **Plano jugable:** Fondo arenoso con corales de colores vivos, rocas volcánicas con relieve, boyas intermedias (checkpoints), corrientes de burbujas ascendentes y la gran **Boya / Cofre del Tesoro de Costa Adeje** al final del recorrido.
  4. **Superficie animada:** Olas turquesas translúcidas en el borde superior con espuma pixelada.

#### 3.3. Elementos del nivel (sincronizados con el reto del servidor)

1. **Coleccionables (objetivo mínimo obligatorio + bonus):**
   - **Estrellas marinas doradas**, **conchas nacaradas** e **insignias de merengue** dispuestas en arcos divertidos que guían al jugador por el recorrido (algunos en rutas seguras y otros en rutas algo más arriesgadas para mejorar puntuación).
   - Para superar la fase, el jugador debe recoger al menos el mínimo indicado por el servidor (`min_collectibles`, por defecto **6 de 12**) y llegar a la meta.
2. **Boyas de control (`checkpoints`):**
   - 3 boyas/arcos submarinos numerados repartidos a lo largo del recorrido (`25%`, `50%`, `75%`). Al atravesarlos cambian de color con un sonido alegre y registran el avance real en la telemetría.
3. **Fauna marina y obstáculos (100% originales y con patrones legibles):**
   - **Medusas luminosas:** Oscilan verticalmente con ritmo constante y brillo telegrafiado.
   - **Peces globo / rayas simpáticas:** Patrullan horizontalmente o en onda sinusoidal suave.
   - **Erizos volcánicos:** Posados en salientes de roca o fondo marino (estáticos, fáciles de leer).
   - **Corrientes de burbujas volcánicas:** Columnas visibles de burbujas ascendentes que empujan suavemente hacia arriba y **recargan aire/oxígeno** al cruzarlas.
4. **Sistema de vidas y oxígeno amigable (sin frustración):**
   - **3 corazones** (`max_hearts = 3`): Al rozar un obstáculo/fauna, se pierde 1 corazón, se activa un pequeño retroceso suave y **1,8 segundos de invulnerabilidad parpadeante** para evitar perder varias vidas seguidas por el mismo obstáculo.
   - **Barra de aire / burbujas (oxígeno):** Desciende lentamente mientras se bucea en profundidad y se recarga rápidamente al subir cerca de la superficie o al pasar por chorros de burbujas submarinos. Si llega a 0, resta 1 corazón y restaura un margen de oxígeno (nunca muerte instantánea punitiva).
   - Si se agotan los 3 corazones o el tiempo límite (generoso: 95 segundos), mostrar pantalla positiva *«¡Buen intento de buceo! Respira hondo y vuelve a sumergirte»* con botón de reintento inmediato.

#### 3.4. Controles, HUD y modo inmersivo móvil (`integrated_fullscreen_ui: true`)

- **HUD compacto superior (estilo arcade 16 bits):**
  - Corazones (`❤️❤️❤️`), barra de oxígeno (`🫧`), tesoros recogidos (`★ 4/12`, indicando el mínimo `6`), progreso/distancia hasta la boya final y tiempo restante.
- **Controles de escritorio (teclado):**
  - `←` / `→` o `A` / `D`: avanzar / retroceder.
  - `Espacio` / `↑` / `W` / `Z`: brazada de nado (pulsaciones repetidas para ascender, igual que el clásico buceador arcade).
  - `↓` / `S`: bucear hacia abajo.
  - `P`: pausa.
- **Controles táctiles ergonómicos (móvil y tablet):**
  - Bloque izquierdo: botones táctiles `◀`, `▼`, `▶` grandes y cómodos.
  - Bloque derecho: gran botón circular/rectangular **`🏊 NADAR`** con respuesta inmediata al `pointerdown` (pulsación rápida y fluida, sin retardo de clic ni zoom accidental; `touch-action: none`).
  - Funciona impecablemente tanto en orientación vertical como horizontal.
- **Integración del modo pantalla completa inmersivo:**
  - Declarar `window.SMWGame.ready({ capabilities: { integrated_fullscreen_ui: true } })`.
  - Reaccionar a `SMWGame.onHostState(fn)` y mostrar los controles integrados `✕ Salir` (`SMWGame.requestExitFullscreen()`), `↻ Reiniciar` (`SMWGame.requestRestart()`) y `🔊 / 🔇` (audio Web Audio API) cuando `mobile_immersive === true`.

#### 3.5. Audio retro 16-bit opcional (Web Audio API puro)

- Efectos sintéticos ligeros sin ficheros externos: burbujeo suave al dar brazadas, brillo musical al recoger conchas/estrellas/merengues, sonido de boya checkpoint, recarga de burbujas, toque suave al perder corazón y fanfarria submarina al abrir el cofre/boya final.

---

### 4. PROTOCOLO `SMW-GAME-PROTOCOL-1.0` Y VALIDACIÓN EN SERVIDOR

Completa la rama `'snorkel'` en `html/smw_core/app/Services/GameChallengeRegistry.php`:

#### 4.1. Generación del reto en servidor (`createChallenge`)

Para `gameModule === 'tenerife-hard-rock'` y `phaseCode === 'snorkel'`:

- Leer configuración desde `$phaseConfig` con valores por defecto seguros:
  - `course_length`: `3600` (unidades de mundo X)
  - `collectible_count`: `12`
  - `min_collectibles`: `6`
  - `checkpoint_count`: `3`
  - `time_limit_sec`: `95`
  - `max_hearts`: `3`
- Generar aleatoriamente en servidor (garantizando siempre pasillos navegables y nunca colocando obstáculos bloqueantes imposibles):
  - `course_seed`: entero aleatorio (`random_int`).
  - `checkpoints`: 3 boyas en X crecientes (ej. `900`, `1800`, `2700`), cada una con `id` (`chk-1`, `chk-2`, `chk-3`), `x`, `y` y `radius`.
  - `collectibles`: 12 tesoros distribuidos a lo largo del recorrido (`col-1`..`col-12`), alternando `kind` (`star`, `shell`, `merengue`), con `x`, `y` (dentro de la banda acuática jugable) y `radius`.
  - `bubble_vents`: 4–5 columnas de burbujas recargables distribuidas uniformemente.
  - `hazards`: lista equilibrada de medusas, peces globo y erizos con posiciones/amplitudes válidas que dejen siempre espacio amplio de paso.
  - `finish_gate`: `{ x: 3520, y: 210, radius: 90 }`.
- Devolver el circuito en `client_payload` para renderizarlo a 60 FPS y almacenar los elementos verificables (`course_seed`, `checkpoints`, `collectibles`, `min_collectibles`, `finish_gate`, `time_limit_sec`, `max_hearts`) en `server_secret`.

#### 4.2. Telemetría enviada al llegar a la meta (`SMWGame.submitPhase(submission)`)

Al alcanzar la Boya / Cofre Final con al menos `min_collectibles` recogidos (si llega con menos de los requeridos, indicarle amablemente en juego cuántos le faltan o permitir recoger los últimos antes de la meta, y si cruza sin el mínimo dejar que el servidor devuelva feedback claro y permitir reintentar):

```json
{
  "course_seed": 987654,
  "duration_ms": 48200,
  "hearts_left": 3,
  "checkpoints_passed": [
    { "id": "chk-1", "x": 904, "y": 215, "t_ms": 11500 },
    { "id": "chk-2", "x": 1806, "y": 180, "t_ms": 23800 },
    { "id": "chk-3", "x": 2698, "y": 240, "t_ms": 36100 }
  ],
  "collectibles_grabbed": [
    { "id": "col-1", "x": 420, "y": 195 },
    { "id": "col-2", "x": 710, "y": 260 }
  ],
  "goal": { "x": 3525, "y": 212 }
}
```

Durante la partida, enviar actualizaciones periódicas mediante `SMWGame.sendProgress("Tesoros 5/12 · Progreso 62%")`.

#### 4.3. Validación estricta en servidor (`validateSubmission`)

En `GameChallengeRegistry.php`, validar:

1. Coincidencia de `course_seed` con `server_secret`.
2. `duration_ms` plausible: `duration_ms >= 12000` y `<= ($timeLimitSec + 4) * 1000`.
3. `hearts_left` entero entre `1` y `$maxHearts`.
4. **Checkpoints obligatorios en orden creciente:**
   - Todos los checkpoints esperados presentes sin duplicados, en orden de `x` creciente y con tiempos `t_ms` crecientes, dentro de una tolerancia espacial razonable respecto a `server_secret['checkpoints']`.
5. **Coleccionables verificados:**
   - Cada `id` existe en `server_secret['collectibles']`, sin duplicados y dentro de la tolerancia radial respecto a sus coordenadas esperadas.
   - Total de coleccionables válidos `>= $minCollectibles`. Si es inferior, devolver `ok: false` con mensaje amable indicando cuántos recogió y cuántos se necesitan.
6. **Llegada a la Boya / Cofre Final:**
   - `goal.x >= ($finishGate['x'] - 80)` y distancia al portal final dentro de tolerancia.
7. **Puntuación (escala 55–100):**
   - Base por completar el recorrido: `55`
   - Bono por coleccionables: hasta `+25` proporcional a `validCollectibles / totalCollectibles`
   - Bono por corazones restantes: hasta `+12` (`hearts_left / max_hearts`)
   - Bono por tiempo restante: hasta `+8`
   - Tope máximo: `100`.
8. Al completar ambas fases (`ping-pong` y `snorkel`), `GameSessionService` debe otorgar automáticamente el fragmento `HRK-8S5`, marcar completada la misión `tenerife-hard-rock-adeje`, conceder el sello `STAMP-TFN-HARDROCK` y desbloquear las 6 excursiones de Tenerife (sin tocar `GameSessionService` salvo que detectes algún bug real).

---

### 5. INSPECCIÓN PREVIA Y CRITERIOS DE ACEPTACIÓN

Antes de implementar:
1. Inspecciona `GameChallengeRegistry.php`, `ping-pong.html` y el plano interactivo de la Parte 1.
2. Verifica que `WorldService::isModuleInstalled('tenerife-hard-rock', ['ping-pong', 'snorkel'])` devolverá `true` al existir ambos archivos `ping-pong.html` y `snorkel.html`.

La Parte 3 se considerará terminada cuando:

- [ ] `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html` sea 100% autocontenido y funcione sin errores bajo la CSP estricta de `GameSandboxController`.
- [ ] La mecánica de nado por impulsos de aleta + flotabilidad submarina se sienta ágil, clásica y disfrutable en teclado y en pantalla táctil (móvil portrait/landscape + `integrated_fullscreen_ui: true`).
- [ ] Todos los sprites, fauna marina, escenarios y efectos sean 100% originales en pixel art 16 bits (sin recursos protegidos de terceros).
- [ ] El reto se genere en servidor y se valide en `GameChallengeRegistry.php` (checkpoints ordenados, coleccionables mínimos, corazones, meta y tiempo mínimo).
- [ ] Al superar ambas fases (**Pin-Pon** y **Snorkel**), la misión **Hotel Hard Rock (Adeje)** pase a `completed`, otorgue el sello `STAMP-TFN-HARDROCK` y desbloquee automáticamente las 6 excursiones de Tenerife en el mapa.
- [ ] Se verifique `php -l` en todos los archivos PHP modificados y se actualice `html/smw_core/CHANGELOG.md` y `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (si procede) reflejando el nuevo módulo `tenerife-hard-rock`.
- [ ] Se entreguen instrucciones claras de despliegue por SFTP y verificación paso a paso en producción (distinguiendo qué se probó localmente y qué queda por validar en Arsys).
