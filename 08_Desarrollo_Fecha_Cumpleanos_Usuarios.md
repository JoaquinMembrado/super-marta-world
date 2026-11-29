# SUPER MARTA WORLD — PROMPT DE DESARROLLO · SUSTITUCIÓN DE EDAD (`age`) POR FECHA DE CUMPLEAÑOS (`birth_date`)

## Migración de esquema con eliminación del campo `age`, cálculo retroactivo desde `created_at` y cálculo dinámico de edad en perfil y panel `/merengue`

---

### 1. ROL Y CONTEXTO

Actúa como **arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4/8.5 + MySQL 8 y especialista en seguridad web y privacidad de menores**.

En **Super Marta World**, actualmente la tabla `users` almacena un campo numérico estático `age` (`TINYINT UNSIGNED NULL`, rango 4–120), lo que provoca que la edad de los jugadores quede desactualizada con el paso del tiempo. Vamos a sustituirlo definitivamente por la **fecha de cumpleaños (`birth_date`)**, eliminando la columna `age` de la base de datos y migrando los registros existentes calculando su fecha estimada a partir de `created_at` y el valor actual de `age`.

Antes de escribir o modificar una sola línea de código, inspecciona obligatoriamente estos archivos reales del proyecto:

- `html/smw_core/database/migrations/002_phase2_users_social.sql` (definición actual de `users.age` y `chk_users_age_range`).
- `html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql` (patrón de migraciones idempotentes con `INFORMATION_SCHEMA` + `PREPARE`).
- `html/smw_core/database/seeds/001_bootstrap_first_invite.sql` (inserción inicial que actualmente referencia `age`).
- `html/smw_core/config/config.example.php` (zona horaria configurada `app.timezone = 'Europe/Madrid'`).
- `html/smw_core/app/Validators/NicknameValidator.php` (convención de validadores del proyecto).
- `html/smw_core/app/Services/AuthService.php` (`register()` y `fetchActiveVerifiedUser()`).
- `html/smw_core/app/Security/AuthTokenService.php` (rotación de refresh token y `fetchActiveVerifiedUser()`).
- `html/smw_core/app/Services/ProfileService.php` (`getOwnProfileSummary()`, `getPublicProfileByPlayerId()`, `updateProfile()`).
- `html/smw_core/app/Controllers/ProfileController.php` (`showEdit()`, `update()`).
- `html/smw_core/views/profile/edit.php`, `html/smw_core/views/profile/me.php` y `html/smw_core/views/profile/public.php`.
- `html/smw_core/app/Services/AdminAnalyticsService.php` (`listUsers()`, `getUserDetail()`).
- `html/smw_core/views/admin/users_index.php` y `html/smw_core/views/admin/user_detail.php`.
- `html/smw_core/docs/DATABASE.md`, `USERS.md`, `ADMIN.md`, `SECURITY.md`, `README.md` y `CHANGELOG.md`.

---

### 2. ENTORNO REAL Y RESTRICCIONES OBLIGATORIAS

- **Hosting:** Arsys Hosting Profesional (Apache + PHP 8.4/8.5 + MySQL 8 InnoDB `utf8mb4_unicode_ci` + HTTPS).
- **Despliegue 100% por SFTP + phpMyAdmin:** sin Composer, sin SSH, sin Node.js ni librerías externas.
- **CSP estricta (`script-src 'self'`):** prohibido añadir `<script>` inline o manejadores `onclick="..."`. Usa el control nativo `<input type="date">` para la selección de fecha.
- **Privacidad de menores (estricto):** `birth_date` (y cualquier edad calculada a partir de ella) es un **dato estrictamente privado**:
  - Solo puede mostrarse al propio usuario autenticado en `/profile` y `/profile/edit`, y a administradores autenticados en `/merengue`.
  - **Nunca** debe exponerse en `/players/{player_id}` (`getPublicProfileByPlayerId()`), en respuestas públicas, en los minijuegos ni en texto plano dentro de `audit_logs`.
- **Historial de migraciones inmutable:** no modifiques retroactivamente `002_phase2_users_social.sql`; toda la evolución del esquema debe residir en la nueva migración `008`.
- **Limpieza total:** no puede quedar ninguna consulta SQL ni mapeo de columna que referencie `users.age` en el código PHP tras la migración.

---

### 3. BASE DE DATOS: MIGRACIÓN `008` Y SEMILLA

