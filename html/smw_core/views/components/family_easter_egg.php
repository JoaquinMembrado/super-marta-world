<?php
declare(strict_types=1);
/**
 * Easter egg secreto reutilizable 16-bit SVG — Padre (45) y Hermano (13).
 * Arte 100% vectorial SVG sin fotografías reales ni nombres personales.
 *
 * Variables de configuración esperadas en `$familyEasterEggConfig` (array):
 * - x (float|int): Coordenada X en el viewBox del SVG padre.
 * - y (float|int): Coordenada Y en el viewBox del SVG padre.
 * - scale (float): Escala opcional del grupo (por defecto 1.0).
 * - variant (string): 'classic' (Aeropuerto / Isla de Tenerife) | 'resort' (Hotel Hard Rock).
 * - href (string): Ancla del panel de diálogo ('#smw-mission-poi-panel' o '#smw-world-poi-panel').
 * - poi_id (string): Identificador único del easter egg en la escena.
 * - title (string): Título discreto mostrado en el cuadro de diálogo.
 * - icon (string): Emoji del cuadro de diálogo (por defecto '👋').
 * - aria_label (string): Etiqueta accesible del botón SVG.
 * - class_extra (string): Clases CSS adicionales en el enlace <a>.
 * - shadow_color (string): Color de la sombra en el suelo (por defecto '#183d1f').
 *
 * @var array<string, mixed> $familyEasterEggConfig
 * @var callable|null $e
 */

$escape = (isset($e) && is_callable($e))
    ? $e
    : static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$cfg = isset($familyEasterEggConfig) && is_array($familyEasterEggConfig) ? $familyEasterEggConfig : [];

$eggX = (float) ($cfg['x'] ?? 0);
$eggY = (float) ($cfg['y'] ?? 0);
$eggScale = (float) ($cfg['scale'] ?? 1.0);
$eggVariant = (string) ($cfg['variant'] ?? 'classic');
$eggHref = (string) ($cfg['href'] ?? '#smw-mission-poi-panel');
$eggPoiId = (string) ($cfg['poi_id'] ?? 'family-welcome');
$eggTitle = (string) ($cfg['title'] ?? 'Comité de Bienvenida');
$eggIcon = (string) ($cfg['icon'] ?? '👋');
$eggAriaLabel = (string) ($cfg['aria_label'] ?? 'Saludar a las dos personas escondidas en el mapa');
$eggClassExtra = trim((string) ($cfg['class_extra'] ?? ''));
$eggShadowColor = (string) ($cfg['shadow_color'] ?? '#183d1f');

$isResort = ($eggVariant === 'resort');

// Banco compartido de frases cariñosas aleatorias (sin nombres reales)
$affectionateMessages = $cfg['messages'] ?? [
    '¡Bienvenid@! Espero que te diviertas.',
    '¡Bienvenid@, esperamos que te diviertas mucho en esta aventura!',
    '¡Qué alegría verte por aquí! Disfruta a lo grande de cada reto.',
    '¡Un abrazo enorme desde Tenerife! Sabemos que lo vas a hacer genial.',
    '¡Hola! Nos hace muchísima ilusión acompañarte en este viaje.',
    '¡Ánimo, explorador@! Cada paso en la isla trae una nueva sonrisa.',
    '¡Disfruta del sol, del mar y de todos los secretos de la isla!',
    '¡Qué bien lo estás haciendo! Aquí estamos siempre animándote.',
];

$messagesJson = json_encode(array_values($affectionateMessages), JSON_UNESCAPED_UNICODE);
if ($messagesJson === false) {
    $messagesJson = '["¡Bienvenid@! Espero que te diviertas."]';
}
$fallbackMessage = (string) ($affectionateMessages[0] ?? '¡Bienvenid@! Espero que te diviertas.');

