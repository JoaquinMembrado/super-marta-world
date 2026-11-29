# SUPER MARTA WORLD — GAME INTEGRATION PROTOCOL (`SMW-GAME-PROTOCOL-1.0`)

Documento técnico de referencia para diseñar, desarrollar e integrar nuevos minijuegos (por ejemplo, las próximas etapas de la Isla de Tenerife: Hotel Hard Rock, Siam Park, Parasailing, Kayak con delfines en Los Gigantes, El Norte de la isla, Piscinas naturales de Bajamar, Excursión en buggy por el Teide y Pico del Teide) **sin modificar el núcleo de la plataforma ni dar acceso directo a MySQL**.

---

## 1. Principios de aislamiento y seguridad

1. **Independencia total:** Un minijuego puede organizarse como un único archivo HTML5 autocontenido o como **archivos independientes por fase** dentro de su carpeta de módulo:
   - Por fase (recomendado para misiones multi-fase): `html/smw_core/games/missions/<module-slug>/<phase-code>.html`
   - Archivo único retrocompatible: `html/smw_core/games/missions/<module-slug>/index.html`
   - No tiene acceso a MySQL, PDO, sesiones PHP, contraseñas, SMTP ni secretos.
   - No puede acceder directamente a HTTP bajo `smw_core/` (protegido por `.htaccess`).
2. **Iframe Sandbox estricto:** La plataforma carga el minijuego mediante `GET /games/sandbox/<module-slug>/<phase-code>` (con fallback automático a `missions/<module-slug>/index.html` si no existe `<phase-code>.html`, y manteniendo también `GET /games/sandbox/<module-slug>` por retrocompatibilidad) dentro de:
   ```html
   <iframe sandbox="allow-scripts" referrerpolicy="no-referrer" src="/games/sandbox/<module-slug>/<phase-code>"></iframe>
   ```
   - Tanto `<module-slug>` como `<phase-code>` se validan estrictamente con `/^[a-z0-9-]+$/` para impedir path traversal.
   - **Sin `allow-same-origin`**, **sin `allow-top-navigation`**, **sin `allow-forms`**, **sin `allow-popups`**.
   - El iframe se ejecuta con origen opaco (`null`), sin acceso a cookies ni al DOM principal.
   - La respuesta del sandbox aplica una CSP restrictiva con `connect-src 'none'` (el minijuego no hace peticiones de red directas).
3. **Mapa visual inmersivo obligatorio en `/play` para misiones multi-fase:**
   - Al entrar a `/worlds/<world-slug>/missions/<mission-slug>/play` **sin** `?phase=` (o con un `phase` no válido):
     - Si la misión tiene **2 o más fases activas**, debe presentarse mediante un **mapa visual interactivo full-bleed** (parcial en `views/missions/partials/<etapa>_map.php` registrado en `$customSelectorPartials` y renderizado en modo inmersivo análogo a `views/world/map.php`, sin marcos exteriores, cabeceras largas ni tarjetas con scroll debajo), mostrando un **HUD flotante integrado** con el resumen de los retos, el progreso global hacia el sello, acceso a pantalla completa, soporte de orientación horizontal en móvil y detalle bajo demanda en modal retro — sin cargar todavía el `<iframe>` ni iniciar sesión en `/api/v1/game-sessions/start`.
     - Toda etapa multi-fase debe contar con una **imagen de referencia o concepto visual de mapa** (ubicada en `referencias/`) traducida a arte 16-bit original de Super Marta World. El selector genérico de tarjetas en `play.php` queda únicamente como respaldo técnico provisional si todavía no existe el parcial del mapa.
     - Si la misión tiene **1 sola fase activa**, entra directamente a jugar sin paso intermedio.
   - Todas las fases activas de una misión desbloqueada son jugables en **cualquier orden**; el sello de la misión y el desbloqueo de misiones dependientes se otorgan únicamente al completar **todas** sus fases activas.
   - Al acceder con `?phase=<phase-code>` válido, la vista carga directamente el iframe apuntando a `/games/sandbox/<module-slug>/<phase-code>`.
