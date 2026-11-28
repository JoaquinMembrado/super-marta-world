# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN HOTEL HARD ROCK (PARTE 2)
## Minijuego 1: Pin-Pon en la Terraza (`tenerife-hard-rock/ping-pong.html`)

---

### 1. ROL Y CONTEXTO

Actúa como desarrollador senior de videojuegos HTML5 Canvas 2D (estética retro 16 bits), arquitecto PHP 8.4/8.5 y especialista en seguridad web y UX móvil.

Vamos a desarrollar el **primer minijuego jugable** de la misión **Hotel Hard Rock (Adeje)** (`tenerife-hard-rock-adeje`, fase `ping-pong`) dentro de **Super Marta World**: **Pin-Pon en la Terraza**.

Debes trabajar sobre la base existente y sobre lo implementado en la Parte 1 (`03_Desarrollo_Hotel_Hard_Rock_Plano_e_Integracion.md`). Antes de escribir código, inspecciona:

- `0_fase.md` (estética 16 bits original, propósito positivo y bienestar para menores).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (`SMW-GAME-PROTOCOL-1.0`).
- `html/smw_core/games/sdk/smw-game-sdk.js`.
- `html/smw_core/games/missions/tenerife-airport/index.html` (como referencia de calidad visual, responsive móvil, pantalla completa inmersiva `integrated_fullscreen_ui: true`, controles táctiles ergonómicos e integración del SDK).
- `html/smw_core/app/Services/GameChallengeRegistry.php`.
- `html/smw_core/app/Services/GameSessionService.php`.
- `html/smw_core/app/Controllers/GameSandboxController.php`.

---

### 2. ENTORNO REAL Y RESTRICCIONES DEL SANDBOX

- **Ubicación obligatoria del minijuego:**
  `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html`
- **Aislamiento estricto (`GameSandboxController`):**
  - Se ejecuta dentro de `<iframe sandbox="allow-scripts" referrerpolicy="no-referrer">` con origen opaco `null`.
  - CSP aplicada por servidor:
    `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src 'none'; connect-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none';`
  - **100% autocontenido en un único archivo HTML:** todo el CSS (`<style>`), JavaScript (`<script>`), gráficos (Canvas 2D / SVG inline / pixel art procedural) y audio (Web Audio API sintético opcional) deben estar dentro de `ping-pong.html`.
  - **Prohibido:** `fetch()`, XHR, CDNs, fuentes externas, imágenes externas, `localStorage` obligatorio (en origen opaco puede fallar; capturar siempre cualquier acceso si existiera), acceso directo a MySQL o cookies.
  - **Sin Composer, sin Node.js, sin compilación.**
- **SDK inyectado automáticamente:** `window.SMWGame` (no cargar manualmente `<script src="...smw-game-sdk.js">`; lo inyecta `GameSandboxController` antes de `</head>`).

---

### 3. REQUISITOS FUNCIONALES DEL JUEGO DE PIN-PON

#### 3.1. Pantalla previa de configuración del partido (obligatoria)

Antes de iniciar el partido (y accesible de nuevo al reiniciar), el jugador debe poder configurar libremente:

1. **Nivel de contrincante (IA del resort) — 3 niveles claramente diferenciados:**
   - **Fácil (`easy`) — *Toby el Socorrista*:**
     - Velocidad de desplazamiento moderada, menor precisión en devoluciones, devuelve pelotas cómodas al centro y comete pequeños errores naturales. Ideal para niños pequeños o primeras partidas.
   - **Normal (`normal`) — *Lola la DJ del Resort*:**
     - Velocidad equilibrada, busca ángulos moderados, devuelve con ritmo constante y aporta un partido entretenido y justo.
   - **Difícil / Pro (`pro`) — *Rocío la Campeona del Resort*:**
     - Reacción rápida, aplica efecto lateral (*spin*) y cambios de ritmo, exige buena colocación y anticipación.
2. **Duración del partido — selector obligatorio de puntos objetivo:**
   - **5 puntos** (partido rápido).
   - **7 puntos** (partido estándar, seleccionado por defecto).
   - **11 puntos** (partido oficial completo).
3. **Regla clara de victoria:**
   - Gana quien alcance primero los puntos seleccionados (`5`, `7` u `11`).
   - En caso de empate a `objetivo - 1` (ej. 4-4, 6-6 o 10-10), se activa **«¡Igualados! Ventaja de 2 puntos»** con un límite máximo amable de `objetivo + 3` (ej. 8, 10 o 14) para mantener la emoción sin alargar el partido indefinidamente.
   - **Cualquier combinación válida** (cualquier dificultad + 5, 7 u 11 puntos) permite superar la fase al ganar el partido; elegir mayor dificultad o partidos más largos otorga bonificación de puntuación (hasta 100/100) y orgullo en el marcador personal.

#### 3.2. Estética 16-bit y ambientación Hotel Hard Rock (Adeje)

