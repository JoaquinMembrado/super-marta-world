# SUPER MARTA WORLD — PROMPT DE DESARROLLO · PANEL DE ADMINISTRACIÓN `/merengue`: ANALÍTICA DE USUARIOS, USO, AVANCE Y GRAFOS

## Visibilidad integral de jugadores, última conexión real, horas de juego, progreso y grafos de invitaciones y amistades

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8, experto en visualización interactiva de grafos en JavaScript vanilla (SVG/Canvas) y especialista en seguridad web y privacidad de menores**.

Vamos a implementar en **Super Marta World** el módulo de **Panel de Administración (`/merengue`) orientado a la visibilidad y analítica de usuarios**, cubriendo los requisitos de administración de `0_fase.md` (§16 y §17.19) y añadiendo seguimiento fiable de última conexión, horas de juego, nivel de avance y visualización mediante dos grafos interactivos por usuario (origen de invitación y red de amistades).

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `0_fase.md` (especialmente §16 Panel `/merengue`, §17.19 Tabla `admins`, §19 Privacidad y seguridad, y §29 Propósito humano y bienestar emocional).
- `html/index.php` y `html/sw.js`.
- `html/smw_core/config/config.example.php`.
- `html/smw_core/app/Security/SessionManager.php`, `AuthTokenService.php`, `SecurityHeaders.php` y `Csrf.php`.
- `html/smw_core/app/Services/AuthService.php`, `GameSessionService.php`, `WorldService.php`, `InvitationService.php`, `SocialService.php` y `AuditLogger.php`.
- `html/smw_core/app/Controllers/PlaceholderController.php`, `GameApiController.php` y `WorldController.php`.
- `html/assets/js/smw-game-host.js` y `html/assets/js/smw-base.js`.
- `html/smw_core/database/migrations/002_phase2_users_social.sql`, `004_phase3_worlds_missions_games.sql`, `005_persistent_auth_tokens.sql` y `006_mission_hard_rock_adeje.sql`.
- `html/smw_core/database/seeds/001_bootstrap_first_invite.sql`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP:** sin Composer, sin SSH, sin Cron, sin Node.js, sin WebSockets ni bundlers en producción.
- **CSP estricta (`script-src 'self'`):** está **prohibido** usar CDNs externos (nada de D3/Cytoscape/Vis.js desde CDN), `<script>` inline ni atributos `onclick="..."`. Toda la lógica de interfaz, tabla, ordenación y grafos interactivos debe residir en archivos propios en `html/assets/js/` y `html/assets/css/`.
- **Continuidad arquitectónica:** reutiliza `Database`, `Router`, `View`, `Csrf`, `PasswordHasher`, `RateLimiter`, `AuditLogger` y `Config`. No dupliques infraestructura.
- **SQL compatible con phpMyAdmin y MySQL 8:** las nuevas migraciones deben ir en `html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql`, ser idempotentes/seguras y respetar la regla de MySQL 8 de no mezclar `CHECK` con columnas con FK `CASCADE`.
- **Service Worker (`html/sw.js`):** excluir explícitamente `/merengue` y `/merengue/*` en `isExcludedPath()` para que ninguna vista ni JSON del panel de administración pase jamás por caché del Service Worker.
- **Cabeceras de protección en `/merengue*`:** enviar `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` y `X-Robots-Tag: noindex, nofollow`.

---

### 3. SEGURIDAD Y ACCESO AL PANEL `/merengue`

Implementa el acceso administrativo cumpliendo `0_fase.md` §16.2, §16.3 y §17.19:

1. **Tabla `admins` (en migración `007`):**
   - `id`, `email`, `email_normalized` (UNIQUE), `display_name`, `password_hash`, `status` (`active`, `disabled`), `session_version`, `created_at`, `updated_at`, `last_login_at`.