4. **Inyección automática del SDK:** `GameSandboxController` inyecta `html/smw_core/games/sdk/smw-game-sdk.js` dentro del `<head>` del minijuego, exponiendo únicamente `window.SMWGame`.
5. **Validación en servidor:** El navegador **nunca** decide si una fase está aprobada. Toda sesión se inicia con `POST /api/v1/game-sessions/start` (el servidor genera el reto y guarda las respuestas esperadas en `game_sessions.challenge_json`) y se valida en `POST /api/v1/game-sessions/submit`.

---

## 2. Estructura de archivos de un minijuego

```text
html/smw_core/games/
├── sdk/
│   └── smw-game-sdk.js                # Puente postMessage (inyectado automáticamente)
├── templates/
│   └── starter-minigame/
│       └── index.html                 # Plantilla base lista para copiar
└── missions/
    ├── tenerife-airport/              # 1º minijuego integrado (2 fases HTML5 independientes)
    │   ├── vuelo-avioneta.html        # Fase 1: Vuelo en avioneta Mode 7
    │   └── salto-paracaidas.html      # Fase 2: Salto en paracaídas hacia la diana
    ├── tenerife-hard-rock/            # 2º minijuego integrado (Hotel Hard Rock Adeje)
    │   ├── ping-pong.html             # Fase 1: Torneo de Pin-Pon en la Terraza
    │   └── snorkel.html               # Fase 2: Arcade submarino Snorkel en la Laguna Atlántica
    └── <tu-nuevo-modulo>/
        ├── index.html                 # Opción A: módulo único (retrocompatible)
        └── <phase-code>.html          # Opción B: un archivo autocontenido por fase activa
```

> **Disponibilidad del módulo (`WorldService::isModuleInstalled`):** Una misión se considera jugable (`playable = true`) si existe `missions/<module-slug>/index.html` **o** si existen los archivos `missions/<module-slug>/<phase-code>.html` de todas sus fases activas.
>
> **Requisito de compatibilidad con la CSP del sandbox:** Todos los estilos (`<style>`), scripts (`<script>`) e ilustraciones (SVG inline, Canvas 2D o `data:image/...`) deben ir autocontenidos en el HTML de la fase o en `index.html`. No usar CDNs externos ni `fetch()`.

---

## 3. Protocolo de eventos (`postMessage`)

Todos los mensajes siguen este formato común:

```json
{
  "protocol": "SMW-GAME-PROTOCOL-1.0",
  "type": "NOMBRE_EVENTO",
  "event_id": "smw-opcional-para-idempotencia",
  "payload": {}
}
```

### 3.1. Eventos enviados por el minijuego -> plataforma (`window.SMWGame`)

| Método SDK | Evento `type` | Cuándo se envía | Payload |
|---|---|---|---|
| `SMWGame.ready(options?)` | `GAME_READY` | Al terminar de cargar el DOM del minijuego | `{}` o `{ capabilities: { integrated_fullscreen_ui: true } }` |
| `SMWGame.setCapabilities(capabilities)` | `GAME_CAPABILITIES` | Opcional, para declarar capacidades del minijuego después de `ready()` | `{ capabilities: { integrated_fullscreen_ui: bool } }` |
| `SMWGame.requestExitFullscreen()` | `GAME_REQUEST_EXIT_FULLSCREEN` | Cuando el jugador pulsa el botón integrado de salir de pantalla completa | `{}` |
| `SMWGame.requestRestart()` | `GAME_REQUEST_RESTART` | Cuando el jugador pulsa el botón integrado de reiniciar fase | `{}` |
| `SMWGame.sendStarted()` | `GAME_STARTED` + `PHASE_STARTED` | Al recibir `SMW_INIT` y mostrar la fase | `{}` |
| `SMWGame.sendProgress(label, extra)` | `GAME_PROGRESS` | Opcional, durante la partida (ej. `"3/5 objetos"`) | `{ label, ... }` |
| `SMWGame.submitPhase(submission)` | `PHASE_FINISHED` | Cuando el jugador envía su solución | `{ submission: {...} }` (incluye `event_id` único) |
| `SMWGame.sendError(message)` | `GAME_ERROR` | Si ocurre un error interno en el minijuego | `{ message }` |

