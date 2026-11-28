# SUPER MARTA WORLD — PROMPT DE DESARROLLO · MISIÓN HOTEL HARD ROCK (PARTE 1)
## Plano interactivo 16-bit del Hotel Hard Rock (Adeje), base de datos e integración en plataforma

---

### 1. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5, MySQL 8, seguridad web, diseño UX/UI retro 16 bits y desarrollo de videojuegos web HTML5.

Vamos a desarrollar la segunda misión jugable del Mundo 1 (**Isla de Tenerife**) en **Super Marta World**: **Hotel Hard Rock (Adeje)** (`slug = 'tenerife-hard-rock-adeje'`, código `TFN-02`).

Esta misión se implementa en **3 entregables ordenados**:

1. **Parte 1 (este documento):** Actualización de base de datos/semilla, estructura del módulo `tenerife-hard-rock`, integración en la plataforma y **plano interactivo 16-bit del Hotel Hard Rock** al acceder a la misión.
2. **Parte 2 (`04_Desarrollo_Hotel_Hard_Rock_PingPong.md`):** Minijuego 1 — **Pin-Pon** (`ping-pong.html`) y su reto/validación en servidor.
3. **Parte 3 (`05_Desarrollo_Hotel_Hard_Rock_Snorkel.md`):** Minijuego 2 — **Snorkel** (`snorkel.html`) y su reto/validación en servidor.

Antes de crear o modificar cualquier archivo, lee y respeta íntegramente:

- `0_fase.md` (especificación maestra, estética 16 bits original, seguridad y diseño positivo para menores).
- `html/smw_core/docs/GAME_INTEGRATION_PROTOCOL.md` (protocolo `SMW-GAME-PROTOCOL-1.0`).
- `html/smw_core/database/seeds/002_seed_world_tenerife.sql`.
- `html/smw_core/app/Controllers/WorldController.php`.
- `html/smw_core/app/Controllers/GameSandboxController.php`.
- `html/smw_core/app/Services/WorldService.php`.
- `html/smw_core/app/Services/GameSessionService.php`.
- `html/smw_core/app/Services/GameChallengeRegistry.php`.
- `html/smw_core/views/missions/play.php` y `html/smw_core/views/missions/detail.php`.
- `html/assets/js/smw-game-host.js`.
- **Imagen de referencia del plano:** `referencias/hotel-hard-rock-plano.jpg`.

**No reconstruyas la infraestructura ni el protocolo de juegos.** Debes integrarte limpiamente sobre el núcleo existente.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys (hosting compartido convencional).
- **Tecnologías:** PHP 8.4 / 8.5, MySQL 8 (InnoDB/UTF8MB4), Apache, HTML5, CSS3, JavaScript vanilla, SVG/Canvas 2D.
- **Despliegue:** SFTP + importación manual de SQL vía **phpMyAdmin**.
- **Restricciones estrictas:** Sin Composer, sin SSH, sin Cron, sin Node.js en producción, sin CDNs externos ni librerías remotas.
- **Aislamiento de minijuegos (`SMW-GAME-PROTOCOL-1.0`):**
  - El motor ya soporta archivos HTML independientes por fase (`WorldService::isModuleInstalled()` y `GameSandboxController::serveModule()`):
    - `html/smw_core/games/missions/tenerife-hard-rock/ping-pong.html`
    - `html/smw_core/games/missions/tenerife-hard-rock/snorkel.html`
  - Cada archivo HTML del minijuego se sirve bajo `iframe sandbox="allow-scripts"` (sin `allow-same-origin`) y CSP `connect-src 'none'`.
  - Ningún archivo de `html/smw_core/` debe exponerse directamente por HTTP.

---

### 3. OBJETIVO DE ESTA PARTE 1

Dejar completamente funcional la entrada a la misión **Hotel Hard Rock (Adeje)** con:

1. **Esquema y datos en MySQL actualizados** (migración/script SQL idempotente para phpMyAdmin + actualización de `002_seed_world_tenerife.sql`):
   - Sustituir las fases provisionales (`check-in-ritmo` y `llave-suite`) por las **2 fases reales** de esta misión:
     - **Fase 1 (`ping-pong`):** *Pin-Pon en la Terraza del Resort* (fragmento `HRK-3P1`).
     - **Fase 2 (`snorkel`):** *Snorkel en la Laguna Atlántica* (fragmento `HRK-8S5`).
   - Mantener intactos:
     - El desbloqueo desde `tenerife-aeropuerto`.
     - El desbloqueo automático de las 6 excursiones de Tenerife al completar las 2 fases de `tenerife-hard-rock-adeje`.
     - La recompensa `STAMP-TFN-HARDROCK` (*Sello del Resort · Hard Rock Adeje*).
     - El carácter repetible (`is_repeatable = 1`) y recompensa única la primera vez (`reward_first_time_only = 1`).
