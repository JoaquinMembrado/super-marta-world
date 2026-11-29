# Guía de desarrollo — Super Marta World (PHP 8.5)

## Convenciones técnicas
- PHP **8.5** con `declare(strict_types=1);` al inicio de cada archivo PHP.
- Tipado estricto y parámetros explícitamente nulables (`?Type $param = null`) compatibles con PHP 8.5.
- Namespace `SMW\` mapeado a `html/smw_core/app/` mediante el autoloader nativo en `html/index.php` (sin Composer).
- Consultas SQL preparadas con PDO (`ATTR_EMULATE_PREPARES => false`), `utf8mb4` y zona horaria `UTC` (`SET time_zone = '+00:00'`).
- Escape HTML obligatorio en vistas con `Sanitizer::html()` o el helper `$e(...)` (`ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`).
- Toda acción `POST` autenticada que modifique estado debe verificar CSRF y aplicar patrón PRG (Post/Redirect/Get) con mensajes flash de `SessionManager`.

## Despliegue y cambios de esquema
- Subida mediante SFTP conservando permisos `0755`/`0644` y sin modificar `html/.htaccess`.
- Cualquier cambio de esquema MySQL 8 se prepara como archivo `.sql` incremental en `html/smw_core/database/migrations/` para importar manualmente mediante phpMyAdmin (sin ejecutores SQL web ni rutas públicas de instalación).

## Estándar de diseño y análisis para etapas multi-fase (Mapas inmersivos)
- **Regla común obligatoria:** Toda etapa/misión con **más de una fase activa** debe representarse mediante una **imagen / mapa interactivo visual** (partiendo de una imagen de referencia en `referencias/` y traducida a SVG 16-bit original), renderizado en modo **inmersivo full-bleed** análogo al mapa de Tenerife (`views/world/map.php`) y a pantalla completa:
  - Sin tarjetas contenedoras, sin marcos exteriores, sin bloques largos de texto ni grids de tarjetas debajo del mapa.
  - Con un **HUD flotante compacto integrado** que muestre el resumen de los retos de la etapa, su estado/avance (`X/Y`, porcentaje, sello), acceso rápido a cada fase, modal de detalle bajo demanda, botón de pantalla completa y control de orientación horizontal en móvil/tablet.
  - Con controlador JS y estilos compartidos para evitar duplicación entre mapas de etapas.
- **Preguntas obligatorias en futuros análisis:** Antes de redactar un prompt o iniciar el desarrollo de cualquier nueva etapa con más de una fase, la IA analista/diseñadora debe preguntar al usuario sobre el diseño del mapa:
  1. Si aportará una imagen de referencia en `referencias/` o prefiere definir primero el concepto visual.
  2. Escenario, perspectiva, atmósfera 16-bit y lugares/hitos clave que deben verse.
  3. Ubicación e iconos de los nodos de cada fase (y si hay ruta visual sugerida).
  4. Puntos de interés decorativos (POIs) y posibles *easter eggs* (100% SVG original, sin fotos reales ni nombres reales).
  5. Textos cortos para el resumen integrado de retos en el HUD y etiqueta de regreso desde los minijuegos.