2. **Bootstrap inicial seguro (sin contraseñas por defecto):**
   - Si la tabla `admins` está vacía, `/merengue/setup` solo debe habilitarse si en `smw_core/config/config.local.php` se ha definido un `admin.bootstrap_token` (o correo preconfigurado) no vacío.
   - Una vez creado el primer administrador, el proceso de setup debe quedar cerrado automáticamente (devolviendo 404/403).
   - Documentar el alta inicial en `config.example.php` (bloque `'admin'`) y en `docs/ADMIN.md`.
3. **Autenticación aislada de jugadores:**
   - La sesión de administrador debe almacenarse en una clave independiente (`$_SESSION['_smw_admin']`), con regeneración de ID de sesión tras login, protección CSRF en todos los POST, `RateLimiter` específico para `admin_login` y tiempo de inactividad propio (ej. 2 horas).
   - Un jugador normal autenticado en la web **nunca** puede acceder a `/merengue` ni a sus endpoints JSON (`/merengue/api/*`); toda ruta protegida debe validar el administrador activo en BD y redirigir a `/merengue/login` (HTML) o responder `401/403` (JSON).
4. **Auditoría:**
   - Registrar en `audit_logs` (comprobando la FK `actor_user_id` que referencia a `users` y añadiendo `actor_admin_id` nullable o `admin_audit_logs`) los eventos: `admin_login_success`, `admin_login_failed`, `admin_logout`, `admin_bootstrap_completed` y consultas de detalle sensible.
5. **Estética diferenciada (`0_fase.md` §3):**
   - Layout propio `views/layouts/admin.php` limpio, sobrio, legible y responsive (escritorio, tablet y móvil), separado del cromado lúdico de la zona de jugadores pero coherente con la identidad de Super Marta World.

---

### 4. TELEMETRÍA REAL DE CONEXIÓN Y HORAS DE JUEGO (CIERRE DE BRECHAS ACTUALES)

Actualmente existen dos brechas en el modelo de datos que deben resolverse en la migración `007` y en los servicios PHP/JS:

#### 4.1. Última fecha de conexión real (`last_seen_at`)
- **Problema actual:** `users.last_login_at` solo se actualiza en `AuthService::login()`, pero con sesiones persistentes (`SMW_ACCESS` / `SMW_REFRESH`) un jugador puede usar la app durante días sin volver a hacer login.
- **Solución obligatoria:**
  - Añadir a `users` la columna `last_seen_at DATETIME NULL DEFAULT NULL` con índice `idx_users_last_seen_at`.
  - Crear un método ligero en `AuthService` que actualice `users.last_seen_at = UTC_TIMESTAMP()` con *throttling* en sesión (máximo 1 escritura cada 120 segundos por usuario) al resolver `currentUser()`, al hacer `login()`, al rotar `refreshSessionTokens()` y al iniciar/enviar sesiones de juego.
  - En la migración `007`, realizar *backfill* inicial de `users.last_seen_at` usando el máximo timestamp no nulo entre `users.last_login_at`, `auth_refresh_tokens.last_used_at`, `auth_refresh_tokens.created_at`, `game_sessions.completed_at`, `game_sessions.created_at` y `audit_logs.created_at`.
  - En el panel `/merengue`, mostrar **Última conexión** (formateada en zona horaria configurada `Europe/Madrid`, con fecha/hora exacta + indicador relativo tipo «hace 2 h» / «Nunca conectado») y en la ficha de detalle distinguir también **Último login con contraseña** (`last_login_at`).