2. **Plano interactivo 16-bit del Hotel Hard Rock al acceder a la misión** (`/worlds/tenerife/missions/tenerife-hard-rock-adeje/play` cuando no se indica `?phase=`):
   - En lugar de mostrar únicamente las tarjetas genéricas del selector de fases, el jugador verá un **plano interactivo ilustrado en estilo pixel art 16 bits** inspirado fielmente en `referencias/hotel-hard-rock-plano.jpg`.
   - Desde este plano podrá elegir libremente en **cualquier orden** el juego de **Pin-Pon** o el juego de **Snorkel**, ver el estado real de cada fase (`Disponible`, `En curso`, `Completada`), su mejor puntuación, los fragmentos obtenidos y el progreso global hacia el sello.
3. **Integración en la navegación y celebración de victoria:**
   - Al completar una fase en `smw-game-host.js`, el botón de regreso al selector llevará de vuelta al **plano del hotel** (*«← Volver al plano del hotel»*).
   - Actualizar los iconos de fase en `play.php` para soportar `ping-pong` (`🏓`) y `snorkel` (`🤿`).
4. **Preparación limpia del módulo y pruebas sin romper el estado actual:**
   - Mantener la arquitectura lista para incorporar `ping-pong.html` (Parte 2) y `snorkel.html` (Parte 3) sin modificar el núcleo al añadir los juegos.
   - Nota de activación: `missions.game_module = 'tenerife-hard-rock'` hará que `WorldService::isModuleInstalled()` marque la misión como `playable = true` en cuanto existan `ping-pong.html` y `snorkel.html`. Si se ejecuta esta Parte 1 antes que las Partes 2 y 3, crea los stubs mínimos compatibles con `SMW-GAME-PROTOCOL-1.0` o documenta claramente el estado hasta completar las Partes 2 y 3 (sin simular partidas ganadas ni falsificar validación).

---

### 4. ESPECIFICACIÓN VISUAL Y FUNCIONAL DEL PLANO DEL HOTEL

Inspecciona cuidadosamente `referencias/hotel-hard-rock-plano.jpg`. El plano debe transmitir exactamente el encanto de **isla-resort isométrica de videojuegos de 16 bits (estilo mapa del mundo SNES)**:

#### 4.1. Composición y zonas del plano (fiel a `referencias/hotel-hard-rock-plano.jpg`)

- **Fondo oceánico y cielo:**
  - Cielo azul claro con degradado tramado (dithering retro), nubes pixel art esponjosas flotando suavemente y un **sol pixel art sonriente** en la esquina superior derecha.
  - Océano Atlántico azul intenso rodeando la isla del resort, con destellos suaves de olas pixeladas en el agua.
- **Silueta de la isla del resort en vista isométrica:**
  - Terreno elevado verde esmeralda con bordes de acantilado/tierra, jardines tropicales, palmeras, sombrillas de colores (roja/blanca, morada/blanca, amarilla/blanca), tumbonas y caminos sinuosos de arena.
- **Elementos arquitectónicos clave del plano:**
  1. **Torre izquierda (terracota / naranja — Torre Nirvana):** Edificio hotelero alto en perspectiva isométrica con hileras de ventanas, jardín y piscina en la azotea.
  2. **Torre derecha (morado oscuro / azul índigo — Torre Oasis):** Segundo edificio hotelero alto en perspectiva isométrica con terraza/salón superior.
  3. **Piscina Lago y Escenario de Conciertos (zona superior derecha):** Gran piscina turquesa en forma de laguna con islote, pasarela de agua, **escenario rock con estructura truss y altavoces**, y cabañas de madera/tiki huts alrededor.
  4. **Piscina superior izquierda y jardines:** Piscina en forma de riñón rodeada de palmeras y sombrillas detrás de la torre terracota.
  5. **Piscina inferior con muelle y puente arqueado de madera (zona inferior centro-derecha):** Piscina rectangular/L con embarcadero de madera y puente peatonal curvo.
  6. **Calita de arena / Playa Atlántica (extremo derecho):** Pequeña playa dorada con sombrillas que conecta el resort con el océano cristalino.
  7. **Cartel de bienvenida de madera (esquina inferior izquierda):** Letrero cálido de madera con postes estilo 16 bits: **`Hotel Hard Rock · Tenerife`** (o `Hard Rock Hotel · Adeje`).
  8. **Red de caminos y nodos de mapa 16-bit:** Caminos de tierra conectando las torres, piscinas y playa, salpicados de nodos circulares retro (rojos/amarillos/verdes según estado) como un mapa clásico de plataformas.

