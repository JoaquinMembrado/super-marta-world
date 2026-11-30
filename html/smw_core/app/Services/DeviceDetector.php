<?php
declare(strict_types=1);

namespace SMW\Services;

use SMW\Core\Request;

/**
 * Detector propio de dispositivo, sistema operativo, navegador, resolución y modo PWA
 * en PHP puro sin dependencias externas.
 *
 * Combina:
 * 1. User-Agent Client Hints HTTP (Sec-CH-UA-*).
 * 2. Cabecera estándar User-Agent como respaldo universal (Safari, iOS, iPadOS, Firefox).
 * 3. Señales técnicas complementarias enviadas por smw-telemetry.js (pantalla, viewport, DPR,
 *    orientación, display_mode, max_touch_points y navigator.userAgentData).
 */
final class DeviceDetector
{
    /** @var array<int, string> */
    public const VALID_DEVICE_TYPES = ['mobile', 'tablet', 'desktop', 'bot', 'unknown'];

    /** @var array<int, string> */
    public const VALID_ORIENTATIONS = ['portrait', 'landscape', 'unknown'];

    /** @var array<int, string> */
    public const VALID_DISPLAY_MODES = ['pwa_standalone', 'browser', 'fullscreen', 'minimal_ui', 'unknown'];

    /**
     * Analiza las cabeceras HTTP de una petición y el payload opcional del cliente JS.
     *
     * @param Request|array<string, string> $requestOrHeaders
     * @param array<string, mixed> $clientPayload
     * @return array<string, mixed>
     */
    public function detect(Request|array $requestOrHeaders, array $clientPayload = []): array
    {
        $headers = [];
        if ($requestOrHeaders instanceof Request) {
            $headers = $requestOrHeaders->headers();
        } else {
            foreach ($requestOrHeaders as $k => $v) {
                if (is_string($k) && is_scalar($v)) {
                    $headers[strtolower($k)] = (string) $v;
                }
            }
        }

        $ua = trim((string) ($headers['user-agent'] ?? ''));
        $uaHash = $ua !== '' ? hash('sha256', $ua) : null;

        // 1. Extraer Client Hints HTTP + cliente JS (si existen)
        $clientHintsRaw = is_array($clientPayload['client_hints'] ?? null) ? $clientPayload['client_hints'] : [];

        $chPlatform = $this->cleanHintString($clientHintsRaw['platform'] ?? null, 48)
            ?? $this->cleanHeaderHint($headers['sec-ch-ua-platform'] ?? null, 48);

        $chPlatformVersion = $this->cleanVersionString($clientHintsRaw['platform_version'] ?? null)
            ?? $this->cleanVersionString($this->cleanHeaderHint($headers['sec-ch-ua-platform-version'] ?? null, 32));

        $chModel = $this->cleanHintString($clientHintsRaw['model'] ?? null, 80)
            ?? $this->cleanHeaderHint($headers['sec-ch-ua-model'] ?? null, 80);

        $chMobile = null;
        if (array_key_exists('mobile', $clientHintsRaw) && is_bool($clientHintsRaw['mobile'])) {
            $chMobile = $clientHintsRaw['mobile'];
        } elseif (isset($headers['sec-ch-ua-mobile'])) {
            $rawMob = trim($headers['sec-ch-ua-mobile']);
            if ($rawMob === '?1') {
                $chMobile = true;
            } elseif ($rawMob === '?0') {
                $chMobile = false;
            }
        }

        $chUaHeader = (string) ($headers['sec-ch-ua-full-version-list'] ?? $headers['sec-ch-ua'] ?? '');

        // 2. Sanitizar señales de pantalla/viewport/táctil/modo
        $screenWidth = $this->sanitizeDimension($clientPayload['screen_width'] ?? null, 200, 16384);
        $screenHeight = $this->sanitizeDimension($clientPayload['screen_height'] ?? null, 200, 16384);
        $viewportWidth = $this->sanitizeDimension($clientPayload['viewport_width'] ?? null, 100, 16384);
        $viewportHeight = $this->sanitizeDimension($clientPayload['viewport_height'] ?? null, 100, 16384);
        $dpr = $this->sanitizeDpr($clientPayload['device_pixel_ratio'] ?? null);
        $maxTouchPoints = $this->sanitizeNonNegativeInt($clientPayload['max_touch_points'] ?? null, 0, 32);

        $orientation = $this->sanitizeWhitelist($clientPayload['orientation'] ?? null, self::VALID_ORIENTATIONS, 'unknown');
        if ($orientation === 'unknown' && $viewportWidth !== null && $viewportHeight !== null) {
            $orientation = $viewportWidth >= $viewportHeight ? 'landscape' : 'portrait';
        } elseif ($orientation === 'unknown' && $screenWidth !== null && $screenHeight !== null) {
            $orientation = $screenWidth >= $screenHeight ? 'landscape' : 'portrait';
        }

        $displayMode = $this->sanitizeWhitelist($clientPayload['display_mode'] ?? null, self::VALID_DISPLAY_MODES, 'unknown');

        $resolutionBucket = ($screenWidth !== null && $screenHeight !== null)
            ? ($screenWidth . 'x' . $screenHeight)
            : null;

        // 3. Detectar bot, sistema operativo, marca/modelo, tipo de dispositivo y navegador
        $isBot = $this->isBotUserAgent($ua);

        $osName = 'Desconocido';
        $osVersion = null;
        $deviceBrand = null;
        $deviceModel = null;
        $deviceType = $isBot ? 'bot' : 'unknown';

        if (!$isBot) {
            $osResult = $this->detectOsAndDevice(
                $ua,
                $chPlatform,
                $chPlatformVersion,
                $chModel,
                $chMobile,
                $maxTouchPoints,
                $screenWidth,
                $screenHeight
            );
            $deviceType = $osResult['device_type'];
            $osName = $osResult['os_name'];
            $osVersion = $osResult['os_version'];
            $deviceBrand = $osResult['device_brand'];
            $deviceModel = $osResult['device_model'];
        }

        $browserResult = $this->detectBrowser($ua, $chUaHeader);
        $browserName = $browserResult['name'];
        $browserVersion = $browserResult['version'];

        $deviceLabel = self::buildDeviceLabel(
            $deviceType,
            $osName,
            $osVersion,
            $browserName,
            $displayMode,
            $deviceBrand,
            $deviceModel
        );

        $signatureHash = self::buildSignatureHash(
            $deviceType,
            $osName,
            $browserName,
            $resolutionBucket,
            $displayMode
        );

        return [
            'device_type' => $deviceType,
            'device_brand' => $deviceBrand,
            'device_model' => $deviceModel,
            'os_name' => $osName,
            'os_version' => $osVersion,
            'browser_name' => $browserName,
            'browser_version' => $browserVersion,
            'device_label' => $deviceLabel,
            'device_signature_hash' => $signatureHash,
            'screen_width' => $screenWidth,
            'screen_height' => $screenHeight,
            'viewport_width' => $viewportWidth,
            'viewport_height' => $viewportHeight,
            'device_pixel_ratio' => $dpr,
            'orientation' => $orientation,
            'display_mode' => $displayMode,
            'resolution_bucket' => $resolutionBucket,
            'user_agent_hash' => $uaHash,
        ];
    }