#### 4.2. Medición real de horas de juego y uso acumulado
- **Problema actual:** `game_sessions` solo almacena `created_at` y `completed_at`, por lo que las partidas no finalizadas, reiniciadas o en curso no acumulan tiempo, y dejar una pestaña en segundo plano distorsionaría la duración.
- **Solución obligatoria:**
  - En la migración `007`:
    - Añadir a `game_sessions`:
      - `active_seconds INT UNSIGNED NOT NULL DEFAULT 0`
      - `last_heartbeat_at DATETIME NULL DEFAULT NULL`
    - Añadir a `users`:
      - `total_play_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0` (indexado con `idx_users_total_play_seconds` para ordenar instantáneamente por mayor/menor uso).
    - Crear tabla `user_playtime_daily` (`user_id`, `play_date DATE`, `active_seconds INT UNSIGNED`, `sessions_count INT UNSIGNED`, `UNIQUE(user_id, play_date)`) para poder mostrar actividad reciente (ej. últimos 7/30 días) sin consultas pesadas.
    - Realizar *backfill* inicial desde `game_sessions` existentes con `status = 'completed'` y `completed_at IS NOT NULL`, acotando cada sesión histórica a un máximo razonable de 1800 segundos (`LEAST(GREATEST(TIMESTAMPDIFF(SECOND, created_at, completed_at), 0), 1800)`) para evitar distorsiones, y recalcular `users.total_play_seconds`.
  - **Endpoint de heartbeat validado en servidor:**
    - Añadir `POST /api/v1/game-sessions/heartbeat` (autenticado, CSRF válido, rate limit adecuado) que reciba `session_token` y `delta_seconds`.
    - El servidor nunca debe confiar ciegamente en `delta_seconds`: calculará el tiempo real transcurrido desde `COALESCE(last_heartbeat_at, created_at)` y sumará `LEAST(delta_seconds, tiempo_servidor_transcurrido, 65)` segundos, solo si la sesión está `active` y no caducada.
    - Incrementará de forma atómica `game_sessions.active_seconds`, `game_sessions.last_heartbeat_at`, `users.total_play_seconds`, `users.last_seen_at` y `user_playtime_daily`.
    - En `GameSessionService::submitPhaseResult()`, consolidar igualmente el tramo final transcurrido desde `COALESCE(last_heartbeat_at, created_at)` (topeado a 65 s) al marcar la sesión como `completed`.
  - **Cliente (`html/assets/js/smw-game-host.js`):**
    - Enviar un heartbeat cada **30 segundos** mientras exista una `session_token` activa y `document.visibilityState === 'visible'` (pausando el contador al pasar la pestaña a segundo plano).
    - Al cambiar a `hidden` o en `pagehide`, enviar el saldo pendiente con `fetch(..., { keepalive: true })` (respetando cabeceras CSRF y cookies del mismo origen).
    - No romper ni interferir con el protocolo `postMessage` de los minijuegos actuales (Aeropuerto, Pin-Pon, Snorkel).
  - **Visualización de horas de juego:**
    - Formatear claramente en horas y minutos (`12 h 35 min`, `42 min`, `0 min`), mostrando en tooltip/detalle el desglose: total histórico, últimos 7 días, número de partidas iniciadas/completadas y tiempo medio por partida.

---

### 5. REQUISITOS FUNCIONALES DEL PANEL DE USUARIOS (`/merengue`)

#### 5.1. Cabecera con KPIs globales
Mostrar tarjetas resumen arriba del listado:
- Total de usuarios (activos / pendientes de verificación / suspendidos).
- Usuarios conectados en las últimas 24 h y últimos 7 días.
- Horas totales de juego acumuladas en la plataforma.
- Avance medio global (% de misiones/fases completadas).
- Total de invitaciones utilizadas y amistades activas.

#### 5.2. Listado maestro de todos los usuarios (`/merengue/users` o vista principal `/merengue`)
Tabla completa (con versión en tarjetas responsive para móvil) con **todos los usuarios** de la tabla `users`, mostrando por cada fila:
1. **Jugador:** avatar, `nickname`, `player_id` (`SMW-XXXXXX`) y `email` (y `age` solo visible en modo admin).
2. **Estado:** badge claro (`Activo`, `Pendiente verificación`, `Suspendido`).
3. **Última conexión:** fecha y hora en `Europe/Madrid` + tiempo relativo (usando `last_seen_at`, con fallback a `last_login_at`).
4. **Horas de juego:** tiempo acumulado formateado (`Xh Ym`) + n.º de sesiones jugadas.
5. **Nivel de avance:**
   - Barra visual de progreso global (%) + texto exacto: `X/Y misiones · A/B fases · Z sellos`.
   - Etiqueta de la última misión alcanzada o completada.
