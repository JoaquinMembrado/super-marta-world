# Panel de Administración `/merengue` — Super Marta World

Guía operativa y técnica del módulo de administración **Merengue** (`/merengue`), orientado a la visibilidad integral de usuarios, telemetría real de última conexión, horas activas de juego, nivel de avance y grafos interactivos de invitaciones y amistades.

---

## 1. Requisitos e importación de la migración SQL (`007`)

Antes de activar el panel en producción (Arsys / phpMyAdmin), importa en MySQL 8:

```text
html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql
```

La migración es **idempotente** (puede reimportarse sin errores ni duplicación de métricas) y realiza:

1. Crea la tabla `admins` (aislada de `users`).
2. Añade `actor_admin_id` (con índice y FK `ON DELETE SET NULL`) a `audit_logs`.
3. Añade `last_seen_at` y `total_play_seconds` (ambas indexadas) a `users`.
4. Añade `active_seconds` y `last_heartbeat_at` a `game_sessions`.
5. Crea `user_playtime_daily` (`UNIQUE(user_id, play_date)`) para analítica diaria de 7, 14 y 30 días.
6. Ejecuta un *backfill* inicial seguro:
   - Calcula `active_seconds` para partidas completadas históricas acotando cada sesión a un máximo de **1800 segundos** (`LEAST(GREATEST(TIMESTAMPDIFF(...), 0), 1800)`).
   - Recalcula `users.total_play_seconds` y `user_playtime_daily`.
   - Rellena `users.last_seen_at` con el máximo timestamp no nulo entre `users.last_login_at`, `auth_refresh_tokens`, `game_sessions` y `audit_logs`.

---

## 2. Activación segura del primer administrador (`/merengue/setup`)

El sistema **nunca incluye contraseñas por defecto** y bloquea `/merengue/setup` salvo que se cumplan **ambas** condiciones simultáneamente:

- La tabla `admins` está vacía (0 registros).
- Existe un valor no vacío en `admin.bootstrap_token` dentro de `html/smw_core/config/config.local.php`.

### Procedimiento paso a paso

1. Edita `html/smw_core/config/config.local.php` por SFTP y añade el bloque `'admin'` (puedes consultar la plantilla en `config.example.php`):

   ```php
   'admin' => [
       'bootstrap_token' => 'GENERA_UNA_CADENA_ALEATORIA_LARGA_DE_AL_MENOS_32_CARACTERES',
       'bootstrap_email' => 'tu-correo-admin@super-marta-world.com', // opcional, recomendado
       'session_idle_timeout' => 7200, // 2 horas
   ],
   ```

2. Abre `https://www.super-marta-world.com/merengue/setup`.
3. Introduce el token configurado, tu nombre visible, tu correo y una contraseña robusta (mínimo 10 caracteres con letras y números; almacenada con Argon2id / Bcrypt coste 12).
4. Al pulsar **Completar activación y cerrar setup**:
   - Se inserta el primer administrador en `admins` dentro de una transacción con bloqueo.
   - Se registra `admin_bootstrap_completed` en `audit_logs`.
   - `/merengue/setup` queda **cerrado automáticamente** (devuelve HTTP 404/403).
5. **Recomendación de cierre:** vacía `'bootstrap_token' => ''` en `config.local.php` tras completar el alta.
6. Inicia sesión en `https://www.super-marta-world.com/merengue/login`.

---

## 3. Aislamiento de seguridad y protección de rutas

- **Sesión independiente:** la sesión del administrador vive exclusivamente en `$_SESSION['_smw_admin']` con regeneración de ID tras el login, CSRF obligatorio en todos los `POST`, `RateLimiter` propio (`admin_login` y `admin_setup`) y caducidad por inactividad independiente (`7200 s` por defecto).
- **Separación estricta de jugadores:** un jugador autenticado con sesión PHP o cookies `SMW_ACCESS` / `SMW_REFRESH` **nunca** obtiene acceso a `/merengue` ni a `/merengue/api/*`. Las rutas HTML redirigen a `/merengue/login` y los endpoints JSON devuelven `401 UNAUTHENTICATED`.
- **Cabeceras de no caché y no indexación:** todas las respuestas de `/merengue*` (HTML, JSON y redirecciones) incluyen:
  - `Cache-Control: no-store, no-cache, must-revalidate, private`
  - `Pragma: no-cache`
  - `X-Robots-Tag: noindex, nofollow`