Crea `html/smw_core/database/migrations/008_replace_age_with_birth_date.sql` compatible con **MySQL 8 y phpMyAdmin**, completamente **idempotente** (que pueda re-ejecutarse sin fallar aunque `age` ya haya sido eliminada), siguiendo el orden exacto siguiente:

1. **Añadir columna `birth_date` (si no existe):**
   - `birth_date DATE NULL DEFAULT NULL COMMENT 'Fecha de cumpleaños/nacimiento privada; no visible en perfil público'` colocada `AFTER session_version` (comprobando `INFORMATION_SCHEMA.COLUMNS`).
2. **Calcular y migrar los registros existentes a partir de `created_at` (solo si la columna `age` aún existe):**
   - Comprobar en `INFORMATION_SCHEMA.COLUMNS` si `users.age` existe todavía.
   - En caso afirmativo, ejecutar mediante SQL dinámico (`PREPARE`/`EXECUTE`/`DEALLOCATE`) el *backfill*:
     ```sql
     UPDATE `users`
     SET `birth_date` = DATE_SUB(DATE(`created_at`), INTERVAL `age` YEAR)
     WHERE `age` IS NOT NULL
       AND `birth_date` IS NULL
     ```
   - Reglas de negocio de la migración de datos:
     - Se conserva el **mes y día de `created_at`** restando tantos años como indique `age` (ej.: `created_at = '2026-03-15 18:20:00'` y `age = 10` → `birth_date = '2016-03-15'`).
     - Si `age IS NULL`, `birth_date` debe permanecer `NULL`.
     - Casos de año bisiesto (ej. `created_at` un 29 de febrero restando un número impar de años): MySQL 8 ajusta automáticamente `DATE_SUB` al 28 de febrero sin error; verificar que no produce fallos en modo estricto.
3. **Eliminar la restricción `CHECK` `chk_users_age_range` (si existe):**
   - En MySQL 8, eliminar la columna `age` puede fallar si sigue asociada a la restricción `chk_users_age_range`.
   - Comprobar en `INFORMATION_SCHEMA.TABLE_CONSTRAINTS` (`CONSTRAINT_TYPE = 'CHECK'` y `CONSTRAINT_NAME = 'chk_users_age_range'`) y ejecutar `ALTER TABLE users DROP CHECK chk_users_age_range` **antes** de eliminar la columna.
4. **Eliminar definitivamente la columna `age` (si existe):**
   - Comprobar en `INFORMATION_SCHEMA.COLUMNS` que `users.age` existe y ejecutar `ALTER TABLE users DROP COLUMN age`.
5. **Nota sobre `CHECK` en `birth_date`:**
   - **No** añadir restricciones `CHECK` con `CURDATE()` o `NOW()` (MySQL 8 prohíbe funciones no deterministas en `CHECK`). La validación del rango lógico de edad (4–120 años respecto a la fecha actual) se hará en PHP mediante `BirthDateValidator`.
6. **Actualizar semilla de arranque `html/smw_core/database/seeds/001_bootstrap_first_invite.sql`:**
   - Sustituir la columna `age` y el valor `45` por `birth_date` y `DATE_SUB(DATE(UTC_TIMESTAMP()), INTERVAL 45 YEAR)` (o fecha equivalente válida), actualizando el comentario superior para indicar que aplica sobre el esquema actualizado tras `008`.

---

### 4. LÓGICA DE DOMINIO Y VALIDACIÓN CENTRALIZADA

Crea una clase única reutilizable `html/smw_core/app/Validators/BirthDateValidator.php` (namespace `SMW\Validators`) que centralice toda la validación, cálculo de edad y formateo:

- **Reglas de validación (`validate(?string $raw, string $timezone = 'Europe/Madrid')`):**
  - El campo es **opcional**: cadena vacía o solo espacios → válido con valor `null` (permite borrar una fecha previamente guardada).
  - Formato estricto `YYYY-MM-DD` (regex `/^\d{4}-\d{2}-\d{2}$/`).
  - Validación real de calendario con `DateTimeImmutable::createFromFormat('!Y-m-d', $clean, $tz)` verificando `$dt->format('Y-m-d') === $clean` (rechazar fechas inexistentes como `2020-02-31` o `2019-02-29`).
  - Rechazar fechas futuras (`$dt > $today`).
  - Mantener el rango lógico actual de la plataforma: **edad calculada entre 4 y 120 años** (ambos inclusive) respecto al día actual en la zona horaria configurada (`Europe/Madrid`).
  - Mensajes de error claros y en español para el usuario final.