#### 4.2. Criterio de originalidad y derechos de autor (`0_fase.md`, sección 3.1)

- **Obligatorio:** No copiar sprites ni elementos protegidos de Nintendo (sustituir las tuberías verdes, bloques `?` y tipografía idéntica de Mario que aparecen en el boceto de referencia por **elementos 100% originales de Super Marta World**: tótems de notas musicales, estrellas doradas, insignias de gorro con merengue, carteles del resort, mesa de pin-pon en pixel art y boya/muelle de snorkel).
- **Implementación recomendada:** Construir el plano como un **SVG interactivo 16-bit autocontenido** (en el mismo estilo arquitectónico de `html/smw_core/views/world/map.php`, con `viewBox="0 0 1000 620"` y `preserveAspectRatio="xMidYMid meet"`), con animaciones CSS ligeras (olas, nubes, pulso en nodos disponibles, brillo en estrellas completadas).
  - Ventajas: nítido en cualquier resolución (móvil, tablet y escritorio), peso mínimo, 100% accesible por teclado y lector de pantalla, sin dependencias externas ni problemas de licencias.
  - Además, diseñar la vista de forma limpia para que las coordenadas de los nodos interactivos estén bien separadas y sean fáciles de ajustar.

#### 4.3. Interactividad del plano del hotel

1. **Dos nodos principales de juego (acceso directo en cualquier orden):**
   - **Nodo 1 — Pin-Pon (`ping-pong`):**
     - Ubicado en la **terraza/jardín recreativo entre las torres y las piscinas** (zona central-izquierda/cabañas), acompañado de un icono pixel art reconocible de **mesa de pin-pon + raquetas (`🏓`)**.
     - Muestra etiqueta legible, insignia de estado visual:
       - `Disponible`: nodo amarillo/dorado pulsante + gorro con merengue indicador si aún está pendiente.
       - `En curso`: nodo naranja/celeste con pulso activo.
       - `Completada`: nodo verde brillante con estrella/check dorado + fragmento `HRK-3P1`.
     - Al hacer clic/tocar: abre una tarjeta/popover rápida o navega directamente a `/worlds/tenerife/missions/tenerife-hard-rock-adeje/play?phase=ping-pong` (preferiblemente clic directo en el nodo/botón principal + ficha lateral/inferior sincronizada para móvil).
   - **Nodo 2 — Snorkel (`snorkel`):**
     - Ubicado en la **calita de arena / muelle de la piscina-laguna junto al océano** (extremo derecho / muelle inferior derecho), acompañado de un icono pixel art de **gafas y tubo de snorkel con burbujas (`🤿`)**.
     - Muestra el mismo sistema de estado visual, mejor puntuación y fragmento `HRK-8S5`.
     - Al hacer clic/tocar: navega a `/worlds/tenerife/missions/tenerife-hard-rock-adeje/play?phase=snorkel`.
2. **Puntos de interés decorativos clicables (inmersión del resort):**
   - Al menos 3–4 puntos secundarios del plano (p. ej. *Escenario Rock*, *Azotea Torre Nirvana*, *Torre Oasis*, *Puente de la Piscina*) pueden pulsarse para mostrar un breve mensaje/curiosidad divertida estilo 16 bits en un cuadro de diálogo discreto sin estorbar a los dos juegos.
3. **HUD superior y barra de resumen (coherente con `world/map.php`):**
   - Botón `← Mapa de Tenerife` y enlace `Ficha`.
   - Progreso de la misión (`0/2`, `1/2`, `2/2` fases completadas + barra porcentual + estado del sello `STAMP-TFN-HARDROCK`).
   - Botón de pantalla completa opcional (`⛶`) en el plano.