- **Service Worker (`html/sw.js`):** `/merengue` y `/merengue/*` están excluidos explícitamente en `isExcludedPath()`. Ninguna vista ni JSON administrativo pasa por caché del Service Worker.
- **CSP estricta (`script-src 'self'`):** sin scripts inline, sin manejadores `onclick="..."` y sin librerías externas desde CDN. Toda la interfaz y los grafos SVG interactivos residen en `html/assets/js/smw-admin.js` y `html/assets/js/smw-admin-graphs.js`.
- **Auditoría:** los eventos `admin_bootstrap_completed`, `admin_bootstrap_failed`, `admin_login_success`, `admin_login_failed`, `admin_logout`, `admin_user_detail_viewed`, `admin_invitation_graph_viewed` y `admin_friendship_graph_viewed` quedan registrados en `audit_logs` mediante `actor_admin_id`.

---

## 4. Explicación de métricas y telemetría

### 4.1. Última conexión real (`last_seen_at`) frente a último login (`last_login_at`)
- `last_login_at` refleja únicamente la última vez que el jugador introdujo su contraseña en `/login`.
- `last_seen_at` refleja la **actividad real más reciente** del jugador, incluso usando sesiones persistentes (`SMW_ACCESS` / `SMW_REFRESH`), con *throttling* de 120 segundos en sesión para no sobrecargar MySQL. También se actualiza al iniciar sesiones de juego, enviar *heartbeats* o completar fases.
- En el panel se muestra siempre formateada en la zona horaria configurada (`Europe/Madrid`) con indicador relativo («Hace 2 h», «Nunca conectado»).

### 4.2. Horas de juego acumuladas (`total_play_seconds`)
- Mientras un jugador está jugando una fase con la pestaña visible (`document.visibilityState === 'visible'`), `smw-game-host.js` envía un *heartbeat* cada **30 segundos** a `POST /api/v1/game-sessions/heartbeat`.
- Al cambiar la pestaña a segundo plano (`hidden`) o cerrar/navegar (`pagehide`), envía el saldo pendiente con `fetch(..., { keepalive: true })` y pausa el conteo.
- El servidor **nunca confía a ciegas en el cliente**: valida `session_token`, comprueba que la sesión esté `active` y no caducada, y acredita como máximo `LEAST(delta_cliente, segundos_reales_servidor, 65)` de forma atómica sobre `game_sessions.active_seconds`, `users.total_play_seconds` y `user_playtime_daily`.
- Al validar el final de fase (`submitPhaseResult`), el servidor consolida igualmente el tramo final desde el último *heartbeat* (topeado a 65 s).

### 4.3. Nivel de avance
- Se calcula comparando las fases activas completadas del jugador (`user_phase_progress`) frente al total de fases activas de las misiones publicadas (`missions.status = 'published'`, `mission_phases.status = 'active'`).
- En el listado maestro se muestra el porcentaje junto al texto exacto `X/Y misiones · A/B fases · Z sellos` y la última misión alcanzada o completada.
- En la ficha del jugador se detalla el progreso por mundo y misión usando la misma lógica de desbloqueo de `WorldService`.

### 4.4. Grafos interactivos
- **Grafo 1 — Origen y linaje de invitación (`/merengue/api/users/{id}/invitation-graph`):**
  - Layout jerárquico por generaciones (árbol dirigido arriba → abajo, sin solapamiento).
  - Permite alternar entre **Linaje del usuario** (cadena ascendente hasta la cuenta raíz fundadora + descendientes invitados) y **Árbol global** (toda la plataforma con el camino de origen resaltado en dorado).
  - Incluye *breadcrumb* textual de origen encima del lienzo y guarda defensiva contra ciclos (límite de 50 niveles).
- **Grafo 2 — Relaciones de amistad (`/merengue/api/users/{id}/friendship-graph`):**
  - Layout de fuerzas (*force-directed*) determinista con el usuario focal centrado y soporte de arrastre manual de nodos.
  - Selector de profundidad: **1 salto** (amigos directos y vínculos entre ellos), **2 saltos** y **Red completa**.
  - Filtros opcionales para visualizar **solicitudes pendientes** (arista dirigida discontinua ámbar) y **bloqueos activos** (arista dirigida discontinua roja), además de resaltar amistades que coinciden con un vínculo directo de invitación.

---

## 5. Privacidad de menores y uso responsable

De acuerdo con `0_fase.md` (§19 y §29):

- Los datos sensibles (correo electrónico, fecha de cumpleaños privada y edad calculada dinámicamente, última conexión, horas de juego y grafos completos) son visibles **únicamente** en `/merengue` para administradores autenticados y nunca se exponen en perfiles públicos ni en los minijuegos.
- Las métricas de actividad y horas de juego tienen un propósito de soporte técnico, seguridad y supervisión parental/administrativa. No deben utilizarse para generar presión emocional, rankings comparativos ni reproches por tiempo de conexión.
- Las medidas técnicas implementadas no sustituyen el cumplimiento legal aplicable (RGPD / LOPDGDD en España y la UE) ni los consentimientos parentales que correspondan según el uso real de la plataforma.
