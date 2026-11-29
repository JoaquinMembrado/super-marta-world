# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN EXCURSIÓN EN BUGGY POR EL TEIDE (`TFN-08`)

## Rally arcade 3D estilo SNES 16 bits inspirado en *World Rally (1993)*: buggies contra máquinas IA, selector de dificultad al entrar, cámara dual (Isométrica 3D + Modo 7) e integración completa `SMW-GAME-PROTOCOL-1.0`

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador senior de videojuegos arcade 3D/pseudo-3D en HTML5 Canvas (estética retro SNES 16 bits), especialista en PHP 8.4/8.5 + MySQL 8, seguridad web y ergonomía táctil infantil**.

Vamos a desarrollar e integrar en **Super Marta World** la tercera misión jugable del Mundo 1 (**Isla de Tenerife**): **Excursión en buggy por el Teide** (`slug = 'tenerife-buggy-teide'`, código `TFN-08`, recompensa `STAMP-TFN-BUGGY`).

El corazón de esta misión es un **juego de conducción de buggies en 3D con estética SNES de 16 bits**, inspirado en la intensidad, lectura de curvas y derrape arcade del clásico de MAME **World Rally (Gaelco, 1993)**, pero compitiendo simultáneamente en pista contra **máquinas autónomas (IA) que pilotan otros buggies** a través de las pistas volcánicas de **Las Cañadas del Teide**, con **selector de nivel de dificultad obligatorio nada más entrar**.

Antes de crear o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (estética 16 bits 100% original, prohibición de copiar sprites o marcas protegidas, bienestar emocional y diseño positivo para menores).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (`SMW-GAME-PROTOCOL-1.0`, aislamiento sandbox, fases únicas y modo pantalla completa inmersivo móvil).
- `html/smw_core/games/sdk/smw-game-sdk.js`.
- `html/smw_core/games/missions/tenerife-airport/vuelo-avioneta.html` (referencia de proyección pseudo-3D estilo SNES Mode 7, estética retro y controles táctiles).
- `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html` (referencia de **selector de dificultad al entrar**, IA escalada, validación en servidor y `integrated_fullscreen_ui: true`).
- `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html` (referencia de checkpoints, audio procedural Web Audio API y HUD compacto).
- `html/smw_core/database/seeds/002_seed_world_tenerife.sql` y `html/smw_core/database/migrations/006_mission_hard_rock_adeje.sql`.
- `html/smw_core/app/Services/GameChallengeRegistry.php`.
- `html/smw_core/app/Services/GameSessionService.php`.
- `html/smw_core/app/Services/WorldService.php`.
- `html/smw_core/app/Controllers/GameSandboxController.php`.
- `html/smw_core/views/missions/play.php` y `html/assets/js/smw-game-host.js`.

**No reconstruyas el núcleo ni el protocolo de juegos.** Intégrate limpiamente sobre la arquitectura existente.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue:** 100% por SFTP + importación manual de SQL vía **phpMyAdmin**.
- **Prohibiciones técnicas estrictas:** sin Composer, sin Node.js, sin Vite/Webpack, sin Three.js ni librerías externas, sin CDNs, sin SSH ni Cron.
- **Ubicación obligatoria del minijuego:**
  - Módulo: `tenerife-buggy-teide`
  - Fase única activa: `rally-buggy-teide`
  - Archivo autocontenido: `html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html`
  - Nota de arquitectura (`GAME_INTEGRATION_PROTOCOL.md` §1.3): al tener **1 sola fase activa**, entrar a `/worlds/tenerife/missions/tenerife-buggy-teide/play` lanza directamente el juego sin paso intermedio, mostrando de inmediato la **pantalla de entrada con el selector de dificultad**.