    public static function buildSignatureHash(
        string $deviceType,
        string $osName,
        string $browserName,
        ?string $resolutionBucket,
        string $displayMode
    ): string {
        $raw = strtolower(implode('|', [
            trim($deviceType),
            trim($osName),
            trim($browserName),
            trim((string) ($resolutionBucket ?? '')),
            trim($displayMode),
        ]));
        return hash('sha256', $raw);
    }

    public static function buildDeviceLabel(
        string $deviceType,
        string $osName,
        ?string $osVersion,
        string $browserName,
        string $displayMode,
        ?string $deviceBrand = null,
        ?string $deviceModel = null
    ): string {
        $typeLabel = self::deviceTypeLabel($deviceType);
        $parts = [$typeLabel];

        $osPart = $osName !== '' ? $osName : 'Desconocido';
        if ($osVersion !== null && $osVersion !== '') {
            $shortVer = self::shortenVersion($osVersion);
            if ($shortVer !== '') {
                $osPart .= ' ' . $shortVer;
            }
        }
        $parts[] = $osPart;

        if ($browserName !== '' && $browserName !== 'Desconocido') {
            $parts[] = $browserName;
        }

        $label = implode(' · ', $parts);

        if ($deviceModel !== null && $deviceModel !== '' && !str_contains(strtolower($label), strtolower($deviceModel))) {
            $modelText = ($deviceBrand !== null && $deviceBrand !== '' && !str_starts_with(strtolower($deviceModel), strtolower($deviceBrand)))
                ? ($deviceBrand . ' ' . $deviceModel)
                : $deviceModel;
            if (mb_strlen($label . ' · ' . $modelText, 'UTF-8') <= 128) {
                $label .= ' · ' . $modelText;
            }
        }

        if ($displayMode === 'pwa_standalone') {
            $label .= ' (PWA)';
        } elseif ($displayMode === 'fullscreen') {
            $label .= ' (Pantalla completa)';
        } elseif ($displayMode === 'minimal_ui') {
            $label .= ' (PWA mínima)';
        }

        return mb_substr($label, 0, 140, 'UTF-8');
    }