6. **Origen de invitación:** nombre/`player_id` de quien le invitó (o badge `Cuenta fundadora / Raíz` si `invited_by_user_id IS NULL`) + n.º de usuarios invitados por él.
7. **Amistades:** n.º de amigos confirmados (y badge discreto si tiene solicitudes pendientes o bloqueos).
8. **Acciones rápidas:** botones directos para abrir la **Ficha de detalle**, ver el **Grafo de invitaciones** centrado en ese usuario y ver el **Grafo de amistades** centrado en ese usuario.

**Controles obligatorios sobre el listado:**
- **Ordenación real en SQL** (whitelist estricta de columnas para evitar SQL injection) con dirección ascendente/descendente (`asc` / `desc`) y selector visible:
  - **Horas de juego (mayor a menor / menor a mayor)** — criterio destacado y accesible en un clic.
  - Última conexión (más reciente / más antigua).
  - Nivel de avance (% fases/misiones completadas, mayor a menor / menor a mayor).
  - Fecha de registro (`created_at`).
  - Nickname (A-Z / Z-A).
  - Número de amigos.
  - Número de invitados.
- **Búsqueda y filtros:**
  - Buscador por `nickname`, `player_id` o `email`.
  - Filtro por estado (`todos`, `active`, `pending_verification`, `suspended`).
  - Filtro por actividad (ej. activos últimos 7 días, inactivos > 14 días, sin conexión todavía).
- **Paginación** limpia (o selector de tamaño de página: 25 / 50 / 100 / Todos si el volumen es pequeño) preservando los parámetros de filtro y ordenación.

#### 5.3. Ficha detallada del usuario (`/merengue/users/{id}`)
Al seleccionar un usuario, mostrar una vista organizada por pestañas o bloques claros:
1. **Resumen del jugador:** datos de cuenta, fecha de registro, verificación de email, `last_seen_at`, `last_login_at`, invitador directo y código de invitación utilizado (`invitations.code_display` + `invitation_uses.used_at`).
2. **Actividad y horas de juego:**
   - Total acumulado, últimos 7 días, últimos 30 días, sesiones iniciadas vs. completadas.
   - Desglose de tiempo por misión/minijuego (sumando `game_sessions.active_seconds` por misión/fase).
   - Mini gráfico de barras SVG (sin librerías externas) con la actividad diaria de los últimos 14 días desde `user_playtime_daily`.
3. **Nivel de avance detallado:**
   - Progreso por mundo (`worlds`) y por cada misión publicada (`missions`), indicando estado (`Bloqueada`, `Disponible`, `En curso`, `Completada`), fases completadas (`mission_phases` + `user_phase_progress`), mejor puntuación, número de intentos, fragmentos obtenidos y sellos/recompensas (`user_rewards`).
4. **Grafo de origen de invitación** (integrado en la ficha y ampliable a pantalla completa).
5. **Grafo de relaciones de amistad** (integrado en la ficha y ampliable a pantalla completa).

---

### 6. REQUISITOS DE LOS DOS GRAFOS INTERACTIVOS

Ambos grafos deben consumir endpoints JSON autenticados del panel (`/merengue/api/users/{id}/invitation-graph` y `/merengue/api/users/{id}/friendship-graph`), construirse en **JavaScript vanilla + SVG interactivo propio** (`html/assets/js/smw-admin-graphs.js`, sin librerías externas ni CDNs) y ofrecer controles de **zoom (+ / - / ajustar a pantalla), arrastre (*pan*), tooltip informativo y clic sobre cualquier nodo para inspeccionar o cambiar el foco a ese usuario**.