4. **Accesibilidad y respaldo responsive en móvil:**
   - Todos los nodos interactivos deben ser elementos `<a href>` / `<button>` enfocables por teclado con `aria-label` descriptivo (ej. *"Jugar Pin-Pon en la Terraza — Disponible"*).
   - Debajo del plano (o en un panel compacto inferior siempre visible en móvil), mostrar las **2 tarjetas rápidas de fase** con sus botones `▶ Jugar Pin-Pon` y `▶ Jugar Snorkel`, mejor puntuación y fragmento, para garantizar facilidad de toque incluso en pantallas pequeñas (360 px de ancho).

---

### 5. CAMBIOS EN BASE DE DATOS Y MIGRACIÓN SQL (phpMyAdmin)

Crea un script SQL idempotente:
`html/smw_core/database/migrations/006_mission_hard_rock_adeje.sql`
y mantén sincronizado `html/smw_core/database/seeds/002_seed_world_tenerife.sql`.

El SQL debe:

1. Localizar `@m_hardrock` por `slug = 'tenerife-hard-rock-adeje'`.
2. Actualizar `missions` para `@m_hardrock`:
   - `game_module = 'tenerife-hard-rock'`
   - `short_description`: `'Explora el plano del Hotel Hard Rock, vence en el torneo de pin-pon y sumérgete en una aventura de snorkel.'`
   - `description`: `'¡Bienvenida al Hotel Hard Rock de Adeje! Recorre el plano interactivo del resort para elegir tus retos: demuestra tu habilidad en el torneo de pin-pon de la terraza y bucea en el arcade submarino de snorkel para conseguir tu sello y abrir todas las excursiones de Tenerife.'`
3. Eliminar de `mission_phases` las antiguas fases provisionales no jugables (`check-in-ritmo`, `llave-suite`) para `@m_hardrock` (respetando integridad referencial; al no haber tenido módulo jugable no deben existir sesiones válidas, pero comprueba las foreign keys de `004_phase3_worlds_missions_games.sql` y documenta el comportamiento seguro).
4. Insertar o actualizar (`ON DUPLICATE KEY UPDATE`) las **2 nuevas fases activas** de `@m_hardrock`:
   - **Fase 1:**
     - `phase_code`: `'ping-pong'`
     - `name`: `'Pin-Pon en la Terraza'`
     - `description`: `'Elige el nivel de tu contrincante y la duración del partido (5, 7 u 11 puntos) y gana el torneo de pin-pon del hotel.'`
     - `display_order`: `1`
     - `phase_type`: `'skill'`
     - `validation_type`: `'server_challenge'`
     - `config_json`: `JSON_OBJECT('difficulties', JSON_ARRAY('easy', 'normal', 'pro'), 'target_scores', JSON_ARRAY(5, 7, 11), 'deuce_max_extra', 3)`
     - `fragment_code`: `'HRK-3P1'`
     - `min_duration_seconds`: `10`
     - `status`: `'active'`
   - **Fase 2:**
     - `phase_code`: `'snorkel'`
     - `name`: `'Snorkel en la Laguna Atlántica'`
     - `description`: `'Bucea al estilo arcade clásico desde la playa del hotel, esquiva la fauna marina, recoge tesoros y alcanza la boya final.'`
     - `display_order`: `2`
     - `phase_type`: `'skill'`
     - `validation_type`: `'server_challenge'`
     - `config_json`: `JSON_OBJECT('course_length', 3600, 'collectible_count', 12, 'min_collectibles', 6, 'checkpoint_count', 3, 'time_limit_sec', 95, 'max_hearts', 3)`
     - `fragment_code`: `'HRK-8S5'`
     - `min_duration_seconds`: `12`
     - `status`: `'active'`
5. Verificar que `mission_requirements` y `game_rewards` (`STAMP-TFN-HARDROCK`) siguen intactos y actualizados.

---

### 6. INTEGRACIÓN EN LA ARQUITECTURA EXISTENTE

#### 6.1. Selector de fases visual en `play.php`

- Inspecciona `html/smw_core/views/missions/play.php` y `html/smw_core/app/Controllers/WorldController.php`.
- Cuando `$selectedPhase === null` y `$mission['slug'] === 'tenerife-hard-rock-adeje'` (o de forma extensible mediante un parcial específico por `game_module` / `mission_slug`, sin romper el selector genérico del resto de misiones):
  - Renderizar el parcial `html/smw_core/views/missions/partials/hard_rock_map.php` que muestra el **plano interactivo 16-bit del Hotel Hard Rock** junto con el progreso, sello y accesos rápidos a `ping-pong` y `snorkel`.