    public static function deviceTypeIcon(string $type): string
    {
        return match ($type) {
            'mobile' => '📱',
            'tablet' => '📲',
            'desktop' => '💻',
            'bot' => '🤖',
            default => '🖥',
        };
    }

    public static function deviceTypeLabel(string $type): string
    {
        return match ($type) {
            'mobile' => 'Móvil',
            'tablet' => 'Tablet',
            'desktop' => 'Escritorio',
            'bot' => 'Bot',
            default => 'Dispositivo',
        };
    }

    public static function displayModeLabel(string $mode): string
    {
        return match ($mode) {
            'pwa_standalone' => 'PWA instalada',
            'browser' => 'Navegador web',
            'fullscreen' => 'Pantalla completa',
            'minimal_ui' => 'PWA mínima',
            default => 'Desconocido',
        };
    }

    public static function displayModeShortBadge(string $mode): string
    {
        return match ($mode) {
            'pwa_standalone' => 'PWA',
            'fullscreen' => 'Full',
            'minimal_ui' => 'PWA',
            'browser' => 'Web',
            default => '—',
        };
    }

    public static function orientationLabel(string $orientation): string
    {
        return match ($orientation) {
            'portrait' => 'Vertical',
            'landscape' => 'Horizontal',
            default => '—',
        };
    }

    /**
     * @return array{device_type: string, os_name: string, os_version: ?string, device_brand: ?string, device_model: ?string}
     */
    private function detectOsAndDevice(
        string $ua,
        ?string $chPlatform,
        ?string $chPlatformVersion,
        ?string $chModel,
        ?bool $chMobile,
        ?int $maxTouchPoints,
        ?int $screenWidth,
        ?int $screenHeight
    ): array {
        $uaLower = strtolower($ua);
        $platformLower = $chPlatform !== null ? strtolower($chPlatform) : '';

        // Caso especial obligatorio: iPadOS moderno (Safari reporta Macintosh pero max_touch_points > 1)
        $isMacUa = str_contains($uaLower, 'macintosh') || str_contains($uaLower, 'mac os x');
        if (str_contains($uaLower, 'ipad') || ($isMacUa && $maxTouchPoints !== null && $maxTouchPoints > 1)) {
            $ver = null;
            if (preg_match('/CPU OS (\d+[_\.\d]*)/i', $ua, $m) === 1) {
                $ver = str_replace('_', '.', $m[1]);
            } elseif (preg_match('/Version\/(\d+(?:\.\d+)*)/i', $ua, $m) === 1) {
                $ver = $m[1];
            }
            return [
                'device_type' => 'tablet',
                'os_name' => 'iPadOS',
                'os_version' => $this->cleanVersionString($ver),
                'device_brand' => 'Apple',
                'device_model' => 'iPad',
            ];
        }

        // iPhone / iPod (iOS)
        if (str_contains($uaLower, 'iphone') || str_contains($uaLower, 'ipod')) {
            $ver = null;
            if (preg_match('/(?:iPhone )?OS (\d+[_\.\d]*)/i', $ua, $m) === 1) {
                $ver = str_replace('_', '.', $m[1]);
            }
            return [
                'device_type' => 'mobile',
                'os_name' => 'iOS',
                'os_version' => $this->cleanVersionString($ver),
                'device_brand' => 'Apple',
                'device_model' => str_contains($uaLower, 'ipod') ? 'iPod' : 'iPhone',
            ];
        }

        // Android (Client Hints o User-Agent)
        if ($platformLower === 'android' || str_contains($uaLower, 'android')) {
            $ver = $chPlatformVersion;
            if ($ver === null && preg_match('/Android\s+(\d+(?:\.\d+)*)/i', $ua, $m) === 1) {
                $ver = $m[1];
            }

            $rawModel = $chModel;
            if ($rawModel === null && preg_match('/Android[^;]*;\s*([^;\)]+?)(?:\s+Build\/|\))/i', $ua, $m) === 1) {
                $candidate = trim($m[1]);
                if ($candidate !== '' && strtoupper($candidate) !== 'K' && !preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $candidate)) {
                    $rawModel = mb_substr($candidate, 0, 80, 'UTF-8');
                }
            }

            $brand = $this->inferAndroidBrand($rawModel, $ua);
            $type = $this->inferAndroidDeviceType($uaLower, $chMobile, $rawModel, $screenWidth, $screenHeight);

            return [
                'device_type' => $type,
                'os_name' => 'Android',
                'os_version' => $this->cleanVersionString($ver),
                'device_brand' => $brand,
                'device_model' => $rawModel,
            ];
        }