$transformAttr = 'translate(' . $eggX . ', ' . $eggY . ')' . (abs($eggScale - 1.0) > 0.001 ? (' scale(' . $eggScale . ')') : '');
$linkClasses = trim('smw-map-easter-egg ' . $eggClassExtra);
?>
<a href="<?= $escape($eggHref) ?>"
   role="button"
   class="<?= $escape($linkClasses) ?>"
   data-poi-id="<?= $escape($eggPoiId) ?>"
   data-poi-icon="<?= $escape($eggIcon) ?>"
   data-poi-title="<?= $escape($eggTitle) ?>"
   data-poi-message="<?= $escape($fallbackMessage) ?>"
   data-poi-messages="<?= $escape($messagesJson) ?>"
   aria-label="<?= $escape($eggAriaLabel) ?>">
    <g transform="<?= $escape($transformAttr) ?>">
        <!-- Área táctil/clicable ampliada invisible (>= 38x38 unidades SVG) para pulsar cómodamente en móvil -->
        <rect x="-9" y="-7" width="46" height="40" rx="6" fill="transparent"/>

        <!-- Sombras sutiles en el suelo -->
        <ellipse cx="5" cy="24.5" rx="6" ry="2.1" fill="<?= $escape($eggShadowColor) ?>" opacity="0.4"/>
        <ellipse cx="18.5" cy="24.5" rx="5" ry="1.9" fill="<?= $escape($eggShadowColor) ?>" opacity="0.4"/>

        <?php if ($isResort): ?>
            <!-- Pequeño guiño veraniego en el suelo junto al hermano: flotador mini de piscina -->
            <ellipse cx="26.2" cy="23.6" rx="3.4" ry="1.6" fill="#183d1f" opacity="0.32"/>
            <ellipse cx="26.2" cy="22.4" rx="3.4" ry="2.1" fill="#f43f5e" stroke="#881337" stroke-width="0.6"/>
            <path d="M 24.1,21.4 Q 26.2,20.5 28.3,21.4" fill="none" stroke="#fef08a" stroke-width="0.85"/>
            <ellipse cx="26.2" cy="22.4" rx="1.3" ry="0.75" fill="#e8cf91"/>
        <?php endif; ?>

        <!-- PADRE (45 años, 24u de altura, a la izquierda) -->
        <g>
            <!-- Brazo izquierdo levantado saludando suavemente -->
            <g transform="translate(0.5, 10.5)">
                <g class="smw-easter-wave-arm smw-ap-wave-arm">
                    <rect x="-3.4" y="-4.5" width="2.4" height="5.5" rx="1" fill="#f8fafc" stroke="#1c1917" stroke-width="0.6"/>
                    <rect x="-3.6" y="-6.2" width="2.6" height="2.4" rx="0.8" fill="#f5cba7" stroke="#1c1917" stroke-width="0.5"/>
                </g>
            </g>
            <!-- Brazo derecho relajado -->
            <rect x="8.8" y="10.2" width="2.1" height="5.6" rx="0.8" fill="#f5cba7" stroke="#1c1917" stroke-width="0.5"/>

            <?php if ($isResort): ?>
                <!-- Pantalón corto veraniego beige + piernas al sol + sandalias -->
                <rect x="1.7" y="17.2" width="3.0" height="3.0" fill="#d6b37e" stroke="#5c4324" stroke-width="0.5"/>
                <rect x="5.2" y="17.2" width="3.0" height="3.0" fill="#d6b37e" stroke="#5c4324" stroke-width="0.5"/>
                <rect x="2.0" y="20.1" width="2.4" height="2.5" fill="#f5cba7" stroke="#1c1917" stroke-width="0.45"/>
                <rect x="5.5" y="20.1" width="2.4" height="2.5" fill="#f5cba7" stroke="#1c1917" stroke-width="0.45"/>
                <rect x="1.5" y="22.5" width="3.2" height="1.4" rx="0.5" fill="#1d4ed8"/>
                <rect x="5.2" y="22.5" width="3.2" height="1.4" rx="0.5" fill="#1d4ed8"/>
            <?php else: ?>
                <!-- Piernas y pantalón oscuro -->
                <rect x="1.8" y="17.2" width="2.9" height="5.4" fill="#273244" stroke="#111827" stroke-width="0.5"/>
                <rect x="5.2" y="17.2" width="2.9" height="5.4" fill="#273244" stroke="#111827" stroke-width="0.5"/>
                <!-- Zapatos oscuros -->
                <rect x="1.4" y="22.4" width="3.3" height="1.6" rx="0.5" fill="#18181b"/>
                <rect x="5.2" y="22.4" width="3.3" height="1.6" rx="0.5" fill="#18181b"/>
            <?php endif; ?>

            <!-- Camiseta blanca con franja inferior de rayas horizontales azules -->
            <rect x="1.2" y="9.4" width="7.6" height="8.0" rx="1" fill="#f8fafc" stroke="#1c1917" stroke-width="0.65"/>
            <rect x="1.5" y="13.2" width="7.0" height="1.1" fill="#2563eb"/>
            <rect x="1.5" y="14.9" width="7.0" height="1.1" fill="#1d4ed8"/>
            <rect x="1.5" y="16.4" width="7.0" height="0.8" fill="#2563eb"/>

            <!-- Cabeza con piel cálida clara -->
            <rect x="1.6" y="1.6" width="6.8" height="7.4" rx="2.2" fill="#f5cba7" stroke="#1c1917" stroke-width="0.65"/>
            <!-- Pelo corto castaño oscuro con entradas sutiles -->
            <path d="M 1.6,4.2 L 1.6,2.8 Q 2.4,1.3 5.0,1.3 Q 7.6,1.3 8.4,2.8 L 8.4,4.2 L 7.4,3.3 L 6.6,2.7 L 5.0,2.5 L 3.4,2.7 L 2.6,3.3 Z"
                  fill="#3d2415"/>

            <?php if ($isResort): ?>
                <!-- Gafas de sol 16-bit veraniegas -->
                <rect x="2.2" y="4.1" width="2.4" height="1.7" rx="0.5" fill="#0f172a"/>
                <rect x="5.4" y="4.1" width="2.4" height="1.7" rx="0.5" fill="#0f172a"/>
                <rect x="4.5" y="4.5" width="1.0" height="0.6" fill="#0f172a"/>
                <rect x="2.5" y="4.4" width="0.8" height="0.5" fill="#38bdf8" opacity="0.85"/>
                <rect x="5.7" y="4.4" width="0.8" height="0.5" fill="#38bdf8" opacity="0.85"/>
            <?php else: ?>
                <!-- Ojos pixel -->
                <rect x="3.2" y="4.5" width="1.1" height="1.1" fill="#1c1917"/>
                <rect x="5.7" y="4.5" width="1.1" height="1.1" fill="#1c1917"/>
            <?php endif; ?>

            <!-- Barba oscura recortada con un toque grisáceo sutil -->
            <path d="M 1.8,6.6 L 2.8,6.8 L 3.8,7.4 L 6.2,7.4 L 7.2,6.8 L 8.2,6.6 L 8.0,8.2 Q 5.0,9.4 2.0,8.2 Z"
                  fill="#3a2316"/>
            <rect x="3.0" y="7.6" width="0.9" height="0.7" fill="#9ca3af" opacity="0.85"/>
            <rect x="6.1" y="7.8" width="0.8" height="0.6" fill="#9ca3af" opacity="0.8"/>
            <!-- Sonrisa amable -->
            <rect x="4.1" y="7.1" width="1.8" height="0.7" rx="0.3" fill="#fef3c7"/>
        </g>

        <!-- HERMANO (13 años, 19u de altura, justo a su lado derecho) -->
        <g transform="translate(13.5, 5)">
            <!-- Brazos -->
            <rect x="0.2" y="7.8" width="1.8" height="4.8" rx="0.7" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.5"/>
            <rect x="8.0" y="7.8" width="1.8" height="4.8" rx="0.7" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.5"/>

            <?php if ($isResort): ?>
                <!-- Bañador / pantalón corto turquesa + piernas al sol + chanclas -->
                <rect x="2.0" y="13.4" width="2.7" height="2.4" fill="#0284c7" stroke="#0c4a6e" stroke-width="0.5"/>
                <rect x="5.2" y="13.4" width="2.7" height="2.4" fill="#0284c7" stroke="#0c4a6e" stroke-width="0.5"/>
                <rect x="2.2" y="15.7" width="2.2" height="2.0" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.45"/>
                <rect x="5.4" y="15.7" width="2.2" height="2.0" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.45"/>
                <rect x="1.8" y="17.7" width="3.0" height="1.3" rx="0.5" fill="#0f172a"/>
                <rect x="5.2" y="17.7" width="3.0" height="1.3" rx="0.5" fill="#0f172a"/>
            <?php else: ?>
                <!-- Piernas y pantalón oscuro -->
                <rect x="2.1" y="13.4" width="2.6" height="4.3" fill="#1f2937" stroke="#111827" stroke-width="0.5"/>
                <rect x="5.2" y="13.4" width="2.6" height="4.3" fill="#1f2937" stroke="#111827" stroke-width="0.5"/>
                <!-- Zapatillas -->
                <rect x="1.8" y="17.6" width="3.0" height="1.4" rx="0.5" fill="#18181b"/>
                <rect x="5.2" y="17.6" width="3.0" height="1.4" rx="0.5" fill="#18181b"/>
            <?php endif; ?>

            <!-- Camiseta azul marino con diminuto detalle blanco en el pecho -->
            <rect x="1.6" y="7.2" width="6.8" height="6.4" rx="1" fill="#1e3a6e" stroke="#0f172a" stroke-width="0.65"/>
            <rect x="5.6" y="9.1" width="1.5" height="1.5" rx="0.3" fill="#f8fafc"/>

            <!-- Cabeza con piel cálida clara -->
            <rect x="1.9" y="1.0" width="6.2" height="6.1" rx="2.0" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.65"/>
            <!-- Pelo castaño claro / rubio oscuro con flequillo despeinado hacia delante -->
            <path d="M 1.6,3.4 Q 1.6,0.4 5.0,0.4 Q 8.4,0.4 8.4,3.4 L 7.5,2.6 L 6.7,3.5 L 5.6,2.4 L 4.5,3.6 L 3.4,2.5 L 2.4,3.4 Z"
                  fill="#a6743c" stroke="#5c3d1e" stroke-width="0.45" stroke-linejoin="round"/>

            <?php if ($isResort): ?>
                <!-- Gafas de sol 16-bit frescas -->
                <rect x="2.4" y="3.7" width="2.2" height="1.5" rx="0.45" fill="#0f172a"/>
                <rect x="5.4" y="3.7" width="2.2" height="1.5" rx="0.45" fill="#0f172a"/>
                <rect x="4.5" y="4.1" width="1.0" height="0.5" fill="#0f172a"/>
                <rect x="2.7" y="4.0" width="0.7" height="0.45" fill="#22d3ee" opacity="0.85"/>
                <rect x="5.7" y="4.0" width="0.7" height="0.45" fill="#22d3ee" opacity="0.85"/>
            <?php else: ?>
                <!-- Ojos simpáticos -->
                <rect x="3.3" y="4.1" width="1.0" height="1.0" fill="#1c1917"/>
                <rect x="5.7" y="4.1" width="1.0" height="1.0" fill="#1c1917"/>
            <?php endif; ?>

            <!-- Sonrisa -->
            <path d="M 3.9,5.6 Q 5.0,6.4 6.1,5.6" fill="none" stroke="#7c2d12" stroke-width="0.7" stroke-linecap="round"/>
        </g>
    </g>
</a>