- **Aislamiento estricto del sandbox (`GameSandboxController`):**
  - Se ejecuta en `<iframe sandbox="allow-scripts" referrerpolicy="no-referrer">` con origen opaco `null`.
  - CSP del servidor:
    `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src 'none'; connect-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none';`
  - **100% autocontenido en un único archivo HTML:** todo el CSS (`<style>`), JavaScript vanilla (`<script>`), motor 3D/pseudo-3D en HTML5 Canvas, texturas pixel-art procedurales y audio chiptune (Web Audio API) deben vivir dentro de `rally-buggy-teide.html`.
  - **Prohibido:** `fetch()`, XHR, imágenes o fuentes externas, dependencia obligatoria de `localStorage` (si se usa, proteger siempre con `try/catch`), acceso directo a MySQL o cookies.
  - **SDK inyectado automáticamente:** `window.SMWGame` (inyectado por `GameSandboxController` antes de `</head>`; no añadir `<script src="...">`).

---

### 3. BASE DE DATOS Y MIGRACIÓN IDEMPOTENTE (`012_mission_buggy_teide.sql`)

Crea la migración idempotente **`html/smw_core/database/migrations/012_mission_buggy_teide.sql`** (MySQL 8, InnoDB, `utf8mb4_unicode_ci`, importable varias veces en phpMyAdmin sin errores) y mantén sincronizado `html/smw_core/database/seeds/002_seed_world_tenerife.sql`:

1. **Actualizar la misión `tenerife-buggy-teide` (`TFN-08`):**
   - `game_module = 'tenerife-buggy-teide'`
   - Actualizar `short_description` y `description` reflejando el rally 3D de buggies por Las Cañadas del Teide contra las máquinas IA.
   - Mantener `is_repeatable = 1`, `reward_first_time_only = 1` y `status = 'published'`.
2. **Sustituir las antiguas fases provisionales no jugables (`pista-volcanica`, `rocas-volcan`):**
   - Eliminar `pista-volcanica` y `rocas-volcan` de `mission_phases` para `@m_buggy` (nunca tuvieron módulo jugable, siguiendo el mismo patrón seguro de `006_mission_hard_rock_adeje.sql`).
   - Insertar (con `ON DUPLICATE KEY UPDATE`) la fase jugable real:
     - `phase_code`: `'rally-buggy-teide'`
     - `name`: `'Rally Volcánico en Buggy · Las Cañadas'`
     - `description`: `'Elige tu nivel de dificultad y tu buggy, compite contra las máquinas piloto por las pistas del Teide, sigue las señales de curva y cruza los checkpoints hasta la meta.'`
     - `display_order`: `1`
     - `phase_type`: `'skill'`
     - `validation_type`: `'server_challenge'`
     - `config_json`:
       ```json
       {
         "difficulties": ["easy", "normal", "hard", "arcade1993"],
         "buggies": ["merengue-gt", "teide-4x4", "lava-turbo", "arena-drift"],
         "laps": 2,
         "checkpoint_count": 4,
         "rival_count": 3,
         "mineral_count": 10
       }
       ```
     - `fragment_code`: `'BUG-8R3'`
     - `min_duration_seconds`: `20`
     - `status`: `'active'`
3. **Preservar intactos requisitos y recompensas:**
   - Garantizar (`INSERT IGNORE`) que `tenerife-buggy-teide` sigue dependiendo de `tenerife-hard-rock-adeje` y que `tenerife-pico-teide` sigue requiriendo `tenerife-buggy-teide`.
   - Mantener intacta la recompensa `STAMP-TFN-BUGGY` (*Sello Volcánico · Ruta en Buggy*, `phase_id = NULL`).
   - Compatibilidad automática con `/merengue/levels` (`011_admin_mission_unlocks.sql`): en cuanto exista `rally-buggy-teide.html` y se importe `012_mission_buggy_teide.sql`, `WorldService::isModuleInstalled()` marcará automáticamente `TFN-08` como **Jugable**.

---

### 4. DISEÑO DEL VIDEOJUEGO: RALLY DE BUGGIES 16 BITS EN 3D CONTRA MÁQUINAS IA

#### 4.1. Pantalla de entrada con selector de dificultad obligatorio

