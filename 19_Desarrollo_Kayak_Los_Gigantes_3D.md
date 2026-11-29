# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN KAYAK CON DELFINES EN LOS GIGANTES (`TFN-05`)

## Aventura 3D en primera persona estilo 16 bits: escena inicial de embarque en el kayak, travesía guiada con trazado luminoso sobre el agua, 4 cuevas marinas navegables (entrar y salir), minimapa interactivo abajo a la derecha, avistamiento de delfines en libertad e integración completa `SMW-GAME-PROTOCOL-1.0`

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador senior de videojuegos 3D en primera persona sobre HTML5 Canvas (estética retro SNES / Super FX de 16 bits, sin librerías externas), especialista en PHP 8.4/8.5 + MySQL 8, seguridad web y ergonomía táctil infantil**.

Vamos a desarrollar e integrar en **Super Marta World** la cuarta misión jugable del Mundo 1 (**Isla de Tenerife**): **Kayak con delfines en Los Gigantes** (`slug = 'tenerife-kayak-los-gigantes'`, código `TFN-05`, recompensa `STAMP-TFN-KAYAK`).

El corazón de esta misión es un **juego de exploración y navegación en kayak en primera persona y en 3D real** por los **Acantilados de Los Gigantes**:

1. **Empieza en una escena 3D en primera persona donde el personaje se sube al kayak** desde un pequeño embarcadero/caleta volcánica frente a los acantilados.
2. **En el agua se ve claramente dibujado en 3D un trazado con la ruta**, guiando al jugador tramo a tramo por la costa y entrando y saliendo de cada cueva marina.
3. **Abajo a la derecha hay siempre un minimapa** con la costa, la posición/orientación del kayak y **una ruta con 4 cuevas marinas para visitar**.
4. El jugador debe **entrar hasta el interior de cada una de las 4 cuevas y volver a salir** al mar abierto; al completar entrada y salida, **la cueva queda marcada como visitada (`✓`) en el minimapa** y el trazado sobre el agua avanza hacia la siguiente cueva.
5. Durante toda la travesía, **delfines en libertad** nadan, saltan y acompañan al kayak junto a los acantilados con animaciones alegres y avistamiento respetuoso.

Antes de crear o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (estética 16 bits 100% original, prohibición de copiar sprites o marcas protegidas, bienestar emocional y diseño positivo para menores).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (`SMW-GAME-PROTOCOL-1.0`, aislamiento sandbox, fases únicas y modo pantalla completa inmersivo móvil).
- `html/smw_core/games/sdk/smw-game-sdk.js`.
- `html/smw_core/games/missions/tenerife-buggy-teide/rally-buggy-teide.html` (referencia más reciente de motor 3D retro 16 bits en Canvas 2D, minimapa, audio procedural Web Audio API, `integrated_fullscreen_ui: true` y flujo de fase única).
- `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html` (referencia de ambientación marina de Tenerife, controles táctiles y feedback positivo).
- `html/smw_core/database/seeds/002_seed_world_tenerife.sql` y `html/smw_core/database/migrations/012_mission_buggy_teide.sql`.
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
- **Prohibiciones técnicas estrictas:** sin Composer, sin Node.js, sin Vite/Webpack, sin Three.js, sin Babylon.js ni librerías externas, sin CDNs, sin SSH ni Cron.
- **Ubicación obligatoria del minijuego:**
  - Módulo: `tenerife-kayak-los-gigantes`
  - Fase única activa: `kayak-cuevas-delfines`
  - Archivo autocontenido: `html/smw_core/games/missions/tenerife-kayak-los-gigantes/kayak-cuevas-delfines.html`
  - Nota de arquitectura (`GAME_INTEGRATION_PROTOCOL.md` §1.3): al consolidarse en **1 sola fase activa**, entrar a `/worlds/tenerife/missions/tenerife-kayak-los-gigantes/play` lanza directamente el juego sin paso intermedio ni mapa selector adicional.
- **Aislamiento estricto del sandbox (`GameSandboxController`):**
  - Se ejecuta en `<iframe sandbox="allow-scripts" referrerpolicy="no-referrer">` con origen opaco `null`.
  - CSP del servidor:
    `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src 'none'; connect-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none';`
  - **100% autocontenido en un único archivo HTML:** todo el CSS (`<style>`), JavaScript vanilla (`<script>`), motor 3D en primera persona sobre HTML5 Canvas, sprites/texturas procedurales 16-bit y sintetizador de audio (Web Audio API) deben vivir dentro de `kayak-cuevas-delfines.html`.
  - **Prohibido:** `fetch()`, XHR, recursos/fuentes/imágenes externas, dependencia obligatoria de `localStorage` (si se usa para preferencias locales, proteger siempre con `try/catch`), acceso directo a MySQL o cookies.
  - **SDK inyectado automáticamente:** `window.SMWGame` (inyectado por `GameSandboxController` antes de `</head>`; no añadir `<script src="...">`).