#### 6.1. Grafo 1: Origen y linaje de invitación (Árbol dirigido)
- **Objetivo:** identificar de un vistazo **de dónde proviene la invitación** del usuario seleccionado hasta la cuenta raíz fundadora, y ver también a quiénes ha invitado a su vez.
- **Datos desde servidor (`AdminAnalyticsService::getInvitationGraph(int $userId)`):**
  - **Rama ascendente (cadena de origen):** recorrer `users.invited_by_user_id` hacia arriba hasta llegar a `NULL` (raíz fundadora, ej. `SMW-PAPA01`), incorporando desde `invitation_uses` + `invitations` el `code_display`, `used_at` y estado de la invitación. Incluir guarda defensiva contra ciclos y límite de profundidad (ej. 50 niveles).
  - **Rama descendente (árbol de invitados):** recorrer hacia abajo todos los usuarios invitados por el usuario focal (hijos, nietos, etc., con profundidad configurable o completa para comunidades pequeñas/medianas).
  - **Modo alternable:** permitir conmutar con un botón entre **«Linaje del usuario»** (ancestros + usuario + descendientes) y **«Árbol global de invitaciones»** (toda la plataforma con la cadena de origen del usuario resaltada).
- **Diseño visual del grafo:**
  - **Layout jerárquico por generaciones** (árbol limpio arriba→abajo o izquierda→derecha, sin solapamiento de nodos), mucho más legible que un grafo desordenado para trazabilidad de origen.
  - Flechas dirigidas (`Invitador → Invitado`) etiquetadas al pasar/seleccionar con el código de invitación y la fecha de uso.
  - Diferenciación cromática clara y accesible con leyenda:
    - **Nodo foco (usuario seleccionado):** resaltado destacado.
    - **Camino de origen (ancestros hasta la raíz):** trazo destacado/dorado para identificar el origen en menos de 1 segundo.
    - **Nodo raíz fundador (`invited_by_user_id IS NULL`):** insignia de origen/corona.
    - **Descendientes:** color secundario.
    - Indicador visual del estado de cuenta (`active`, `pending_verification`, `suspended`).
  - Mostrar además un **breadcrumb textual de origen** encima del grafo (ej.: `Papa (Raíz) → Marta (SMW-BOOT-2026) → Lucía (SMW-4K9P)`) para lectura instantánea y accesibilidad.

#### 6.2. Grafo 2: Relaciones de amistad (Red social)
- **Objetivo:** conocer las relaciones de amistad del usuario y la estructura social que lo rodea.
- **Datos desde servidor (`AdminAnalyticsService::getFriendshipGraph(int $userId, int $depth = 1, bool $includePending = false, bool $includeBlocks = false)`):**
  - Consultar `friendships` (aristas no dirigidas `user_a_id <-> user_b_id` con `created_at`).
  - Soportar **selector de profundidad**:
    - `1 salto` (por defecto): usuario seleccionado + sus amigos directos + conexiones existentes **entre esos amigos** (para detectar grupos/triángulos de amistad).
    - `2 saltos`: incluir amigos de amigos.
    - `Red completa`: todos los usuarios y amistades activas con el ego-subgrafo del usuario seleccionado resaltado.
  - Soportar **filtros opcionales (checkboxes)** sobre el grafo:
    - Mostrar **solicitudes pendientes** (`friendship_requests.status = 'pending'`, arista dirigida discontinua).
    - Mostrar **bloqueos activos** (`user_blocks`, arista dirigida roja discontinua, clave para supervisión y seguridad de menores).
    - Resaltar si una amistad coincide con una relación de invitación directa (borde o etiqueta «También vinculados por invitación»).
- **Diseño visual del grafo:**
  - **Layout de fuerzas (*force-directed*) determinista/estabilizado** en JS vanilla (con semilla fija o disposición inicial circular para evitar saltos caóticos, permitiendo arrastrar nodos manualmente).
  - Tamaño o halo del nodo proporcional suavemente al número de amistades (con mínimo y máximo acotados) y nodo seleccionado fijado/destacado en el centro.
  - Al pasar o pulsar sobre un nodo: tarjeta lateral con `nickname`, `player_id`, última conexión, horas de juego, % de avance, n.º de amigos y botón «Abrir ficha de este usuario».
  - Al pasar sobre una arista: tipo de relación y fecha (`created_at`).
  - Estado vacío claro y amable si el usuario todavía no tiene amistades registradas.

---

### 7. ARQUITECTURA DE ARCHIVOS ESPERADA

Organiza la implementación siguiendo exactamente las convenciones del proyecto:

- **Migración SQL:**
  - `html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql`