- **Cálculo dinámico de edad (`calculateAge(?string $birthDate, string $timezone = 'Europe/Madrid'): ?int`):**
  - Devuelve `null` si `$birthDate` es `null`, vacío o inválido.
  - Calcula años cumplidos exactos usando `DateTimeImmutable::diff($today)->y` (teniendo en cuenta si el cumpleaños ya ocurrió o no este año). Si la fecha fuera futura, devuelve `null`.
- **Formateo legible (`formatDisplay(?string $birthDate): ?string`):**
  - Convierte `YYYY-MM-DD` a formato español `dd/mm/yyyy` (ej. `15/06/2014`) o `null` si está vacío.
- **Límites para el formulario HTML (`inputBounds(string $timezone = 'Europe/Madrid'): array{min: string, max: string}`):**
  - Calcula dinámicamente las fechas `min` (hace 120 años) y `max` (hace 4 años) en formato `YYYY-MM-DD` para los atributos `min` y `max` de `<input type="date">`, manteniendo cliente y servidor 100% sincronizados.

---

### 5. CAMBIOS EN SERVICIOS, CONTROLADORES Y VISTAS

#### 5.1. Autenticación y sesiones persistentes (crítico para evitar errores SQL)
- **`html/smw_core/app/Services/AuthService.php`:**
  - En `register()`: sustituir `age` por `birth_date` (manteniendo `NULL` en el alta inicial; el formulario `/register` sigue sin pedir cumpleaños para conservar baja fricción).
  - En `fetchActiveVerifiedUser()`: sustituir `age` por `birth_date` en la sentencia `SELECT`.
- **`html/smw_core/app/Security/AuthTokenService.php`:**
  - En la consulta de rotación de refresh token (`SELECT ... u.age ...`) y en el array `$user`: sustituir `u.age` / `'age'` por `u.birth_date` / `'birth_date'`.
  - En `fetchActiveVerifiedUser()`: sustituir `age` por `birth_date`.

#### 5.2. Perfil del jugador
- **`html/smw_core/app/Services/ProfileService.php`:**
  - En `getOwnProfileSummary()`:
    - Sustituir `u.age` por `u.birth_date` en el `SELECT`.
    - Enriquecer el array devuelto con `birth_date` (`?string` `YYYY-MM-DD`), `birth_date_formatted` (`?string` `dd/mm/yyyy`) y `age` (`?int` calculada dinámicamente con `BirthDateValidator::calculateAge()`, usando `$this->config->get('app.timezone', 'Europe/Madrid')`).
  - En `getPublicProfileByPlayerId()`: confirmar que ni `birth_date` ni `age` se consultan ni se devuelven jamás.
  - En `updateProfile()`:
    - Leer `$input['birth_date']` en lugar de `$input['age']`.
    - Validar mediante `BirthDateValidator::validate()`.
    - Actualizar `SET ... birth_date = :birth_date ...` en `users`.
    - En `AuditLogger::log(..., 'profile_updated', ...)`: registrar únicamente `'birth_date_set' => $birthDateValue !== null` (nunca guardar el valor real de la fecha en los logs de auditoría).
- **`html/smw_core/app/Controllers/ProfileController.php`:**
  - En `showEdit()` y en la respuesta `419`/`422` de `update()`: pasar `birthDateBounds` (`BirthDateValidator::inputBounds(...)`) a la vista `profile/edit`.
  - En `update()`: leer `$request->postString('birth_date')` en lugar de `'age'` y preservar el valor enviado en `$updatedProfile['birth_date']` si falla la validación.
- **`html/smw_core/views/profile/edit.php`:**
  - Sustituir el bloque `<input id="age" ...>` por:
    - `<label for="birth_date">Fecha de cumpleaños (opcional, siempre privada)</label>`
    - `<input id="birth_date" name="birth_date" type="date" min="..." max="..." value="...">`
    - `<small>Tu fecha de cumpleaños nunca se muestra en tu perfil público. Puedes dejarla vacía si prefieres no indicarla.</small>`
- **`html/smw_core/views/profile/me.php`:**
  - Sustituir el elemento `<li><strong>Edad:</strong> ...</li>` por `Fecha de cumpleaños`:
    - Si tiene `birth_date`: mostrar fecha formateada + edad actual calculada, por ejemplo: `15/06/2014 (11 años · privada)`.
    - Si es `null`: mostrar `No indicada`.