- Mantener el comportamiento existente cuando llega `?phase=ping-pong` o `?phase=snorkel`: se carga el shell del juego con `iframe sandbox="allow-scripts"` apuntando a `/games/sandbox/tenerife-hard-rock/ping-pong` o `/games/sandbox/tenerife-hard-rock/snorkel`.
- En `play.php` y `smw-game-host.js`, cuando el usuario esté jugando una fase de `tenerife-hard-rock-adeje`, las etiquetas de regreso al selector deben resultar naturales (ej. `← Plano del hotel` en lugar de solo `← Elegir fase`, manteniendo la compatibilidad genérica para el resto de misiones).

#### 6.2. Estilos y scripts de plataforma

- Añadir los estilos del plano en `html/assets/css/smw-world.css` (o un CSS dedicado cargado únicamente cuando corresponde, manteniendo el sistema de layouts existente sin romper páginas previas).
- Añadir la interactividad ligera del plano (tooltips de puntos de interés, foco accesible, pantalla completa opcional del plano) en `html/assets/js/smw-hard-rock-map.js` (vanilla JS, sin dependencias externas, seguro frente a XSS usando `textContent`).

#### 6.3. Contratos en `GameChallengeRegistry.php`

- Dejar registrada la rama `'tenerife-hard-rock'` en `GameChallengeRegistry::createChallenge()` y `GameChallengeRegistry::validateSubmission()` (delegando a métodos privados `createTenerifeHardRockChallenge` y `validateTenerifeHardRockSubmission`) preparados para soportar `ping-pong` y `snorkel` conforme a los contratos definidos en las Partes 2 y 3.

---

### 7. ALCANCE EXCLUIDO DE ESTA PARTE 1

En esta Parte 1 **NO** implementes todavía la jugabilidad completa de Pin-Pon ni de Snorkel (eso corresponde a `04_Desarrollo_Hotel_Hard_Rock_PingPong.md` y `05_Desarrollo_Hotel_Hard_Rock_Snorkel.md`).
Tampoco modifiques:

- El sistema de usuarios, autenticación, invitaciones ni amistades.
- Las rutas ni el código del minijuego `tenerife-airport`.
- La política de seguridad estricta de `GameSandboxController` (`sandbox="allow-scripts"`, `connect-src 'none'`).

---

### 8. INSPECCIÓN PREVIA OBLIGATORIA Y FORMA DE TRABAJO

Antes de editar o crear archivos:

1. Inspecciona todos los archivos listados en la sección 1 y `referencias/hotel-hard-rock-plano.jpg`.
2. Comprueba las foreign keys reales de `004_phase3_worlds_missions_games.sql` para asegurar que la sustitución de las fases provisionales en `006_mission_hard_rock_adeje.sql` no falla en MySQL 8.
3. Presenta brevemente:
   - Resumen de la inspección.
   - Archivos que vas a crear y modificar.
   - Posibles riesgos o consideraciones de migración SQL.
4. Implementa los cambios de forma limpia, modular y segura (escape HTML sistemático, sin XSS, sin recursos remotos).

---

### 9. CRITERIOS DE ACEPTACIÓN Y ENTREGA

Esta Parte 1 se considerará completa cuando:

- [ ] `006_mission_hard_rock_adeje.sql` y `002_seed_world_tenerife.sql` estén sincronizados, sean idempotentes y compatibles con phpMyAdmin / MySQL 8.
- [ ] Al entrar en `/worlds/tenerife/missions/tenerife-hard-rock-adeje/play`, se muestre el **plano interactivo 16-bit del Hotel Hard Rock** fiel a la composición de `referencias/hotel-hard-rock-plano.jpg`, con elementos 100% originales de Super Marta World.
- [ ] Los dos nodos principales (**Pin-Pon** y **Snorkel**) muestren su estado real desde MySQL (`Disponible`, `En curso`, `Completada`), mejor puntuación y fragmento (`HRK-3P1`, `HRK-8S5`), y permitan acceder en cualquier orden.
- [ ] Los puntos decorativos del resort ofrezcan micro-interacciones sin interferir con el acceso a los juegos.
- [ ] La vista sea 100% responsive (móvil 360 px, tablet y escritorio) y accesible por teclado.
- [ ] La sintaxis PHP (`php -l`) y JS esté verificada, sin regresiones en el mapa de Tenerife ni en `tenerife-airport`.
- [ ] Se entreguen instrucciones claras de subida por SFTP e importación SQL en phpMyAdmin, distinguiendo claramente lo verificado de lo pendiente de prueba en producción.
