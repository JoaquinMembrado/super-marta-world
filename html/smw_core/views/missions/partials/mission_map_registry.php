<?php
declare(strict_types=1);
/**
 * Registro declarativo centralizado de mapas interactivos de etapas multi-fase.
 * Consumido por WorldController::playMission() y views/missions/play.php para evitar
 * duplicación de slugs, parciales, títulos y etiquetas de navegación.
 *
 * @return array<string, array{
 *     partial: string,
 *     immersive: bool,
 *     page_title_prefix: string,
 *     back_label: string,
 *     celebration_label: string
 * }>
 */

$airportConfig = [
    'partial' => __DIR__ . '/airport_map.php',
    'immersive' => true,
    'page_title_prefix' => 'Plano del aeropuerto: ',
    'back_label' => '← Plano del aeropuerto',
    'celebration_label' => '← Volver al plano del aeropuerto',
];

$hardRockConfig = [
    'partial' => __DIR__ . '/hard_rock_map.php',
    'immersive' => false,
    'page_title_prefix' => 'Plano del hotel: ',
    'back_label' => '← Plano del hotel',
    'celebration_label' => '← Volver al plano del hotel',
];

return [
    'tenerife-aeropuerto' => $airportConfig,
    'tenerife-airport' => $airportConfig,
    'tenerife-hard-rock-adeje' => $hardRockConfig,
    'tenerife-hard-rock' => $hardRockConfig,
];