- **Servicios:**
  - `html/smw_core/app/Services/AdminAuthService.php` (gestión de `admins`, bootstrap seguro, login/logout, verificación de sesión admin).
  - `html/smw_core/app/Services/AdminAnalyticsService.php` (KPIs globales, listado paginado/ordenable/filtrable de usuarios, ficha detallada de usuario, construcción de datos para grafo de invitaciones y grafo de amistades).
  - Ampliaciones modulares en `AuthService.php` (`last_seen_at` con *throttling*) y `GameSessionService.php` (`recordHeartbeat()` y consolidación de tiempo activo).
- **Controladores:**
  - `html/smw_core/app/Controllers/AdminAuthController.php` (`/merengue/setup`, `/merengue/login`, `/merengue/logout`).
  - `html/smw_core/app/Controllers/AdminUsersController.php` (`/merengue`, `/merengue/users`, `/merengue/users/{id}`, `/merengue/api/users/{id}/invitation-graph`, `/merengue/api/users/{id}/friendship-graph`).
  - Ampliación en `GameApiController.php` (`POST /api/v1/game-sessions/heartbeat`).
- **Vistas:**
  - `html/smw_core/views/layouts/admin.php`
  - `html/smw_core/views/admin/setup.php`
  - `html/smw_core/views/admin/login.php`
  - `html/smw_core/views/admin/users_index.php`
  - `html/smw_core/views/admin/user_detail.php`
- **Activos estáticos (sin inline JS, CSP-compliant):**
  - `html/assets/css/smw-admin.css`
  - `html/assets/js/smw-admin.js` (filtros, ordenación, pestañas, sincronización de controles)
  - `html/assets/js/smw-admin-graphs.js` (motor propio SVG interactivo para árbol de invitaciones y grafo de amistades con zoom, pan, drag, tooltips y navegación entre nodos)
  - Actualización de `html/assets/js/smw-game-host.js` (envío de heartbeat activo) y `html/sw.js` (exclusión de `/merengue`).
- **Rutas y configuración:**
  - Registro de rutas en `html/index.php` (reemplazando el placeholder actual de `/merengue`).
  - Actualización de `html/smw_core/config/config.example.php` (sección `admin` y rate limits `admin_login` y `game_session_heartbeat`).
- **Documentación:**
  - `html/smw_core/docs/ADMIN.md` (activación segura del primer administrador, importación de la migración `007`, explicación de métricas y privacidad).

---

### 8. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y documenta:

1. **Sintaxis PHP (`php -l`)** sin errores en todos los archivos PHP creados o modificados.
2. **Aislamiento de seguridad:**
   - Un visitante anónimo o jugador normal recibe redirección a `/merengue/login` (en HTML) o `401/403` (en `/merengue/api/*`).
   - `/merengue/setup` queda bloqueado tras existir un administrador.
   - Sin `<script>` inline, sin manejadores `onclick` y 100% compatible con la CSP actual (`script-src 'self'`).
   - `/merengue` excluido en `html/sw.js`.
3. **Consultas SQL y rendimiento:**
   - Sin problemas N+1 en el listado principal de usuarios (usar subconsultas agregadas o `LEFT JOIN` sobre agregaciones preagrupadas para evitar productos cartesianos entre progreso, sesiones, amigos e invitaciones).
   - Verificación explícita de que ordenar por **horas de juego (mayor a menor y menor a mayor)**, última conexión y nivel de avance funciona exactamente igual en todas las páginas.
4. **Integridad de los grafos:**
   - El grafo de invitaciones maneja correctamente: usuario raíz (`invited_by_user_id IS NULL`), cadenas de 1 a N niveles, usuarios sin invitados y prevención de ciclos.
   - El grafo de amistades maneja correctamente: usuarios con 0 amigos, 1 salto, 2 saltos, red completa, solicitudes pendientes y bloqueos sin duplicar aristas.
5. **No regresión en juego:**
   - El envío de heartbeat en `smw-game-host.js` no bloquea ni rompe la finalización de fases ni la experiencia PWA a pantalla completa.