### 3.2. Eventos enviados por la plataforma -> minijuego

| Listener SDK | Evento `type` | Payload recibido |
|---|---|---|
| `SMWGame.onInit(fn)` | `SMW_INIT` | `{ world_slug, mission_slug, mission_name, phase_code, phase_name, phase_order, total_phases, challenge, host_state }` |
| `SMWGame.onHostState(fn)` | `SMW_HOST_STATE` | `{ fullscreen: bool, mobile_immersive: bool, orientation: "landscape"\|"portrait" }` |
| `SMWGame.onValidationResult(fn)` | `SMW_VALIDATION_RESULT` | `{ validated: bool, feedback: string, score: int, fragment_code: string\|null, mission_completed: bool }` |
| `SMWGame.onError(fn)` | `SMW_ERROR` | `{ message: string }` |

### 3.3. Modo pantalla completa inmersivo en móvil (opt-in retrocompatible)

Por defecto, la plataforma mantiene siempre visibles la barra superior (`.smw-game-topbar` con *Salir pantalla completa* y *Reiniciar*) y la barra inferior de estado (`.smw-game-status-bar`) para garantizar que cualquier minijuego antiguo o plantilla nunca pierda los controles del host.

Un minijuego puede acogerse al **modo pantalla completa inmersivo en móvil** (100% del viewport sin marcos del host) declarando la capacidad `integrated_fullscreen_ui: true`:

```js
window.SMWGame.onHostState(function (hostState) {
    // hostState = { fullscreen: true, mobile_immersive: true, orientation: 'landscape' | 'portrait' }
    // Cuando mobile_immersive === true, el minijuego debe mostrar sus propios botones de Salir y Reiniciar.
});

window.SMWGame.ready({
    capabilities: {
        integrated_fullscreen_ui: true
    }
});
```

Reglas de comportamiento:
- `SMWGame.onHostState(fn)` recuerda el último estado recibido por el SDK y lo entrega inmediatamente si el listener se registra después de recibir `SMW_HOST_STATE` o `SMW_INIT`. También está disponible `SMWGame.getHostState()`.
- El host solo activa `mobile_immersive: true` (y oculta `.smw-game-topbar` y `.smw-game-status-bar`) cuando **se cumplen simultáneamente**: pantalla completa activa, dispositivo/viewport móvil y `integrated_fullscreen_ui === true`.
- El host reenvía `SMW_HOST_STATE` automáticamente en cada cambio de pantalla completa, redimensionado u orientación.
- En este modo, el minijuego debe invocar `SMWGame.requestExitFullscreen()` y `SMWGame.requestRestart()` desde su propia interfaz integrada.

---

## 4. API interna (solo invocada por el host autenticado)

La página anfitriona (`html/assets/js/smw-game-host.js`) se encarga de la autenticación, token CSRF (`X-CSRF-Token`) y llamadas JSON:

- `GET /api/v1/estado` — Estado de la API v1 y versión del protocolo.
- `GET /api/v1/worlds/{worldSlug}` — Progreso completo del mundo autenticado.
- `POST /api/v1/game-sessions/start` — Body: `{ world_slug, mission_slug, phase_code }`. Devuelve `session_token` y el `challenge` seguro para el cliente (sin respuestas secretas).
- `POST /api/v1/game-sessions/submit` — Body: `{ session_token, event_id, submission }`. Valida en servidor (propiedad, caducidad, idempotencia de `event_id`, tiempo mínimo `min_duration_seconds`, solución exacta), otorga fragmento y recompensas, registra notificaciones (`phase_completed`, `mission_completed`, `mission_unlocked`) y desbloquea nuevas misiones.

---

## 5. Validación en servidor y transparencia sobre limitaciones