        // Windows (incluyendo distinción precisa Windows 10 vs Windows 11 vía Sec-CH-UA-Platform-Version)
        if ($platformLower === 'windows' || str_contains($uaLower, 'windows')) {
            $winVersion = null;
            if ($platformLower === 'windows' && $chPlatformVersion !== null) {
                $major = (int) explode('.', $chPlatformVersion)[0];
                if ($major >= 13) {
                    $winVersion = '11';
                } elseif ($major >= 1) {
                    $winVersion = '10';
                }
            }
            if ($winVersion === null && preg_match('/Windows NT (\d+\.\d+)/i', $ua, $m) === 1) {
                $winVersion = match ($m[1]) {
                    '10.0' => '10/11',
                    '6.3' => '8.1',
                    '6.2' => '8',
                    '6.1' => '7',
                    default => $m[1],
                };
            }

            $type = str_contains($uaLower, 'windows phone') ? 'mobile' : 'desktop';
            return [
                'device_type' => $type,
                'os_name' => 'Windows',
                'os_version' => $this->cleanVersionString($winVersion),
                'device_brand' => null,
                'device_model' => $chModel,
            ];
        }

        // macOS
        if ($platformLower === 'macos' || $isMacUa) {
            $macVer = $chPlatformVersion;
            if ($macVer === null && preg_match('/Mac OS X (\d+[_\.\d]*)/i', $ua, $m) === 1) {
                $macVer = str_replace('_', '.', $m[1]);
            }
            return [
                'device_type' => 'desktop',
                'os_name' => 'macOS',
                'os_version' => $this->cleanVersionString($macVer),
                'device_brand' => 'Apple',
                'device_model' => $chModel,
            ];
        }

        // ChromeOS
        if ($platformLower === 'chrome os' || $platformLower === 'chromeos' || str_contains($uaLower, 'cros')) {
            return [
                'device_type' => 'desktop',
                'os_name' => 'ChromeOS',
                'os_version' => $this->cleanVersionString($chPlatformVersion),
                'device_brand' => null,
                'device_model' => $chModel,
            ];
        }

        // Linux
        if ($platformLower === 'linux' || str_contains($uaLower, 'linux') || str_contains($uaLower, 'x11')) {
            $os = 'Linux';
            if (str_contains($uaLower, 'ubuntu')) {
                $os = 'Ubuntu';
            } elseif (str_contains($uaLower, 'fedora')) {
                $os = 'Fedora';
            }
            return [
                'device_type' => $chMobile === true ? 'mobile' : 'desktop',
                'os_name' => $os,
                'os_version' => $this->cleanVersionString($chPlatformVersion),
                'device_brand' => null,
                'device_model' => $chModel,
            ];
        }