Nada más cargar el juego (y accesible de nuevo al pulsar *Cambiar nivel / Reiniciar*), se muestra una **pantalla de entrada arcade retro 16 bits** con una demo en vivo del circuito rotando o corriendo en segundo plano (*Attract Mode*), donde el jugador configura su carrera antes de pulsar **`🏁 ¡ARRANCAR RALLY!`**:

1. **Selector de nivel de dificultad (protagonista en la pantalla de entrada):**
   - **Fácil (`easy`) — *Explorador de Las Cañadas*:**
     - Reloj de checkpoints generoso (`+28 s` por sector, inicio `42 s`).
     - Derrape muy estable y baja penalización fuera de pista.
     - Máquinas IA con velocidad moderada, frenada temprana y trazadas abiertas. Ideal para niños pequeños o primeras vueltas.
   - **Normal (`normal`) — *Piloto del Teide* (seleccionado por defecto):**
     - Equilibrio arcade divertido (`+22 s` por sector, inicio `34 s`).
     - Máquinas IA competitivas con adelantamientos limpios y ritmo constante.
   - **Difícil (`hard`) — *Desafío Volcánico*:**
     - Checkpoints ajustados (`+18 s` por sector, inicio `28 s`).
     - Máquinas IA rápidas, uso activo de turbo en rectas y mejor aprovechamiento del vértice en horquillas.
   - **Arcade 1993 (`arcade1993`) — *Experto MAME*:**
     - Tensión fiel a recreativa clásica (`+15 s` por sector, inicio `24 s`).
     - Máquinas IA veloces y agresivas, sin *rubber-banding* benévolo, mayor pérdida de tracción en barro/ceniza y exigencia real en el derrape.
2. **Selector rápido de buggy (4 modelos 100% originales con estadísticas reales):**
   - **Merengue GT** *(equilibrado, rojo/crema con distintivo del gorro con merengue de Super Marta World)*.
   - **Teide 4x4** *(máxima tracción en tierra/barro y resistencia en choques, azul volcánico/amarillo)*.
   - **Lava Turbo** *(máxima velocidad punta y potencia de turbo, naranja/negro obsidiana)*.
   - **Arena Drift** *(giro ágil y recarga rápida de turbo al derrapar, verde turquesa/dorado)*.
3. **Regla clara, justa y positiva para superar la misión:**
   - **Cualquier dificultad elegida permite completar la fase y obtener el sello** si el jugador cruza la meta completando todos los checkpoints antes de agotarse el reloj y finaliza dentro del objetivo de carrera (**en Fácil: completar la carrera a tiempo en cualquier posición; en Normal/Difícil/Arcade 1993: terminar en el podio `1º–3º` o batir al menos a 1 máquina IA**, con bonificación extra de puntuación por terminar `1º` y por jugar en niveles superiores).
   - Si se agota el tiempo o no se cumple el objetivo, mostrar pantalla motivadora (*«¡Gran derrape por Las Cañadas! Ajusta la dificultad o vuelve a lanzar el turbo»*) con botones inmediatos de **Reintentar** y **Cambiar dificultad**.

#### 4.2. Motor gráfico 3D retro 16 bits autocontenido (Canvas 2D puro, 60 FPS)

Construye un motor ligero en JavaScript vanilla sobre **HTML5 Canvas** con coordenadas 3D reales `(x, y, z)` y renderizado de estética **SNES 16 bits en 3D**:

- **Resolución interna pixelada retro:** renderizar en un buffer lógico compacto (ej. `480×270` en horizontal / adaptado limpiamente en vertical) reescalado con `imageSmoothingEnabled = false` e `image-rendering: pixelated` para lograr píxeles nítidos de 16 bits con rendimiento constante a 60 FPS incluso en móviles.
- **Modelos 3D *low-poly* de los buggies:**
  - Chasis en polígonos 3D proyectados con sombreado plano direccional (*flat shading* + ordenación por profundidad *painter's algorithm*), jaula antivuelco tubular, alerón trasero, faros, 4 ruedas independientes que giran al tomar curvas y sombra oscura proyectada sobre el suelo (fundamental para leer saltos en rampas).
  - Diferenciación visual clara: el buggy del jugador lleva su casco/gorro rojo con merengue; los **buggies de las máquinas IA** llevan carrocerías metálicas con visor LED luminoso, antena y códigos de unidad (`MK-01`, `MK-02`, `MK-03`, etc.).
- **Ambientación volcánica original de Las Cañadas del Teide:**
  - Paleta vibrante estilo SNES: tierras ocres/rojizas, coladas de basalto negro, pinos canarios verdes, tajinastes, rocas volcánicas *low-poly*, barreras de neumáticos/banderines de rally, arcos de checkpoint iluminados y la silueta majestuosa del **Pico del Teide** visible en el horizonte.
  - Partículas pixeladas reactivas a la superficie: polvo ocre en tierra, salpicaduras oscuras en barro, ceniza volcánica, chispas amarillo-blancas en choques entre buggies y llama azul/dorada al activar el turbo.
  - Marcas de derrape temporales dibujadas sobre el trazado al deslizar.

#### 4.3. Sistema de cámara dual (Isométrica 3D *World Rally* + Trasera Modo 7)

El jugador puede alternar en cualquier momento con la tecla **`C`** o el botón táctil **`📷 CÁMARA`**:

1. **Cámara principal — Vista Isométrica 3D dinámica (homenaje a *World Rally 1993*):**
   - Cámara en perspectiva isométrica 3/4 elevada que sigue al buggy del jugador con suave anticipación (*look-ahead*) en el vector de velocidad para ver las curvas, los rivales y los obstáculos con suficiente margen.
   - Muestra relieve 3D real en rampas, rocas, muros, puentes y los buggies girando en 360° con volumen poligonal.
2. **Cámara alternativa — Trasera 3D estilo SNES Modo 7 / Super FX:**
   - Cámara baja detrás del buggy mirando hacia el horizonte y el volcán, con el trazado fugando en perspectiva, gran sensación de velocidad y lectura frontal de saltos y adelantamientos.

#### 4.4. Física arcade de conducción, derrape y terrenos

- **Paso de física fijo (`fixed timestep` a 60 Hz)** desacoplado del refresco de pantalla (`dt` acotado para evitar saltos tras cambiar de pestaña).
- **Conducción y derrape (*drift*) estilo recreativa:**
  - Dirección responsiva con ángulo de guiñada y ángulo de deslizamiento lateral (*slip angle*) diferenciados.
  - Pulsar **Freno de mano / Derrape** (`Espacio` o botón táctil `🔥 DERRAPE`) al entrar en una curva cerrada hace derrapar la trasera con contravolante asistido suave para encadenar horquillas con estilo *World Rally* sin trompos frustrantes.
  - Realizar derrapes controlados recarga la barra de **Turbo/Nitro** (`Shift` o botón táctil `⚡ TURBO`), además de poder activar flechas/bandas de impulso en el suelo.
- **Terrenos volcánicos diferenciados a lo largo del circuito:**
  1. **Asfalto de montaña:** agarre máximo y velocidad punta alta.
  2. **Tierra / Pista volcánica:** derrape clásico rápido con nube de polvo ocre.
  3. **Arena / Ceniza volcánica:** ligera pérdida de velocidad si se sale de la trazada ideal, derrape largo.
  4. **Barro / Grava húmeda:** agarre reducido y salpicaduras; premia anticipar la curva.
  5. **Bordes fuera de pista:** frenado progresivo y vibración del chasis (sin atascos permanentes).
- **Rampas y saltos 3D:** física vertical `(y, vy, gravedad)` al atravesar rampas volcánicas; durante el vuelo se eleva el buggy sobre su sombra y aterrizar alineado con la pista otorga un pequeño impulso extra.
- **Muestras minerales / Merengues bonus en pista:** pequeños cristales volcánicos e insignias de merengue colocados en trazadas divertidas (recogerlos suma puntos bonus al marcador y recarga un 15% de turbo).

#### 4.5. ADN *World Rally (1993)*: Copiloto visual y Checkpoints contrarreloj

- **Indicador de copiloto anticipado:**
  - El motor analiza la curvatura real del *spline* del circuito varios metros por delante del buggy del jugador.
  - Cuando se aproxima una curva media, cerrada, horquilla, chicane, zona de barro o rampa de salto, muestra en la zona superior central una **señal grande estilo recreativa 1993** (flecha izquierda/derecha/horquilla en amarillo, naranja o rojo parpadeante + icono de salto/barro) acompañada de un pitido corto de aviso sintetizado.
- **Checkpoints con reloj descendente:**
  - **4 arcos de checkpoint** bien visibles repartidos por cada vuelta (más línea de salida/meta).
  - Reloj grande en la parte superior central contando hacia atrás; parpadea en rojo con pitido urgente por debajo de `10 s`.
  - Al cruzar cada arco se dispara el rótulo retro **`CHECKPOINT! +XXs`** y se registra el hito para la telemetría de servidor.

#### 4.6. Máquinas autónomas (IA) conduciendo otros buggies

- En pista compiten simultáneamente el jugador y **3 máquinas IA** (`MK-01`, `MK-02`, `MK-03`, ampliable hasta 5 en dificultades altas si se desea) pilotando sus propios buggies 3D.
- **Sistema de conducción autónoma por *spline* y carriles:**
  - Cada máquina sigue la curva paramétrica del circuito leyendo los próximos nodos de trazada para calcular la velocidad óptima de entrada a curva y frenar/derrapar de forma realista.
  - Dispone de **desplazamiento lateral inteligente (carriles)** para adelantar a otros buggies (jugador u otras máquinas), esquivar rocas/charcos y recuperar la pista sin quedar nunca bloqueada contra muros.
- **3 personalidades claramente distinguibles:**
  - **`MK-01 · CRONOS` (Técnica):** traza los vértices con enorme suavidad y casi no pierde velocidad en barro/curvas cerradas.
  - **`MK-02 · VULCANO` (Agresiva):** busca rebufo, defiende el interior en adelantamientos y empuja en los paralelos.
  - **`MK-03 · SIROCO` (Velocista):** acelera con fuerza en rectas y activa su turbo en las zonas rápidas y rampas.
- **Colisiones buggy-contra-buggy:**
  - Separación elástica sin enganches, transferencia de impulso lateral, chispas y sonido metálico retro.
  - Sistema de **auto-rescate suave** (y botón/tecla `R`) por si cualquier vehículo saliera disparado contra un obstáculo.
- **Honestidad de dificultad:** la velocidad máxima, precisión de frenada y uso de turbo de las máquinas se derivan directamente de la dificultad elegida en la entrada (`easy`, `normal`, `hard`, `arcade1993`).

#### 4.7. Circuito de Las Cañadas del Teide (trazado multi-sector)

Diseña un circuito cerrado emocionante de **2 vueltas** (con variación determinista ligera de ubicación de minerales/obstáculos a partir del `track_seed` del servidor) dividido en **4 sectores icónicos** conectados sin cortes:

1. **Sector 1 — Cañón Polvoriento:** salida en parrilla con las máquinas IA, recta rápida de tierra, primeras curvas abiertas y rampa panorámica.
2. **Sector 2 — Pinar Canario y Barrizal:** tramo revirado entre pinos *low-poly*, horquilla cerrada (aviso rojo de copiloto) y zona de barro/grava.
3. **Sector 3 — Malpaís de Lava:** pistas de ceniza volcánica, chicane entre rocas de basalto y bandas de turbo.
4. **Sector 4 — Recta del Mirador del Teide:** asfalto de montaña rapidísimo con salto final antes del arco de meta y el volcán iluminado al fondo.

#### 4.8. Controles multiplataforma y modo pantalla completa inmersivo móvil (`integrated_fullscreen_ui: true`)

- **Teclado (escritorio):**
  - `↑` / `W`: acelerar (opcionalmente botón o modo auto-acelerar cómodo en móvil).
  - `↓` / `S`: frenar / marcha atrás.
  - `←` / `→` o `A` / `D`: girar izquierda / derecha.
  - `Espacio`: freno de mano / derrape (*drift*).
  - `Shift` / `X`: activar Turbo/Nitro.
  - `C`: alternar cámara (**Isométrica 3D** ↔ **Modo 7 Trasera**).
  - `R`: recolocar buggy en pista.
  - `M`: silenciar / activar audio.
  - `P` / `Esc`: pausa.
- **Gamepad API:** soporte nativo para mandos estándar (stick izquierdo/D-Pad dirección, RT/A acelerar, LT/B freno/derrape, X/RB turbo, Y cambiar cámara).
- **Controles táctiles ergonómicos (móvil y tablet, vertical y horizontal):**
  - Bloque izquierdo: botones grandes `◀` y `▶` (con soporte multitouch fluido y `touch-action: none; user-select: none;`).
  - Bloque derecho: botones **`⛽ GAS`** (con opción de aceleración automática activable para manos pequeñas), **`🔥 DRIFT`** y **`⚡ TURBO`**.
  - Botón discreto superior de **`📷 CAM`** para cambiar entre Isométrica 3D y Modo 7 en un toque.
- **Integración obligatoria de pantalla completa inmersiva (`SMW-GAME-PROTOCOL-1.0`):**
  - Declarar `window.SMWGame.ready({ capabilities: { integrated_fullscreen_ui: true } })`.
  - Escuchar `window.SMWGame.onHostState(fn)` y adaptar proporciones del canvas y controles tanto en `landscape` como en `portrait`.
  - Cuando `mobile_immersive === true`, mostrar dentro de la barra compacta integrada del minijuego los botones `✕ Salir` (`SMWGame.requestExitFullscreen()`), `↻ Reiniciar` (`SMWGame.requestRestart()`) y `🔊 / 🔇` (audio).

#### 4.9. HUD arcade 16-bit y audio procedural SNES (Web Audio API puro)

- **HUD limpio y legible sobre el canvas:**
  - Posición en carrera (`1º/4`), Vuelta (`VUELTA 1/2`), Reloj de Checkpoint (centrado en grande), Avisos de Copiloto (flecha parpadeante bajo el reloj), Velocímetro (`KM/H`) + barra de Turbo, Indicador de cámara activa (`ISO 3D` / `MODO 7`), Muestras recogidas (`💎 4/10`) y **Minimapa** compacto en esquina mostrando el trazado, el jugador (punto destacado) y las máquinas IA.
- **Audio sintético chiptune estilo SNES (Web Audio API puro, inicializado tras la primera interacción del usuario):**
  - Motor dinámico cuya frecuencia y armónicos varían suavemente con las RPM y los cambios de marcha simulados.
  - Ruido filtrado de derrape diferenciado (gravilla/tierra/asfalto), impacto metálico en choques, zumbido ascendente del turbo, silbido de salto y golpe de aterrizaje.
  - Pitidos de cuenta atrás (`3 - 2 - 1 - ¡YA!`), alerta aguda de copiloto, aviso de `< 10 s`, fanfarria de checkpoint y melodía alegre de podio/victoria.
  - Música arcade *chiptune* de fondo en bucle (estilo rally SNES de 16 bits) con botón de silencio `🔊 / 🔇` siempre accesible.

---

### 5. PROTOCOLO `SMW-GAME-PROTOCOL-1.0` Y VALIDACIÓN EN SERVIDOR

#### 5.1. Generación del reto en servidor (`GameChallengeRegistry::createChallenge`)

Registrar `'tenerife-buggy-teide'` en `html/smw_core/app/Services/GameChallengeRegistry.php` para la fase `'rally-buggy-teide'`:

- Leer límites seguros desde `$phaseConfig`:
  - `allowed_difficulties`: `['easy', 'normal', 'hard', 'arcade1993']`
  - `allowed_buggies`: `['merengue-gt', 'teide-4x4', 'lava-turbo', 'arena-drift']`
  - `laps`: `2` (acotado `1..3`)
  - `checkpoint_count`: `4` (acotado `3..6`)
  - `rival_count`: `3` (acotado `2..5`)
  - `mineral_count`: `10` (acotado `6..14`)
- Generar en servidor:
  - `track_seed`: entero aleatorio (`random_int(1000, 999999)`).
  - `difficulty_rules`: tabla oficial con tiempos iniciales, bonus de checkpoint y posición objetivo por dificultad (`easy`: cualquier posición a tiempo; `normal`: top 3; `hard`: top 2; `arcade1993`: top 2 o victoria con bonus máximo).
  - `checkpoint_ids`: lista ordenada de IDs de checkpoints esperados por vuelta (ej. `l1-cp1`..`l2-cp4` + `finish`).
  - `minerals`: lista de IDs (`min-1`..`min-10`) colocados de forma determinista con `track_seed`.
  - `rivals`: lista oficial de máquinas IA (`mk-01`, `mk-02`, `mk-03`) con su personalidad asignada.
- Enviar en `client_payload` los parámetros necesarios para construir la carrera y guardar en `server_secret` los IDs esperados, reglas de dificultad y umbrales mínimos de tiempo.

#### 5.2. Validación anti-trampas en servidor (`GameChallengeRegistry::validateSubmission`)

Al terminar la carrera, `rally-buggy-teide.html` envía `window.SMWGame.submitPhase(submission)` con:

```json
{
  "difficulty": "normal",
  "buggy_id": "merengue-gt",
  "camera_used": "iso3d",
  "completed": true,
  "finish_position": 1,
  "total_racers": 4,
  "laps_completed": 2,
  "checkpoints_passed": ["l1-cp1", "l1-cp2", "l1-cp3", "l1-cp4", "l2-cp1", "l2-cp2", "l2-cp3", "l2-cp4", "finish"],
  "minerals_collected": ["min-1", "min-3", "min-5"],
  "elapsed_ms": 68400,
  "time_remaining_ms": 14200,
  "drift_seconds": 11.4,
  "turbo_uses": 5,
  "rivals_beaten": 3,
  "lap_times_ms": [35100, 33300]
}
```

Validaciones obligatorias en servidor:

1. `difficulty` pertenece a `allowed_difficulties` y `buggy_id` pertenece a `allowed_buggies`.
2. `completed === true`, `laps_completed === $laps`, y `checkpoints_passed` contiene en orden todos los `checkpoint_ids` exigidos en `server_secret` (sin duplicados fraudulentos).
3. Coherencia temporal realista:
   - `elapsed_ms >= $minRealisticMs` (ej. mínimo `20000 ms` para 2 vueltas, evitando envíos instantáneos falsificados).
   - Suma de `lap_times_ms` coherente con `elapsed_ms` (tolerancia razonable de ±2500 ms).
   - `time_remaining_ms > 0` (no cruzó con el tiempo agotado).
4. `finish_position` válido (`1..total_racers`) y cumple la regla de la dificultad elegida (`easy` ≤ `total_racers`, `normal` ≤ 3, `hard` ≤ 2, `arcade1993` ≤ 2).
5. Todos los IDs en `minerals_collected` existen en `server_secret['minerals']` y sin duplicados.
6. **Cálculo de puntuación (`0..100`):**
   - Base por superar la carrera: `60` puntos.
   - Bonus por posición (`1º: +18`, `2º: +12`, `3º: +6`, resto: `+0`).
   - Bonus por dificultad (`easy: +0`, `normal: +6`, `hard: +10`, `arcade1993: +14`).
   - Bonus por muestras minerales recogidas y derrape limpio (hasta `+8`), acotado finalmente a `min(100, $score)`.
   - Devolver feedback positivo y personalizado en español indicando puesto, dificultad y tiempo logrado.

#### 5.3. Integración menor en vistas y soporte

- En `html/smw_core/views/missions/play.php`, añadir en `$phaseBadgeIcon` soporte explícito para `buggy` / `rally` devolviendo `🏎️` antes del fallback de `volcan`.
- Confirmar que no se modifica ningún otro archivo del núcleo salvo `GameChallengeRegistry.php`, `play.php`, `012_mission_buggy_teide.sql`, `002_seed_world_tenerife.sql` y el nuevo archivo `html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html`.

---

### 6. ARQUITECTURA INTERNA DEL ARCHIVO AUTOCONTENIDO (`rally-buggy-teide.html`)

Organiza el código dentro de `rally-buggy-teide.html` en módulos/objetos bien separados y mantenibles (JavaScript vanilla ES2020+ sin dependencias):

1. `CONFIG`: perfiles de las 4 dificultades (`easy`, `normal`, `hard`, `arcade1993`), especificaciones de los 4 buggies y tablas de fricción/agarre de los 5 terrenos.
2. `TrackSystem`: definición de puntos de control del circuito de Las Cañadas, interpolación *Catmull-Rom* suave, cálculo de tangentes/normales/curvatura (para avisos de copiloto), elevaciones/rampas, zonas de terreno, obstáculos y checkpoints.
3. `PhysicsEngine`: bucle fijo a 60 Hz, dinámica de aceleración, dirección, derrape, salto vertical, turbo, colisiones con bordes/obstáculos y colisiones elásticas buggy-vs-buggy.
4. `AIMachineController`: conducción autónoma de las máquinas rivales (`MK-01`, `MK-02`, `MK-03`) con personalidades, elección de carril de adelantamiento, frenado predictivo en curvas y recuperación anti-atasco.
5. `Retro3DRenderer`: proyección 3D real con dos modos de cámara (`ISO_3D` y `MODE7_CHASE`), rasterizado pixelado 16-bit, mallas *low-poly* de buggies y entorno volcánico, sombras proyectadas, marcas de derrape y partículas.
6. `SnesAudioSynth`: sintetizador Web Audio API para motor RPM, derrape, choques, turbo, copiloto, checkpoints y música arcade en bucle.
7. `UIAndInput`: pantalla de entrada con **selector de dificultad** y selección de buggy, HUD retro 16-bit, minimapa, controles teclado + Gamepad + táctiles y gestión completa de `window.SMWGame` (`onInit`, `onHostState`, `onValidationResult`, `integrated_fullscreen_ui: true`).

---

### 7. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN OBLIGATORIA

Antes de dar la tarea por finalizada, verifica explícitamente:

1. **Sintaxis y limpieza:** comprobar `php -l` en todos los archivos PHP tocados (`GameChallengeRegistry.php`, `play.php`) y ausencia de errores de consola JS dentro del iframe sandbox.
2. **Aislamiento CSP:** verificar que `rally-buggy-teide.html` no contiene ningún recurso externo (`http://`, `https://`, CDN, `fetch`, fuentes remotas) y funciona bajo origen opaco `null`.
3. **Selector de dificultad al entrar:** comprobar que al abrir la misión aparece inmediatamente el selector con los 4 niveles (`Fácil`, `Normal`, `Difícil`, `Arcade 1993`) y que cambiar de nivel modifica de forma tangible la velocidad/agresividad de las máquinas IA y los tiempos de checkpoint.
4. **Cámara dual y legibilidad 16-bit:** comprobar que tanto la **Vista Isométrica 3D** (por defecto, estilo *World Rally 1993*) como la **Cámara Trasera Modo 7** (`C` / botón táctil) renderizan a 60 FPS sin parpadeos ni bugs de profundidad, y que los avisos de curva del copiloto se disparan con antelación útil.
5. **Autonomía de las máquinas IA:** verificar que todos los buggies rivales completan las 2 vueltas sin atascarse en paredes ni desaparecer fuera del circuito, adelantando de forma natural.
6. **Flujo completo en Super Marta World:** comprobar inicio de sesión (`/api/v1/game-sessions/start`), superación y validación en servidor (`/api/v1/game-sessions/submit`), entrega del sello `STAMP-TFN-BUGGY`, idempotencia de `012_mission_buggy_teide.sql` y correcta usabilidad en móvil con `integrated_fullscreen_ui: true` (vertical y horizontal).