- **Retos ciegos verificables en servidor** (como *Maleta de aventuras* y *Panel de vuelos*): el servidor nunca envía las respuestas correctas al cliente; la validación es estricta en PHP (`GameChallengeRegistry`).
- **Retos de secuencia/memoria o habilidad arcade en tiempo real** (como *Vuelo en avioneta*, *Salto en paracaídas*, *Pin-Pon en la Terraza* y *Snorkel en la Laguna Atlántica*): el cliente recibe la configuración y semilla/geometría del reto generado en servidor para renderizar la partida a 60 FPS y envía la telemetría correspondiente (paso por aros/aterrizaje, marcador e historial cronológico de golpes, o paso ordenado por boyas de control, tesoros recogidos, corazones restantes y llegada a la meta). El servidor valida la coincidencia con la semilla y parámetros del reto, las reglas de puntuación/ventaja o requisitos mínimos, la coherencia cronológica y espacial de los hitos, el token único de sesión y el tiempo mínimo (`min_duration_seconds`), si bien —como en toda mecánica arcade ejecutada en navegador— no constituye un sistema antifraude infalible frente a manipulación manual del tráfico.

---

## 6. Procedimiento paso a paso para añadir un nuevo minijuego (ej. Hotel Hard Rock o Siam Park)

### 6.1. Análisis previo obligatorio para etapas con más de una fase

Antes de diseñar, redactar el prompt o programar una nueva misión/etapa con **2 o más fases activas**, el analista/IA **debe preguntar obligatoriamente al usuario sobre el diseño del mapa de la etapa**:

1. **Imagen de referencia del mapa:** ¿Aportará una imagen base en `referencias/` o desea definir/generar primero el boceto visual del mapa?
2. **Escenario, perspectiva y paleta 16-bit:** Qué entorno representa la etapa, qué elementos icónicos deben aparecer y cómo debe integrarse el fondo en modo full-bleed sin marcos.
3. **Posición de los nodos de fase:** Dónde se ubica cada minijuego dentro del mapa, qué icono y título corto tendrá, y si se incluye una ruta visual sugerida entre retos.
4. **POIs decorativos y *easter eggs*:** Qué puntos interactivos secundarios o guiños secretos (100% SVG 16-bit original, sin fotos reales ni datos personales) desea añadir.
5. **HUD integrado y etiquetas de navegación:** Cómo resumir los retos y su avance en el HUD flotante y qué texto usar para el botón de regreso desde los minijuegos (ej. `← Plano del aeropuerto`).

### 6.2. Integración técnica

1. **Diseña el mapa inmersivo de la etapa (obligatorio si tiene > 1 fase):** crea el parcial `html/smw_core/views/missions/partials/<etapa>_map.php` siguiendo el patrón común full-bleed (sin marcos ni tarjetas debajo, con HUD flotante de resumen de retos/avance, pantalla completa y control de orientación horizontal en móvil) y regístralo en `WorldController.php` y `views/missions/play.php` (`$customSelectorPartials` y `$selectorLabelMap`).
2. **Copia la plantilla del minijuego:** duplica `html/smw_core/games/templates/starter-minigame/index.html` a `html/smw_core/games/missions/<nuevo-modulo>/index.html` (módulo único) **o** crea un archivo independiente `html/smw_core/games/missions/<nuevo-modulo>/<phase-code>.html` para cada fase activa (ej. `tenerife-hard-rock/ping-pong.html` y `tenerife-hard-rock/snorkel.html`).
3. **Registra sus retos en servidor:** añade el generador y validador de cada `phase_code` en `html/smw_core/app/Services/GameChallengeRegistry.php`.
4. **Activa el módulo en MySQL:** actualiza únicamente la columna `game_module` de la misión correspondiente:
   ```sql
   UPDATE missions
   SET game_module = 'tenerife-hard-rock', updated_at = UTC_TIMESTAMP()
   WHERE slug = 'tenerife-hard-rock-adeje';
   ```
5. **Sube los archivos por SFTP:** el mapa del mundo y la ficha de la misión habilitarán automáticamente el botón **"Entrar y jugar"**. Al acceder sin `?phase=`, las etapas multi-fase mostrarán su mapa visual inmersivo y las de una sola fase abrirán el minijuego directamente.