---

### 3. BASE DE DATOS Y MIGRACIÓN IDEMPOTENTE (`013_mission_kayak_los_gigantes.sql`)

Crea la migración idempotente **`html/smw_core/database/migrations/013_mission_kayak_los_gigantes.sql`** (MySQL 8, InnoDB, `utf8mb4_unicode_ci`, importable varias veces en phpMyAdmin sin errores) y mantén sincronizado `html/smw_core/database/seeds/002_seed_world_tenerife.sql`:

1. **Actualizar la misión `tenerife-kayak-los-gigantes` (`TFN-05`):**
   - `game_module = 'tenerife-kayak-los-gigantes'`
   - Actualizar `short_description` y `description` reflejando la aventura 3D en primera persona en kayak por Los Gigantes, siguiendo la ruta sobre el agua para entrar y salir de las 4 cuevas marinas junto a los delfines en libertad.
   - Mantener `is_repeatable = 1`, `reward_first_time_only = 1` y `status = 'published'`.
2. **Sustituir las antiguas fases provisionales no jugables (`remada-acantilados`, `avistamiento-delfines`):**
   - Eliminar `remada-acantilados` y `avistamiento-delfines` de `mission_phases` para `@m_kayak` (nunca tuvieron módulo jugable, siguiendo el mismo patrón seguro de `006_mission_hard_rock_adeje.sql` y `012_mission_buggy_teide.sql`).
   - Insertar (con `ON DUPLICATE KEY UPDATE`) la fase jugable real única:
     - `phase_code`: `'kayak-cuevas-delfines'`
     - `name`: `'Travesía 3D en Kayak · 4 Cuevas y Delfines'`
     - `description`: `'Sube al kayak en Los Gigantes, sigue el trazado luminoso sobre el agua y el minimapa, entra y sal de las 4 cuevas marinas y avista a los delfines en libertad.'`
     - `display_order`: `1`
     - `phase_type`: `'exploration'`
     - `validation_type`: `'server_challenge'`
     - `config_json`:
       ```json
       {
         "modes": ["calm", "explorer"],
         "kayaks": ["merengue-coral", "atlantico-azul", "sol-canario", "turquesa-wave"],
         "cave_count": 4,
         "dolphin_pod_count": 4,
         "shell_count": 8
       }
       ```
     - `fragment_code`: `'KAY-8R4'`
     - `min_duration_seconds`: `25`
     - `status`: `'active'`
3. **Preservar intactos requisitos y recompensas:**
   - Garantizar (`INSERT IGNORE`) que `tenerife-kayak-los-gigantes` sigue dependiendo de `tenerife-hard-rock-adeje` y que `tenerife-pico-teide` sigue requiriendo `tenerife-kayak-los-gigantes`.
   - Mantener intacta la recompensa `STAMP-TFN-KAYAK` (*Sello Marino · Los Gigantes*, `phase_id = NULL`).
   - Compatibilidad automática con `/merengue/levels` (`011_admin_mission_unlocks.sql`): al existir `kayak-cuevas-delfines.html` e importarse `013_mission_kayak_los_gigantes.sql`, `WorldService::isModuleInstalled()` marcará automáticamente `TFN-05` como **Jugable**.

---

### 4. DISEÑO DEL VIDEOJUEGO: TRAVESÍA 3D EN PRIMERA PERSONA EN KAYAK

#### 4.1. Escena inicial obligatoria: embarque en el kayak en primera persona

La experiencia **debe abrir directamente en el escenario 3D en primera persona** sobre un pequeño **muelle de madera / caleta volcánica de Los Gigantes**, viendo en primer plano:

- Los tablones del embarcadero (o la orilla volcánica) a los pies de la cámara.
- El **kayak amarrado suavemente mecido por el agua cristalina**, con el remo doble apoyado encima.
- Al fondo, los imponentes **Acantilados de Los Gigantes**, el mar Atlántico brillante y el inicio del **trazado luminoso de la ruta sobre el agua** saliendo hacia la primera cueva.

Sobre esta escena 3D viva (sin tapar la vista del kayak) aparece un panel retro ligero de inicio donde el jugador puede:
- Elegir opcionalmente el **color de su kayak** (4 diseños originales: *Merengue Coral*, *Atlántico Azul*, *Sol Canario*, *Turquesa Wave*) y el **modo de navegación** (*Paseo Tranquilo* con oleaje suave —seleccionado por defecto— o *Explorador Atlántico* con corrientes marinas suaves y bonificación de puntos).
- Pulsar **`🛶 ¡SUBIR AL KAYAK!`** (o `Espacio` / `Enter`).