- **Escenario en Canvas 2D (60 FPS):**
  - Vista **pseudo-3D en perspectiva desde detrás del jugador** (estilo arcade clásico de 16 bits), mirando hacia una mesa de pin-pon turquesa/azul marino con líneas blancas nítidas y red translúcida pixelada.
  - Entorno del resort alrededor de la mesa: tarima de madera soleada, destellos de la piscina turquesa, palmeras meciéndose suavemente con la brisa, sombrillas de colores, silueta de una de las torres del hotel al fondo y cielo atlántico luminoso.
  - **Personajes originales:**
    - Jugador en primer plano/raqueta con detalle del **gorro rojo con merengue** o distintivo de Super Marta World.
    - Contrincante de la IA visible al otro lado de la mesa con sprite pixel art original diferente según el nivel elegido (*Toby*, *Lola* o *Rocío*), con animaciones de golpeo y reacción alegre/sorprendida al anotar puntos.
- **Claridad visual de la física:**
  - **Sombra proyectada de la pelota sobre la mesa** en todo momento (fundamental para percibir altura y punto de bote en perspectiva pseudo-3D).
  - Estela luminosa sutil en golpes fuertes o con efecto (*smash* / *spin*), destello en el punto de bote sobre la mesa y ligera vibración de la red si la pelota roza.
  - Efectos visuales festivos en pixel art al ganar un punto o el partido (confeti, estrellas, cartel retro `¡PUNTO!`, `¡SAQUE!`, `¡VICTORIA!`).

#### 3.3. Mecánica de juego y física agradable

- **Saque alterno:** Alternancia cada 2 puntos (o cada 1 punto en empate/ventaja), con indicación visual clara de quién saca y botón/toque para lanzar el saque del jugador.
- **Movimiento y golpeo:**
  - La raqueta del jugador se mueve con fluidez a lo ancho (y leve profundidad automática o ajuste de timing) para devolver la pelota cuando entra en la zona de golpeo.
  - **Efecto (*spin*) y ángulo:** Golpear en el borde de la raqueta o mientras la raqueta se desplaza lateralmente dirige la pelota hacia las esquinas e imprime una curva visible y controlable.
  - **Golpe potente (*Smash / Efecto*):** Botón dedicado (o tecla `Espacio` / `↑`) cuando la pelota está en la zona óptima para devolver un golpe más rápido y brillante, con ventana generosa pensada para resultar divertida y satisfactoria.
- **Balance de dificultad honesto y positivo:**
  - Ningún nivel debe hacer trampas ni teletransportarse.
  - La IA se mueve con velocidad máxima y tiempo de reacción reales ajustados a `easy`, `normal` o `pro`, manteniendo peloteos fluidos y divertidos.
  - En caso de perder el partido, mostrar un mensaje positivo y motivador (*«¡Gran partido! ¿Probamos otra revancha o ajustamos el nivel?»*) con opción inmediata de revancha o cambiar dificultad/puntos, sin castigos ni mensajes negativos.

#### 3.4. Controles multiplataforma y modo inmersivo móvil (`integrated_fullscreen_ui: true`)

- **Teclado (escritorio):**
  - `←` / `→` o `A` / `D`: mover raqueta.
  - `Espacio` / `↑` / `W`: sacar / golpe potente (*smash*).
  - `P` / `Esc`: pausa.
- **Táctil (móvil y tablet, vertical y horizontal):**
  - **Arrastre táctil directo** en el canvas o en una banda táctil inferior ergonómica (el dedo nunca tapa la pelota gracias a un ligero desplazamiento visual).
  - **Botones táctiles opcionales** (`◀`, `▶` y `⚡ GOLPE / SACAR`) con `touch-action: none` y `user-select: none` para cero desplazamientos accidentales de pantalla.
- **Modo pantalla completa inmersivo en móvil:**
  - Declarar `window.SMWGame.ready({ capabilities: { integrated_fullscreen_ui: true } })`.
  - Escuchar `window.SMWGame.onHostState(fn)` y adaptar el HUD automáticamente para portrait y landscape.
  - Cuando `mobile_immersive === true`, mostrar dentro de la barra compacta del minijuego los botones integrados:
    - `✕ Salir` -> `window.SMWGame.requestExitFullscreen()`
    - `↻ Reiniciar` -> `window.SMWGame.requestRestart()`
    - `🔊 / 🔇` -> activar/silenciar audio Web Audio API.

#### 3.5. Audio retro 16-bit opcional (Web Audio API puro)

- Sintetizador ligero sin archivos externos (inicializado únicamente tras la primera interacción del usuario para cumplir políticas de autoplay):
  - Sonido seco y agradable de raqueta (`ping`) y bote en mesa (`pong`), toque de red, pitido de punto a favor/en contra y fanfarria alegre de victoria.
  - Botón de silencio accesible en todo momento.

---

### 4. PROTOCOLO `SMW-GAME-PROTOCOL-1.0` Y VALIDACIÓN EN SERVIDOR

Implementa el ciclo completo entre `ping-pong.html` y `html/smw_core/app/Services/GameChallengeRegistry.php`:

#### 4.1. Generación del reto en servidor (`createChallenge`)

Para `gameModule === 'tenerife-hard-rock'` y `phaseCode === 'ping-pong'`:

- Leer límites desde `$phaseConfig` con valores por defecto seguros:
  - `allowed_difficulties`: `['easy', 'normal', 'pro']`
  - `allowed_target_scores`: `[5, 7, 11]`
  - `deuce_max_extra`: `3`
  - `match_seed`: entero/token aleatorio generado con `random_int()`
- Devolver en `client_payload`:
  - `mode`: `'ping-pong'`
  - `title`: `'Pin-Pon en la Terraza'`
  - `instructions`: texto claro en español
  - `allowed_difficulties`, `allowed_target_scores`, `deuce_max_extra`, `match_seed`
- Guardar en `server_secret` esos mismos parámetros esperados para validar la telemetría del partido.

#### 4.2. Telemetría enviada al ganar (`SMWGame.submitPhase(submission)`)

Cuando el jugador gana el partido, enviar `SMWGame.submitPhase(...)` con:

```json
{
  "match_seed": 123456,
  "difficulty": "normal",
  "target_score": 7,
  "player_score": 7,
  "cpu_score": 4,
  "total_hits": 42,
  "longest_rally": 9,
  "smashes_landed": 3,
  "duration_ms": 58400,
  "point_log": [
    { "winner": "player", "hits": 4, "t_ms": 4800 },
    { "winner": "cpu", "hits": 5, "t_ms": 10200 }
  ]
}
```

Durante la partida, enviar actualizaciones periódicas con `SMWGame.sendProgress("Marcador 3 - 2 · Normal (a 7)")`.

#### 4.3. Validación estricta en servidor (`validateSubmission`)

En `GameChallengeRegistry.php`, validar:

1. Coincidencia de `match_seed` con `server_secret`.
2. `difficulty` pertenece a `allowed_difficulties` y `target_score` pertenece a `allowed_target_scores`.
3. Reglas de marcador válidas:
   - `player_score >= target_score` y `player_score > cpu_score`.
   - Si `cpu_score >= target_score - 1`: o bien `player_score - cpu_score === 2`, o bien se alcanzó el tope `target_score + deuce_max_extra` con `player_score > cpu_score`.
   - Si `cpu_score < target_score - 1`: `player_score === target_score`.
4. Consistencia del `point_log`:
   - Es un array cuya longitud coincide exactamente con `player_score + cpu_score`.
   - El recuento de entradas `'player'` y `'cpu'` coincide con `player_score` y `cpu_score`.
   - Los tiempos `t_ms` son crecientes y coherentes con `duration_ms`.
   - Cada punto tiene al menos `hits >= 1` y la suma de golpes coincide razonablemente con `total_hits`.
5. Duración plausible: `duration_ms >= max(9000, ($playerScore + $cpuScore) * 1400)` y `<= 40 * 60 * 1000`.
6. Cálculo de puntuación final (escala 60–100):
   - Base por victoria: `60`
   - Bono de dificultad: `easy = +8`, `normal = +16`, `pro = +24`
   - Bono de duración del partido: `5 pts = +4`, `7 pts = +7`, `11 pts = +10`
   - Bono por margen / peloteo largo: hasta `+6`
   - Tope máximo: `100`.
7. Devolver mensaje en español claro celebrando el marcador, rival derrotado y puntuación.

*(Documentar con transparencia, al igual que en `GAME_INTEGRATION_PROTOCOL.md`, que al ser un juego arcade en tiempo real ejecutado en navegador, la validación comprueba coherencia del reto, marcador, historial de puntos, token único y tiempo mínimo, sin constituir un antifraude infalible frente a manipulación manual del tráfico).*

---

### 5. INSPECCIÓN PREVIA Y CRITERIOS DE ACEPTACIÓN

Antes de implementar:
1. Inspecciona `GameChallengeRegistry.php`, `tenerife-airport/index.html` y el resultado de la Parte 1.
2. Verifica si ya existe `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html` (stub) y sustitúyelo por la versión completa.

La Parte 2 se considerará terminada cuando:

- [ ] `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html` sea 100% autocontenido y funcione sin errores bajo la CSP estricta de `GameSandboxController`.
- [ ] Permita elegir claramente los **3 niveles de contrincante** (`easy`, `normal`, `pro`) y la **duración del partido (5, 7 u 11 puntos)** antes de jugar y al reiniciar.
- [ ] La física en Canvas 2D a 60 FPS sea fluida, intuitiva y divertida tanto con ratón/teclado como en móvil/tablet (portrait y landscape, modo inmersivo `integrated_fullscreen_ui: true`).
- [ ] Al ganar el partido, envíe la telemetría a través de `SMWGame.submitPhase()`, el servidor valide correctamente en `GameChallengeRegistry.php`, otorgue el fragmento `HRK-3P1` y actualice el progreso en el plano del Hotel Hard Rock.
- [ ] Si el jugador pierde, no envíe victoria y ofrezca revancha positiva e inmediata.
- [ ] `php -l` pase sin errores en los archivos PHP modificados y no haya regresiones en el resto de la plataforma.
- [ ] Se entreguen instrucciones concretas de subida por SFTP y resumen de pruebas reales ejecutadas vs pendientes.
