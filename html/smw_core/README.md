# Super Marta World

Plataforma web de aventuras diseñada para **PHP 8.5**, **MySQL 8** y **Apache** en hosting compartido (sin Composer, sin SSH ni Cron).

## Tecnologías
- **Backend:** PHP 8.5 nativo (`declare(strict_types=1)`), autoloader PSR-4 propio (`SMW\`), PDO con consultas preparadas.
- **Base de datos:** MySQL 8 (`InnoDB`, `utf8mb4_unicode_ci`, transacciones `FOR UPDATE`).
- **Frontend:** HTML5, CSS3 (estética retro 16-bit responsive) y JavaScript mínimo sin dependencias externas.
- **Correo:** Cliente SMTP nativo sobre sockets PHP (`ssl://smtp.buzondecorreo.com:465`).

## Estado actual del proyecto
- **Fase 1 (Infraestructura):** Completada (`html/index.php`, `html/.htaccess`, `html/smw_core/`).
- **Fase 2 (Registro, autenticación, perfil, invitaciones, amistades, bloqueos y notificaciones):** Implementada.
  - Registro transaccional exclusivo mediante código de invitación.
  - Verificación de correo electrónico y reenvío con limitación de peticiones.
  - Inicio/cierre de sesión seguro, recuperación de contraseña y cambio de contraseña autenticado con invalidación global de sesiones (`session_version`).
  - ID público único (`SMW-XXXXXX`) con botón de copiado.
  - Perfil propio, edición (nickname, avatar SVG original, fecha de cumpleaños privada con cálculo dinámico de edad) y perfil público con privacidad por defecto.
  - Invitaciones configurables (usos, caducidad UTC, historial, revocación, enlace corto `/invite/{code}` con pre-relleno y bienvenida en `/register`, compartición nativa móvil/WhatsApp, tarjeta QR descargable 100% local con `super-marta-world.com` y envío opcional por correo electrónico sin retención de PII).
  - Búsqueda exclusiva por ID, solicitudes de amistad, aceptación automática ante solicitud inversa, amistades canónicas bidireccionales, bloqueos privados y notificaciones internas.
- **Fase 3 y extensiones (Mundo Tenerife, Minijuegos, PWA, Panel `/merengue` y Taller de Ideas):** Implementadas.
  - Mapa interactivo de Tenerife (`/worlds/tenerife`) y misiones jugables aisladas (`tenerife-airport`, `tenerife-hard-rock` con plano interactivo, Pin-Pon y Snorkel).
  - PWA instalable a pantalla completa (`manifest.webmanifest`, `sw.js`, `offline.html`).
  - Panel administrativo `/merengue` con autenticación aislada, analítica de usuarios, grafos de invitaciones/amistades, bloqueo reversible, eliminación controlada y **Buzón de ideas (`/merengue/suggestions`)**.
  - **Taller de Ideas (`/ideas`):** asistente visual infantil en 5 pasos acompañado por Merengue, con tarjetas ilustradas, pistas rápidas, preguntas guiadas adaptativas, vista previa en postal, seguimiento privado en «Mis ideas enviadas» y respuesta unidireccional vía `/notifications`.