#### 5.3. Panel de administración (`/merengue`)
- **`html/smw_core/app/Services/AdminAnalyticsService.php`:**
  - En `listUsers()`: sustituir `u.age` por `u.birth_date` en el `SELECT`; incluir en cada fila `'birth_date'`, `'birth_date_formatted'` y `'age'` (calculada dinámicamente en servidor con `BirthDateValidator::calculateAge()`).
  - En `getUserDetail()`: sustituir `u.age` por `u.birth_date` en el `SELECT`; incluir `'birth_date'`, `'birth_date_formatted'` y `'age'` (calculada dinámicamente) dentro de `$detail['user']`.
- **`html/smw_core/views/admin/users_index.php`:**
  - En la celda de jugador: si `birth_date` está informada, mostrar la edad calculada (`· X años`) con `title="Cumpleaños: dd/mm/yyyy"` (y si el diseño lo permite limpiamente, la fecha formateada).
- **`html/smw_core/views/admin/user_detail.php`:**
  - En la cabecera (`adm-hero-meta`): mostrar la fecha de cumpleaños y la edad calculada cuando exista (ej. `Cumpleaños: 15/06/2014 · 11 años (dato privado)`).
  - En el bloque `<dl class="adm-dl">` («Datos de la cuenta y acceso»): añadir la fila explícita `<dt>Fecha de cumpleaños</dt><dd>...</dd>` mostrando `dd/mm/yyyy (X años · dato privado)` o `No indicada`.

---

### 6. DOCUMENTACIÓN Y DESPLIEGUE SEGURO

Actualiza la documentación existente para reflejar el nuevo modelo de datos y comportamiento:

- `html/smw_core/docs/DATABASE.md`: sustituir `age` por `birth_date` en el resumen de `users` y documentar la migración `008_replace_age_with_birth_date.sql` y su procedimiento de despliegue seguro en producción (respaldo previo de la tabla `users` en phpMyAdmin, aplicación sincronizada de la migración `008` y subida SFTP de los archivos PHP para evitar errores `Unknown column 'age'` / `Unknown column 'birth_date'`).
- `html/smw_core/docs/USERS.md`: reflejar edición/visualización de fecha de cumpleaños privada y cálculo dinámico de edad.
- `html/smw_core/docs/ADMIN.md`: actualizar referencia de datos privados mostrados en `/merengue`.
- `html/smw_core/docs/SECURITY.md` y `html/smw_core/README.md`: actualizar menciones a edad privada → fecha de cumpleaños privada.
- `html/smw_core/CHANGELOG.md`: añadir entrada clara documentando la migración `008` y los cambios funcionales.

---

### 7. CRITERIOS DE VERIFICACIÓN OBLIGATORIOS

Antes de dar por finalizada la implementación, verifica y reporta explícitamente:

1. **Sintaxis PHP (`php -l`)** sin errores en todos los archivos PHP creados o modificados.
2. **Ausencia de referencias residuales a la columna `users.age`:** búsqueda en `html/` confirmando que ninguna sentencia SQL (`SELECT`, `INSERT`, `UPDATE`, `ORDER BY`) ni formulario usa ya la columna `age` (salvo las migraciones históricas `002` y `008`, y la edad calculada en memoria a partir de `birth_date`).
3. **Verificación de la migración `008`:**
   - Usuario existente con `age = 10` y `created_at = '2026-03-15 10:00:00'` → `birth_date = '2016-03-15'`.
   - Usuario existente con `age = NULL` → `birth_date = NULL`.
   - Usuario con `created_at` en 29 de febrero (año bisiesto) → migrado sin error.
   - Columna `age` y restricción `chk_users_age_range` eliminadas de `SHOW CREATE TABLE users`.
   - Re-ejecución de `008_replace_age_with_birth_date.sql` por segunda vez: finaliza sin errores y sin sobrescribir ni perder ningún dato de `birth_date`.
4. **Validación y casos límite en PHP (`BirthDateValidator`):**
   - Vacío / `null` → válido (`null`).
   - Fecha válida dentro de 4–120 años → válida y edad calculada exacta antes y después del día de cumpleaños en el año en curso.
   - Fecha futura, menor de 4 años, mayor de 120 años, formato incorrecto (`15/06/2014`) o fecha imposible (`2020-02-31`) → rechazadas con mensaje claro y código `422`.
5. **Privacidad y no regresión:**
   - `/players/{player_id}` no filtra `birth_date` ni edad calculada.
   - `audit_logs` nunca almacena el valor de `birth_date`, solo `birth_date_set`.
   - Login, registro, rotación de tokens (`SMW_ACCESS` / `SMW_REFRESH`), edición/borrado de fecha en `/profile/edit`, vista `/profile` y panel `/merengue` (listado y ficha) funcionan sin errores SQL ni regresiones.