Al pulsar **`¡SUBIR AL KAYAK!`**, se ejecuta una **secuencia cinematográfica interactiva en primera persona (`~3,0 s`, con botón discreto `Saltar` en reintentos)**:
1. **Avance por el muelle (`0,0–1,0 s`):** la cámara camina hacia el borde del embarcadero con ligero balanceo de pasos y sonido de madera/arena.
2. **Bajada y asiento en el kayak (`1,0–2,1 s`):** la cámara inclina ligeramente la vista hacia la bañera del kayak mientras desciende suavemente hasta la altura de sentado (`eyeHeight`), produciendo un balanceo realista de la embarcación y un chapoteo acuático.
3. **Toma del remo y salida (`2,1–3,0 s`):** aparecen en primer plano la **proa del kayak** (del color elegido, con un pequeño distintivo del gorro con merengue de Super Marta World) y el **remo doble en primera persona** (manos/guantes estilizados sujetando la pértiga). El kayak se separa del muelle entrando suavemente sobre el trazado acuático, aparecen con transición limpia el HUD y el **minimapa abajo a la derecha**, y se entrega el control inmediato al jugador.

#### 4.2. Motor gráfico 3D en primera persona autocontenido (Canvas 2D puro, 60 FPS)

Construye un motor 3D ligero en JavaScript vanilla sobre **HTML5 Canvas** con cámara de perspectiva en primera persona `(x, y, z, yaw, pitch, roll)` y estética **16 bits retro (SNES / Super FX)**:

- **Buffer lógico pixelado nítido:** renderizado en resolución interna retro (ej. `480×270` en horizontal, adaptada limpiamente en vertical) reescalado con `imageSmoothingEnabled = false` e `image-rendering: pixelated` para mantener 60 FPS constantes en móvil y escritorio.
- **Proyección 3D real con recorte contra el plano cercano (*near-plane clipping*) y ordenación por profundidad (*painter's algorithm*):**
  - Crucial para que **entrar y navegar dentro de las cuevas 3D no produzca artefactos, polígonos invertidos ni parpadeos** cuando las paredes, techos abovedados y arcos de roca pasan muy cerca de la cámara.
- **Elementos 3D del mundo de Los Gigantes:**
  - **Cielo atlántico y horizonte:** degradado luminoso canario, nubes pixel-art en paralaje angular, sol reflejado sobre el agua y gaviotas planeando en la distancia.
  - **Superficie oceánica 3D animada:** plano de agua con bandas de perspectiva, ondas dinámicas suaves, brillos solares, estela blanca detrás de los remos y espuma rompiendo en la base de los acantilados.
  - **Acantilados de Los Gigantes:** altos paredones de roca volcánica basáltica (tonos pizarra, ocre y basalto oscuro con estrías verticales) bordeando toda la costa oeste.
  - **4 Cuevas Marinas con interior 3D completamente navegable:**
    - Cada cueva es una estructura 3D real empotrada en el acantilado con **boca en arco de piedra**, **paredes laterales**, **techo abovedado**, **cámara interior amplia y legible** (suficiente espacio para girar cómodamente con el kayak sin agobio) y **transición ambiental dinámica** al entrar (oscurecimiento suave del exterior, luz ambiental azul-turquesa reflejada desde el agua, estalactitas *low-poly*, haces de luz cenitales/marinos y un punto central luminoso de descubrimiento).
  - **Cabina/proa en primera persona:**
    - Proa 3D/2.5D del kayak en la parte inferior central que cabecea y balancea con las olas y los giros.
    - **Remo doble animado en primera persona:** al remar hacia delante alterna palada izquierda y derecha sumergiendo cada pala en el agua con salpicaduras pixeladas y gotas; al girar a izquierda/derecha realiza la palada de timón correspondiente.

#### 4.3. Trazado visible de la ruta sobre el agua (guía 3D in-world)

Uno de los elementos centrales de la experiencia es que **en el agua se vea un trazado claro y atractivo con la ruta**:

- **Geometría sobre la superficie del mar (`y = waterY`):**
  - La ruta completa es un *spline* suave que sale del embarcadero, recorre la costa frente a los acantilados, **entra por el centro de cada una de las 4 cuevas, rodea suavemente su interior para marcar la vuelta y sale de nuevo hacia la siguiente cueva**, terminando en la **Boya / Arco de Regreso de Los Gigantes** (cerca del embarcadero o bahía final tras la Cueva 4).
- **Renderizado visual sobre el agua (siempre legible en 3D):**
  - **Tramo activo (hacia y a través de la siguiente cueva pendiente):** línea discontinua luminosa turquesa-dorada flotando sobre las olas, acompañada de **chevrones/flechas animadas que fluyen en la dirección de avance** sobre el agua y pequeñas boyas guía discretas en las bocas de entrada de cada cueva.
  - **Interior de la cueva:** el trazado continúa visible sobre el agua interior con un brillo bioluminiscente turquesa/dorado formando un lazo claro de entrada → centro de la gruta → salida, para que el jugador siempre sepa dónde girar y por dónde salir sin perderse jamás.
  - **Tramos ya completados:** cambian a un trazo azul-esmeralda más suave y semitransparente para conservar la referencia visual del camino recorrido sin competir con el tramo activo.

#### 4.4. Minimapa obligatorio abajo a la derecha (ruta + 4 cuevas con marcado dinámico)

El minimapa es un componente protagonista y **debe mostrarse permanentemente en la esquina inferior derecha** durante la navegación:

- **Ubicación fija y protegida contra solapamientos:**
  - En **escritorio**: esquina inferior derecha (`bottom: 12px; right: 12px`), marco retro 16-bit translúcido oscuro con borde turquesa/crema, tamaño legible (`~148×148 px` a `176×176 px`).
  - En **móvil y tablet (vertical y horizontal)**: permanece **abajo a la derecha** con tamaño compacto legible (`~112–132 px`), diseñando los controles táctiles de forma que **ningún botón táctil tape jamás el minimapa** (ver §4.7).
- **Información renderizada en tiempo real en el minimapa:**
  1. **Mapa topográfico estilizado:** silueta de los Acantilados de Los Gigantes, bahía, embarcadero de salida/llegada y mar abierto.
  2. **Trazado completo de la ruta:** línea continua/discontinua que conecta embarcadero → Cueva 1 → Cueva 2 → Cueva 3 → Cueva 4 → meta, diferenciando visualmente los **tramos pendientes** (dorado/cian brillante) y los **tramos completados** (verde esmeralda suave).
  3. **Las 4 Cuevas claramente numeradas (`1`, `2`, `3`, `4`) con 3 estados visuales inconfundibles:**
     - **Pendiente:** icono de arco de cueva en ámbar/blanco con su número (`1`..`4`); la siguiente cueva sugerida tiene un halo pulsante suave.
     - **Explorando dentro (interior alcanzado, pendiente de salir):** icono pulsante cian luminoso indicando que solo falta salir al mar abierto para cerrarla.
     - **Visitada (entrada + salida completadas):** **se marca claramente en el mapa** con un sello circular verde esmeralda/dorado y un **`✓` bien visible** (más un breve destello de confirmación en el propio minimapa en el instante de salir de la cueva).
  4. **Posición y rumbo del jugador:** flecha/triángulo del kayak actualizado a 60 FPS rotado según el `yaw` actual, con un pequeño cono de visión en primera persona para orientarse de un vistazo.
  5. **Señales de delfines:** pequeñas ondas/iconos sutiles azules cuando una manada de delfines está saltando en las cercanías.

#### 4.5. Las 4 cuevas marinas y máquina de estados obligatoria (Entrar → Interior → Salir)

Diseña **4 cuevas marinas únicas y memorables** incrustadas en los Acantilados de Los Gigantes, cada una con identidad visual y acústica propia:

1. **Cueva 1 — Cueva del Eco Basáltico:** boca amplia y acogedora, columnas de basalto hexagonales y reflejos dorados en el agua. Ideal para aprender a entrar, girar y salir.
2. **Cueva 2 — Gruta de la Luz Turquesa:** abertura natural en el techo de la bóveda por la que cae un haz de sol directo iluminando el agua de color turquesa brillante.
3. **Cueva 3 — Cueva de los Cristales Marinos:** galería algo más profunda con minerales brillantes en tonos violeta/aguamarina y pececillos luminosos nadando bajo la proa.
4. **Cueva 4 — Cueva del Delfín Guardián:** gran bóveda monumental al final de la costa con un mural natural de roca/luz en su fondo y una manada de delfines esperando jubilosos justo al salir de la boca.

**Máquina de estados estricta por cueva (`pending` → `entered` → `deep_reached` → `visited`):**

- **Paso 1 — Entrada (`entered`):** al cruzar el umbral de la boca de la cueva hacia el interior, se registra `entered_at_ms`, cambia la iluminación ambiental a interior de gruta, se activa un ligero eco en el sonido del remo y el HUD muestra: **`Cueva X · Avanza hasta el fondo`**.
- **Paso 2 — Interior alcanzado (`deep_reached`):** al llegar a la zona central/profunda de la cueva (señalizada con un cristal/faro marino flotante brillante y el giro del trazado sobre el agua), se dispara una animación de descubrimiento + chime musical, se registra `deep_reached_at_ms` y el HUD avisa: **`¡Cueva X descubierta! Ahora sal hacia el mar`**.
- **Paso 3 — Salida y marcado en mapa (`visited`):** al cruzar de nuevo la boca de la cueva saliendo hacia mar abierto con `deep_reached === true`:
  - La cueva pasa a estado **`visited`** y se registra `exited_at_ms`.
  - **Queda marcada instantáneamente con `✓` en el minimapa abajo a la derecha** (con animación breve de confirmación).
  - El HUD celebra **`✓ Cueva X/4 visitada`** y actualiza el contador (`Cuevas: X/4`).
  - El trazado luminoso sobre el agua actualiza el tramo activo hacia la siguiente cueva pendiente (o hacia la Boya Final tras completar las 4 cuevas).
- **Flexibilidad anti-frustración:**
  - Aunque el trazado guía en orden natural (`1 → 2 → 3 → 4`), el jugador puede visitar las cuevas en cualquier orden si decide explorar libremente; el trazado sobre el agua apunta siempre a la siguiente cueva pendiente más cercana.
  - Si un jugador entra parcialmente y da marcha atrás sin llegar al fondo, la cueva permanece pendiente y un mensaje amable le anima a entrar un poco más hasta el brillo interior.
- **Finalización de la misión:**
  - Al salir de la **4ª cueva visitada**, los delfines hacen un espectáculo de saltos coordinados junto al trazado final que lleva hasta la **Boya de Meta / Regreso** (corta distancia panorámica de ~200–250 unidades para no alargar innecesariamente el cierre). Al cruzarla (o activar el cierre triunfal en la boya final) se envía la telemetría al servidor con `SMWGame.submitPhase(...)`.

#### 4.6. Delfines en libertad y fauna positiva (identidad `TFN-05`)

- **4 manadas de delfines en libertad** situadas en las zonas de mar abierto entre cuevas y frente a la salida de la Cueva 4.
- **Animación 3D/sprite 16-bit expresiva:**
  - Delfines originales (grises azulados con vientre claro) que describen arcos fluidos saliendo del agua, girando suavemente en el aire y zambulléndose con columna de espuma blanca y ondas concéntricas en la superficie.
  - Nadan acompañando paralelamente al kayak durante unos segundos cuando el jugador se acerca despacio y con respeto.
- **Mecánica de avistamiento amigable (`🐬 Delfines`):**
  - Cuando un delfín está a distancia cercana y dentro del campo de visión del jugador en primera persona, aparece un discreto indicador positivo (y/o el botón/tecla **`📷 AVISTAR`** / `Espacio` para saludar/fotografiar, registrándose también automáticamente si el jugador navega tranquilo junto a la manada durante ~1,5 s).
  - Cada manada avistada reproduce alegres silbidos/clics sintéticos de delfín, suma **`🐬 X/4`** en el HUD y otorga puntos bonus en la validación de servidor.
- **Coleccionables opcionales en la ruta:** 8 **conchas doradas / insignias de merengue flotantes** colocadas a lo largo de la ruta y dentro de las cuevas para incentivar una navegación divertida y sumar puntuación extra.

#### 4.7. Física del kayak, colisiones suaves, controles multiplataforma y modo inmersivo móvil

- **Física acuática agradable y fácil de dominar (`fixed timestep` a 60 Hz):**
  - Aceleración por impulsos suaves de remada (mantener `↑`/`W` o botón `🛶 REMAR` ejecuta paladas rítmicas continuas; soltar mantiene un deslizamiento fluido con rozamiento hidráulico realista).
  - Giro suave y responsivo (`←`/`→` o `A`/`D`), incluso casi en parado para facilitar dar la vuelta cómodamente dentro de las cuevas.
  - Marcha atrás (`↓`/`S` o botón `▼`) para maniobrar sin dificultad si se acerca demasiado a una roca.
  - **Colisiones deslizantes (nunca quedarse atascado):** chocar contra un acantilado o pared de cueva desliza suavemente el casco a lo largo de la tangente de la pared con un pequeño sonido amortiguado y vibración ligera; además, tecla `R` (o botón discreto `↻`) permite reorientar el kayak hacia el trazado del agua si el jugador se desorienta.
- **Controles de escritorio (teclado + ratón opcional):**
  - `↑` / `W`: remar hacia delante (paladas alternas izquierda/derecha).
  - `↓` / `S`: frenar / remar marcha atrás.
  - `←` / `→` o `A` / `D`: girar izquierda / derecha.
  - `Espacio` / `E`: saludo / foto a delfines (cuando hay delfines cerca) o palada de impulso suave.
  - `R`: alinear suavemente con la ruta sobre el agua.
  - `M`: silenciar / activar sonido.
  - `P` / `Esc`: pausa.
- **Controles táctiles ergonómicos (SIN tapar el minimapa abajo a la derecha):**
  - Diseño responsive específico para móvil y tablet (vertical y horizontal) con `touch-action: none; user-select: none;`:
    - **Esquina inferior izquierda:** controles de timón **`◀`** y **`▶`** (grandes y cómodos para el pulgar izquierdo).
    - **Zona derecha-media / centro-derecha (encima o a la izquierda del minimapa, con separación clara):** botón grande **`🛶 REMAR`** y botón compacto **`▼ ATRÁS`** (más botón contextual **`🐬 AVISTAR`** cuando hay delfines a la vista).
    - **Esquina inferior derecha (100% libre y visible siempre):** el **minimapa** con la ruta y las 4 cuevas.
- **Integración obligatoria de pantalla completa inmersiva (`SMW-GAME-PROTOCOL-1.0`):**
  - Declarar `window.SMWGame.ready({ capabilities: { integrated_fullscreen_ui: true } })`.
  - Escuchar `window.SMWGame.onHostState(fn)` para adaptar proporciones del canvas, HUD, controles táctiles y tamaño del minimapa en `landscape` y `portrait`.
  - Cuando `mobile_immersive === true`, mostrar en la barra superior compacta del juego los botones `✕ Salir` (`SMWGame.requestExitFullscreen()`), `↻ Reiniciar` (`SMWGame.requestRestart()`) y `🔊 / 🔇` (audio).

#### 4.8. HUD limpio 16-bit y audio procedural marino (Web Audio API puro)

- **HUD superior compacto (no intrusivo, dejando el centro 3D limpio):**
  - Progreso de cuevas: **`🕳️ Cuevas: 2/4`** (con 4 pequeños indicadores visuales rápidos).
  - Avistamiento de delfines: **`🐬 3/4`**.
  - Conchas/merengues recogidos: **`🐚 5/8`**.
  - Cronómetro de travesía + indicador contextual de objetivo breve bajo la barra superior (ej. *«Sigue el trazado hacia la Cueva 2»*, *«Entra hasta el interior de la cueva»*, *«¡Sal de la cueva para marcarla en el mapa!»*).
- **Audio sintético Web Audio API (100% procedural, inicializado tras la primera interacción):**
  - Chapoteo rítmico suave al sumergir la pala (ruido rosa/blanco filtrado paso banda diferente para palada izquierda/derecha).
  - Ambiente suave de oleaje atlántico en mar abierto que muta a **resonancia/eco cavernoso** al entrar dentro de cualquiera de las 4 cuevas.
  - Sonido de pasos en madera y chapoteo de embarque durante la escena inicial.
  - Silbidos y clics alegres sintetizados cuando saltan o se avistan delfines.
  - Acorde cristalino al alcanzar el interior de la cueva, fanfarria luminosa al salir y marcarla en el minimapa, y melodía alegre 16-bit al completar las 4 cuevas y cruzar la boya final.
  - Música ambiental/arcade suave en bucle estilo 16-bit tropical/marino con botón `🔊 / 🔇` siempre accesible.

---

### 5. PROTOCOLO `SMW-GAME-PROTOCOL-1.0` Y VALIDACIÓN EN SERVIDOR

#### 5.1. Generación del reto en servidor (`GameChallengeRegistry::createChallenge`)

Registrar `'tenerife-kayak-los-gigantes'` en `html/smw_core/app/Services/GameChallengeRegistry.php` para la fase `'kayak-cuevas-delfines'`:

- Leer configuración segura desde `$phaseConfig`:
  - `allowed_modes`: `['calm', 'explorer']`
  - `allowed_kayaks`: `['merengue-coral', 'atlantico-azul', 'sol-canario', 'turquesa-wave']`
  - `cave_count`: `4` (acotado exactamente a `4` por diseño de la etapa)
  - `dolphin_pod_count`: `4` (acotado `3..5`)
  - `shell_count`: `8` (acotado `6..12`)
- Generar en servidor:
  - `route_seed`: entero aleatorio (`random_int(1000, 999999)`).
  - `caves`: lista oficial de las 4 cuevas con `id` (`cave-1`, `cave-2`, `cave-3`, `cave-4`), `name`, y parámetros/orden sugerido.
  - `dolphin_pods`: lista de IDs (`pod-1`..`pod-4`).
  - `shells`: lista de IDs (`shell-1`..`shell-8`).
  - `min_realistic_ms`: `25000` (coherente con `min_duration_seconds = 25`, impidiendo envíos instantáneos falsificados).
- Enviar `client_payload` al cliente para construir la travesía y guardar en `server_secret` los IDs exactos de las 4 cuevas, manadas de delfines, conchas, modos/kayaks válidos y tiempo mínimo realista.

#### 5.2. Telemetría y validación anti-trampas en servidor (`GameChallengeRegistry::validateSubmission`)

Durante la partida, enviar actualizaciones periódicas con `window.SMWGame.sendProgress("Cuevas 2/4 · Delfines 2/4")`.

Al completar las 4 cuevas (entrada + interior + salida) y cruzar la boya final, `kayak-cuevas-delfines.html` envía `window.SMWGame.submitPhase(submission)` con:

```json
{
  "route_seed": 482910,
  "mode": "calm",
  "kayak_id": "merengue-coral",
  "boarded_kayak": true,
  "caves_visited": [
    { "id": "cave-1", "entered_at_ms": 14200, "deep_reached_at_ms": 19500, "exited_at_ms": 26100 },
    { "id": "cave-2", "entered_at_ms": 38400, "deep_reached_at_ms": 44100, "exited_at_ms": 51200 },
    { "id": "cave-3", "entered_at_ms": 64900, "deep_reached_at_ms": 71300, "exited_at_ms": 79800 },
    { "id": "cave-4", "entered_at_ms": 94200, "deep_reached_at_ms": 100500, "exited_at_ms": 108900 }
  ],
  "dolphins_spotted": ["pod-1", "pod-2", "pod-3", "pod-4"],
  "shells_collected": ["shell-1", "shell-2", "shell-4", "shell-6"],
  "finish_reached": true,
  "elapsed_ms": 122400
}
```

Validaciones obligatorias en servidor:

1. `route_seed` coincide exactamente con `server_secret['route_seed']`.
2. `mode` pertenece a `allowed_modes`, `kayak_id` pertenece a `allowed_kayaks`, `boarded_kayak === true` y `finish_reached === true`.
3. **Verificación estricta de las 4 cuevas (entrada + interior + salida):**
   - Deben estar presentes las **4 cuevas exactas** definidas en `server_secret['caves']`, sin duplicados ni IDs inventados.
   - Para cada cueva, validar la secuencia cronológica realista:
     - `entered_at_ms >= 2000`
     - `deep_reached_at_ms > entered_at_ms + 800` (el jugador navegó realmente hasta el interior)
     - `exited_at_ms > deep_reached_at_ms + 800` (el jugador salió realmente de la cueva)
     - `exited_at_ms <= elapsed_ms + 1000`
   - No puede haber dos cuevas visitadas simultáneamente con intervalos imposibles solapados.
4. **Coherencia temporal:**
   - `elapsed_ms >= $minRealisticMs` (mínimo `25000 ms`) y `<= 45 * 60 * 1000`.
5. **Delfines y conchas verificados:**
   - Cada ID en `dolphins_spotted` existe en `server_secret['dolphin_pods']` sin duplicados.
   - Cada ID en `shells_collected` existe en `server_secret['shells']` sin duplicados.
6. **Cálculo de puntuación (`0..100`):**
   - Base por embarcar, completar las 4 cuevas (entrar y salir) y cruzar la meta: `65` puntos.
   - Bonus por delfines avistados: hasta `+18` proporcional a `validDolphins / totalDolphins`.
   - Bonus por conchas/merengues recogidos: hasta `+10` proporcional a `validShells / totalShells`.
   - Bonus por modo `explorer`: `+7` (en `calm`, hasta `+4` extra por buena exploración/velocidad), acotado a `min(100, $score)`.
   - Devolver mensaje de feedback positivo en español resumiendo cuevas visitadas (`4/4`), delfines avistados, tiempo y puntuación.

#### 5.3. Integración menor en vistas y soporte

- Verificar `html/smw_core/views/missions/play.php`: la línea que comprueba `str_contains($code, 'delfin') || str_contains($code, 'kayak')` ya devuelve `🐬` para `kayak-cuevas-delfines` (confirmar que funciona sin romper nada).
- Confirmar que los únicos archivos creados/modificados son:
  - `html/smw_core/games/missions/tenerife-kayak-los-gigantes/kayak-cuevas-delfines.html` (nuevo)
  - `html/smw_core/database/migrations/013_mission_kayak_los_gigantes.sql` (nuevo)
  - `html/smw_core/database/seeds/002_seed_world_tenerife.sql` (actualizado)
  - `html/smw_core/app/Services/GameChallengeRegistry.php` (actualizado)
  - `html/smw_core/CHANGELOG.md` (entrada de versión actualizada)

---

### 6. ARQUITECTURA INTERNA DEL ARCHIVO AUTOCONTENIDO (`kayak-cuevas-delfines.html`)

Organiza el código dentro de `kayak-cuevas-delfines.html` en módulos JavaScript vanilla ES2020+ bien desacoplados y fáciles de mantener:

1. `CONFIG`: paletas 16-bit de Los Gigantes, configuración de los 4 kayaks, modos (`calm`, `explorer`), constantes físicas del agua y parámetros de cámara en primera persona.
2. `WorldGeometry`: definición del embarcadero/caleta de inicio, línea de costa y paredones 3D de Los Gigantes, las **4 cuevas marinas 3D navegables** (boca, paredes, bóveda, cámara interior, punto de entrada/profundidad/salida y volumen de colisión), ruta *spline* completa sobre el agua y boya de meta.
3. `BoardingCutscene`: controlador de la escena inicial en primera persona sobre el muelle y la animación fluida de embarque hasta sentarse en el kayak y agarrar el remo.
4. `KayakPhysics`: bucle fijo a 60 Hz con impulso de remada alterna, giro ágil, inercia acuática, balanceo de olas, colisiones deslizantes anti-atasco contra rocas y paredes de cuevas, y máquina de estados de las 4 cuevas (`pending` → `entered` → `deep_reached` → `visited`).
5. `MarineLifeSystem`: gestión de las 4 manadas de delfines (trayectorias de nado paralelo, saltos parabólicos, salpicaduras, detección de avistamiento respetuoso), gaviotas y conchas/merengues flotantes.
6. `FirstPerson3DRenderer`: motor 3D de perspectiva en Canvas 2D pixelado 16-bit con *near-plane clipping*, renderizado de mar animado, **trazado luminoso 3D de la ruta sobre el agua**, acantilados, interiores de cuevas con transición lumínica/niebla de profundidad, delfines, partículas de espuma y **proa del kayak + remo doble animado en primera persona**.
7. `MinimapRenderer`: módulo dedicado al **minimapa fijo abajo a la derecha** (costa, ruta con tramos activos/completados, 4 cuevas con estados `1..4` / explorando / `✓` visitada, cono de dirección del kayak y señales de delfines).
8. `OceanAudioSynth`: sintetizador Web Audio API para embarque, remadas alternas, olas, eco de cueva, silbidos de delfín, descubrimiento de cueva, marcado en mapa y melodía 16-bit.
9. `UIAndSMWBridge`: overlay inicial sobre el muelle, HUD compacto, controles teclado + táctiles sin solapamiento con el minimapa, y puente completo `window.SMWGame` (`ready`, `onInit`, `onHostState`, `sendStarted`, `sendProgress`, `submitPhase`, `onValidationResult`, `integrated_fullscreen_ui: true`).

---

### 7. CRITERIOS DE ACEPTACIÓN Y VERIFICACIÓN OBLIGATORIA

Antes de dar la tarea por finalizada, verifica explícitamente:

1. **Sintaxis y limpieza:** comprobar `php -l` en `GameChallengeRegistry.php` y confirmar ausencia total de errores JS en consola dentro del iframe sandbox.
2. **Aislamiento CSP:** verificar que `kayak-cuevas-delfines.html` no contiene ningún recurso externo (`http://`, `https://`, CDN, `fetch`, fuentes remotas) y funciona perfectamente bajo origen opaco `null`.
3. **Escena inicial de embarque:** comprobar que el juego abre viendo el kayak desde el muelle/orilla y que al iniciar reproduce claramente la secuencia en primera persona en la que el personaje se sube al kayak, agarra el remo y sale hacia la ruta.
4. **3D en primera persona y trazado sobre el agua:** verificar que la cámara 3D rinde a 60 FPS sin bugs de recorte (*clipping*) al entrar/salir de las cuevas, que el remo y la proa reaccionan a las paladas y que el trazado de la ruta se ve claramente sobre la superficie del agua en todo el recorrido (incluido el lazo interior de cada cueva).
5. **Entrar y salir de las 4 cuevas + Minimapa abajo a la derecha:** comprobar que cada una de las 4 cuevas exige entrar hasta su interior y volver a salir para quedar **marcada con `✓` en el minimapa inferior derecho**, actualizando el tramo activo del agua y del minimapa, sin que el kayak se quede nunca bloqueado contra las paredes de la cueva.
6. **Delfines y controles móviles:** comprobar que los delfines nadan y saltan en libertad junto a la ruta con avistamiento positivo, y que en móvil (`portrait` y `landscape` con `integrated_fullscreen_ui: true`) los controles táctiles permiten remar y girar con comodidad sin tapar el minimapa abajo a la derecha.
7. **Flujo completo en Super Marta World:** comprobar `013_mission_kayak_los_gigantes.sql` (idempotente), inicio de sesión (`/api/v1/game-sessions/start`), validación estricta de las 4 cuevas en servidor (`/api/v1/game-sessions/submit`), entrega del sello `STAMP-TFN-KAYAK` y despliegue claro por SFTP + phpMyAdmin.