        // Respaldo genérico por móvil/tablet en UA o Client Hint
        $fallbackType = 'unknown';
        if ($chMobile === true || str_contains($uaLower, 'mobile')) {
            $fallbackType = 'mobile';
        } elseif (str_contains($uaLower, 'tablet') || str_contains($uaLower, 'silk/')) {
            $fallbackType = 'tablet';
        } elseif ($ua !== '') {
            $fallbackType = 'desktop';
        }

        return [
            'device_type' => $fallbackType,
            'os_name' => $chPlatform ?? 'Desconocido',
            'os_version' => $this->cleanVersionString($chPlatformVersion),
            'device_brand' => null,
            'device_model' => $chModel,
        ];
    }

    /**
     * @return array{name: string, version: ?string}
     */
    private function detectBrowser(string $ua, string $chUaHeader): array
    {
        // 1. Intentar Client Hints (Sec-CH-UA / Sec-CH-UA-Full-Version-List)
        if ($chUaHeader !== '') {
            $brands = $this->parseSecChUa($chUaHeader);
            $priority = [
                'Microsoft Edge' => 'Edge',
                'Opera' => 'Opera',
                'Brave' => 'Brave',
                'Samsung Internet' => 'Samsung Internet',
                'Vivaldi' => 'Vivaldi',
                'Google Chrome' => 'Chrome',
            ];
            foreach ($priority as $chBrand => $normalizedName) {
                if (isset($brands[$chBrand])) {
                    return [
                        'name' => $normalizedName,
                        'version' => $this->cleanVersionString($brands[$chBrand]),
                    ];
                }
            }
        }

        // 2. Fallback universal por User-Agent
        if ($ua === '') {
            return ['name' => 'Desconocido', 'version' => null];
        }

        $patterns = [
            ['Edge', '/(?:Edg|EdgA|EdgiOS)\/(\d+(?:\.\d+)*)/i'],
            ['Opera', '/(?:OPR|OPiOS)\/(\d+(?:\.\d+)*)/i'],
            ['Samsung Internet', '/SamsungBrowser\/(\d+(?:\.\d+)*)/i'],
            ['Vivaldi', '/Vivaldi\/(\d+(?:\.\d+)*)/i'],
            ['DuckDuckGo', '/DuckDuckGo\/(\d+(?:\.\d+)*)/i'],
            ['Firefox', '/(?:Firefox|FxiOS)\/(\d+(?:\.\d+)*)/i'],
            ['Chrome', '/(?:CriOS|Chrome)\/(\d+(?:\.\d+)*)/i'],
        ];

        foreach ($patterns as [$name, $regex]) {
            if (preg_match($regex, $ua, $m) === 1) {
                return [
                    'name' => $name,
                    'version' => $this->cleanVersionString($m[1]),
                ];
            }
        }

        if (str_contains($ua, 'Safari/')) {
            $ver = null;
            if (preg_match('/Version\/(\d+(?:\.\d+)*)/i', $ua, $m) === 1) {
                $ver = $m[1];
            }
            return [
                'name' => 'Safari',
                'version' => $this->cleanVersionString($ver),
            ];
        }

        return ['name' => 'Desconocido', 'version' => null];
    }

    /**
     * @return array<string, string>
     */
    private function parseSecChUa(string $header): array
    {
        $brands = [];
        if (preg_match_all('/"([^"]+)"\s*;\s*v="([^"]*)"/', $header, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                $brand = trim($m[1]);
                $ver = trim($m[2]);
                if ($brand === '' || str_contains(strtolower($brand), 'not') && str_contains(strtolower($brand), 'brand')) {
                    continue;
                }
                $brands[$brand] = $ver;
            }
        }
        return $brands;
    }

    private function inferAndroidBrand(?string $model, string $ua): ?string
    {
        $haystack = strtolower(($model ?? '') . ' ' . $ua);
        $map = [
            'Samsung' => ['sm-', 'samsung', 'galaxy', 'gt-', 'sc-'],
            'Google' => ['pixel'],
            'Xiaomi' => ['xiaomi', 'redmi', 'poco', 'mi ', '220', '230', '240'],
            'Motorola' => ['moto ', 'motorola'],
            'OnePlus' => ['oneplus'],
            'Huawei' => ['huawei', 'honor', 'els-', 'vog-'],
            'OPPO' => ['oppo', 'cph'],
            'Realme' => ['realme', 'rmx'],
            'Lenovo' => ['lenovo', 'tb-'],
            'Sony' => ['xperia', 'xq-'],
            'Nokia' => ['nokia'],
            'Amazon' => ['kf', 'silk/'],
        ];

        foreach ($map as $brand => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($haystack, $needle)) {
                    return $brand;
                }
            }
        }
        return null;
    }

    private function inferAndroidDeviceType(
        string $uaLower,
        ?bool $chMobile,
        ?string $model,
        ?int $screenWidth,
        ?int $screenHeight
    ): string {
        $modelLower = strtolower($model ?? '');
        if (
            str_contains($modelLower, 'tab')
            || str_contains($modelLower, 'pad')
            || str_contains($uaLower, 'tablet')
            || str_contains($uaLower, 'silk/')
        ) {
            return 'tablet';
        }

        if ($chMobile === true || str_contains($uaLower, 'mobile')) {
            return 'mobile';
        }

        if ($chMobile === false) {
            return 'tablet';
        }

        if ($screenWidth !== null && $screenHeight !== null) {
            $minSide = min($screenWidth, $screenHeight);
            if ($minSide >= 600) {
                return 'tablet';
            }
            return 'mobile';
        }

        return 'tablet';
    }

    private function isBotUserAgent(string $ua): bool
    {
        if ($ua === '') {
            return false;
        }
        return preg_match(
            '/(bot|crawler|spider|slurp|mediapartners|facebookexternalhit|whatsapp|telegrambot|discordbot|bingpreview|lighthouse|headlesschrome|curl\/|wget\/|python-requests|uptimerobot)/i',
            $ua
        ) === 1;
    }

    private function cleanHeaderHint(?string $raw, int $maxLen): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw, " \t\n\r\0\x0B\"'");
        return $this->cleanHintString($trimmed, $maxLen);
    }

    private function cleanHintString(mixed $raw, int $maxLen): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', trim($raw)) ?? '';
        if ($clean === '') {
            return null;
        }
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }

    private function cleanVersionString(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $clean = trim($raw, " \t\n\r\0\x0B\"'");
        if ($clean === '' || $clean === '0' || $clean === '0.0.0') {
            return null;
        }
        if (preg_match('/^[0-9][0-9A-Za-z._\/-]{0,31}$/', $clean) !== 1) {
            return null;
        }
        return substr($clean, 0, 32);
    }

    private static function shortenVersion(string $version): string
    {
        $parts = explode('.', $version);
        if (count($parts) >= 2) {
            $second = $parts[1];
            if ($second === '0' && count($parts) >= 3 && $parts[2] === '0') {
                return $parts[0];
            }
            return $parts[0] . '.' . $second;
        }
        return $version;
    }

    private function sanitizeDimension(mixed $raw, int $min, int $max): ?int
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $val = (int) round((float) $raw);
        if ($val < $min || $val > $max) {
            return null;
        }
        return $val;
    }

    private function sanitizeDpr(mixed $raw): ?float
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $val = round((float) $raw, 2);
        if ($val < 0.50 || $val > 6.00) {
            return null;
        }
        return $val;
    }

    private function sanitizeNonNegativeInt(mixed $raw, int $min, int $max): ?int
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $val = (int) $raw;
        if ($val < $min || $val > $max) {
            return null;
        }
        return $val;
    }

    /**
     * @param array<int, string> $allowed
     */
    private function sanitizeWhitelist(mixed $raw, array $allowed, string $fallback): string
    {
        if (!is_string($raw)) {
            return $fallback;
        }
        $val = trim(strtolower($raw));
        return in_array($val, $allowed, true) ? $val : $fallback;
    }
}
