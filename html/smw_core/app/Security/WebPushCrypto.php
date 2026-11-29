<?php
declare(strict_types=1);

namespace SMW\Security;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Utilidades criptográficas nativas (PHP 8.4/8.5 + OpenSSL sin Composer) para Web Push:
 * - Generación de claves VAPID P-256 (`prime256v1`).
 * - Firma VAPID JWT `ES256` (RFC 8292) con conversión ASN.1 DER -> IEEE P1363 (64 bytes).
 * - Cifrado de payload `aes128gcm` (RFC 8291 §3.3–3.4 + RFC 8188).
 * - Validación anti-SSRF estricta de endpoints Web Push.
 */
final class WebPushCrypto
{
    public const RECORD_SIZE = 4096;
    public const MAX_PAYLOAD_BYTES = 3072;

    /**
     * Prefijo ASN.1 DER SubjectPublicKeyInfo para clave pública EC P-256 descomprimida (65 bytes).
     */
    private const P256_SPKI_PREFIX_HEX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): ?string
    {
        $clean = trim($encoded);
        if ($clean === '' || preg_match('/^[A-Za-z0-9\-_=]+$/', $clean) !== 1) {
            return null;
        }
        $clean = rtrim($clean, '=');
        if ($clean === '') {
            return null;
        }
        $remainder = strlen($clean) % 4;
        if ($remainder === 1) {
            return null;
        }
        if ($remainder > 0) {
            $clean .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($clean, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : null;
    }

    /**
     * Genera un par de claves EC P-256 en formato Base64URL listo para VAPID (`config.local.php`).
     *
     * @return array{public_key: string, private_key: string, public_raw: string, private_raw: string}
     */
    public static function generateVapidKeyPair(): array
    {
        if (!extension_loaded('openssl')) {
            throw new RuntimeException('La extensión OpenSSL de PHP no está disponible.');
        }

        $key = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);

        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo generar el par EC prime256v1 con OpenSSL.');
        }

        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || !isset($details['ec']) || !is_array($details['ec'])) {
            throw new RuntimeException('No se pudieron extraer los parámetros EC de la clave generada.');
        }

        $x = str_pad((string) ($details['ec']['x'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $y = str_pad((string) ($details['ec']['y'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $d = str_pad((string) ($details['ec']['d'] ?? ''), 32, "\x00", STR_PAD_LEFT);

        if (strlen($x) !== 32 || strlen($y) !== 32 || strlen($d) !== 32) {
            throw new RuntimeException('Tamaño inesperado en las coordenadas P-256 generadas.');
        }

        $publicRaw = "\x04" . $x . $y;

        return [
            'public_key' => self::base64UrlEncode($publicRaw),
            'private_key' => self::base64UrlEncode($d),
            'public_raw' => $publicRaw,
            'private_raw' => $d,
        ];
    }

    /**
     * Valida sintácticamente un endpoint Web Push y rechaza esquemas no HTTPS, credenciales,
     * puertos no estándar, hosts locales o IPs literales (protección anti-SSRF).
     *
     * @return array{ok: bool, audience?: string, host?: string, error?: string}
     */
    public static function validateEndpointSyntax(string $endpoint): array
    {
        $clean = trim($endpoint);
        if ($clean === '' || strlen($clean) > 512 || preg_match('/[\x00-\x20\x7F]/', $clean) === 1) {
            return ['ok' => false, 'error' => 'Endpoint Web Push vacío o con caracteres no válidos.'];
        }

        $parts = parse_url($clean);
        if (!is_array($parts)) {
            return ['ok' => false, 'error' => 'Formato de URL de endpoint no válido.'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return ['ok' => false, 'error' => 'El endpoint Web Push debe utilizar obligatoriamente HTTPS.'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'El endpoint Web Push no puede incluir credenciales en la URL.'];
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '' || strlen($host) > 253) {
            return ['ok' => false, 'error' => 'Host del endpoint Web Push no válido.'];
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return ['ok' => false, 'error' => 'Solo se permite el puerto HTTPS estándar (443) en endpoints Push.'];
        }

        // Rechazar literales IPv4 / IPv6 (los servicios Push públicos usan siempre dominios)
        $unbracketedHost = trim($host, '[]');
        if (filter_var($unbracketedHost, FILTER_VALIDATE_IP) !== false) {
            return ['ok' => false, 'error' => 'No se permiten direcciones IP directas como endpoint Push.'];
        }

        if (!str_contains($host, '.') || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return ['ok' => false, 'error' => 'El dominio del endpoint Push no es válido.'];
        }

        $forbiddenSuffixes = ['.localhost', '.local', '.localdomain', '.internal', '.home.arpa', '.lan', '.corp', '.intranet'];
        if ($host === 'localhost') {
            return ['ok' => false, 'error' => 'Host local no permitido como endpoint Push.'];
        }
        foreach ($forbiddenSuffixes as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return ['ok' => false, 'error' => 'Dominio privado/local no permitido como endpoint Push.'];
            }
        }

        return [
            'ok' => true,
            'host' => $host,
            'audience' => 'https://' . $host,
        ];
    }

    /**
     * Valida sintaxis y resolución DNS del endpoint para impedir SSRF hacia redes internas,
     * loopback (`127.0.0.0/8`, `::1`), RFC1918, CGNAT (`100.64.0.0/10`) o link-local (`169.254.0.0/16`).
     *
     * @return array{ok: bool, audience?: string, host?: string, resolved_ips?: array<int, string>, error?: string}
     */
    public static function validateEndpointForDelivery(string $endpoint): array
    {
        $syntax = self::validateEndpointSyntax($endpoint);
        if (!$syntax['ok']) {
            return $syntax;
        }

        $host = (string) $syntax['host'];
        $resolvedIps = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (is_string($rec['ip'] ?? null)) {
                        $resolvedIps[] = $rec['ip'];
                    }
                    if (is_string($rec['ipv6'] ?? null)) {
                        $resolvedIps[] = $rec['ipv6'];
                    }
                }
            }
        }

        if ($resolvedIps === []) {
            $ipv4List = @gethostbynamel($host);
            if (is_array($ipv4List)) {
                foreach ($ipv4List as $ip) {
                    if (is_string($ip)) {
                        $resolvedIps[] = $ip;
                    }
                }
            }
        }

        $resolvedIps = array_values(array_unique($resolvedIps));
        if ($resolvedIps === []) {
            return ['ok' => false, 'error' => 'No se pudo resolver el dominio público del servicio Push.'];
        }

        foreach ($resolvedIps as $ip) {
            if (!self::isPublicIp($ip)) {
                return ['ok' => false, 'error' => 'El dominio del endpoint resuelve a una IP privada o reservada (bloqueado por seguridad).'];
            }
        }

        $syntax['resolved_ips'] = $resolvedIps;
        return $syntax;
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Bloquear también rango CGNAT 100.64.0.0/10 (RFC 6598)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $uLong = (int) sprintf('%u', $long);
            if ($uLong >= 1681915904 && $uLong <= 1686110207) {
                return false;
            }
        }

        return true;
    }

    /**
     * Valida las claves de suscripción del navegador (`p256dh` de 65 bytes sin comprimir y `auth` de 16 bytes).
     *
     * @return array{ok: bool, p256dh_raw?: string, auth_raw?: string, error?: string}
     */
    public static function validateSubscriptionKeys(string $p256dhBase64Url, string $authBase64Url): array
    {
        $p256dhRaw = self::base64UrlDecode($p256dhBase64Url);
        if ($p256dhRaw === null || strlen($p256dhRaw) !== 65 || $p256dhRaw[0] !== "\x04") {
            return ['ok' => false, 'error' => 'La clave pública p256dh del dispositivo no es válida (se esperan 65 bytes P-256 sin comprimir).'];
        }

        $authRaw = self::base64UrlDecode($authBase64Url);
        if ($authRaw === null || strlen($authRaw) !== 16) {
            return ['ok' => false, 'error' => 'El secreto auth del dispositivo no es válido (se esperan 16 bytes).'];
        }

        return [
            'ok' => true,
            'p256dh_raw' => $p256dhRaw,
            'auth_raw' => $authRaw,
        ];
    }

    /**
     * Construye el token JWT VAPID firmado con `ES256` (RFC 8292) y la cabecera `Authorization`.
     *
     * @return array{jwt: string, authorization: string, audience: string, exp: int}
     */
    public static function buildVapidHeaders(
        string $audience,
        string $subject,
        string $vapidPublicKeyBase64Url,
        string $vapidPrivateKeyOrPem,
        ?int $nowTimestamp = null,
        int $expirationSeconds = 43200
    ): array {
        $cleanAud = rtrim(trim($audience), '/');
        $cleanSub = trim($subject);
        if ($cleanAud === '' || !str_starts_with($cleanAud, 'https://')) {
            throw new RuntimeException('Audiencia VAPID inválida.');
        }
        if ($cleanSub === '' || (!str_starts_with($cleanSub, 'mailto:') && !str_starts_with($cleanSub, 'https://'))) {
            throw new RuntimeException('El campo vapid_subject debe comenzar por mailto: o https://.');
        }

        $pubRaw = self::base64UrlDecode($vapidPublicKeyBase64Url);
        if ($pubRaw === null || strlen($pubRaw) !== 65 || $pubRaw[0] !== "\x04") {
            throw new RuntimeException('La clave pública VAPID no tiene formato P-256 descomprimido válido (65 bytes).');
        }

        $privateKey = self::loadVapidPrivateKey($vapidPrivateKeyOrPem, $pubRaw);

        $now = $nowTimestamp ?? time();
        $ttl = max(60, min(86400, $expirationSeconds));
        $exp = $now + $ttl;

        $headerJson = json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $payloadJson = json_encode([
            'aud' => $cleanAud,
            'exp' => $exp,
            'sub' => $cleanSub,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $signingInput = self::base64UrlEncode($headerJson) . '.' . self::base64UrlEncode($payloadJson);

        $derSignature = '';
        $signed = openssl_sign($signingInput, $derSignature, $privateKey, OPENSSL_ALGO_SHA256);
        if ($signed !== true || $derSignature === '') {
            throw new RuntimeException('Error al firmar el JWT VAPID con OpenSSL ES256.');
        }

        $rawSignature = self::derSignatureToRaw($derSignature, 32);
        $jwt = $signingInput . '.' . self::base64UrlEncode($rawSignature);
        $canonicalPublicKey = self::base64UrlEncode($pubRaw);

        return [
            'jwt' => $jwt,
            'authorization' => 'vapid t=' . $jwt . ', k=' . $canonicalPublicKey,
            'audience' => $cleanAud,
            'exp' => $exp,
        ];
    }

    /**
     * Verifica una firma JWT VAPID ES256 contra la clave pública VAPID (útil para diagnóstico y pruebas unitarias).
     */
    public static function verifyVapidJwt(string $jwt, string $vapidPublicKeyBase64Url): bool
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }
        $rawSig = self::base64UrlDecode($parts[2]);
        $pubRaw = self::base64UrlDecode($vapidPublicKeyBase64Url);
        if ($rawSig === null || strlen($rawSig) !== 64 || $pubRaw === null || strlen($pubRaw) !== 65) {
            return false;
        }

        $derSig = self::rawSignatureToDer($rawSig);
        $pubKey = openssl_pkey_get_public(self::p256PublicKeyToPem($pubRaw));
        if (!$pubKey instanceof OpenSSLAsymmetricKey) {
            return false;
        }

        return openssl_verify($parts[0] . '.' . $parts[1], $derSig, $pubKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Cifra un payload JSON de Web Push con `aes128gcm` conforme a RFC 8291 §3.3–3.4 y RFC 8188.
     *
     * @return array{body: string, salt: string, local_public_key: string, cek: string, nonce: string}
     */
    public static function encryptPayloadAes128Gcm(
        string $plaintextPayload,
        string $uaPublicKeyBase64Url,
        string $authSecretBase64Url,
        ?string $fixedSalt = null
    ): array {
        if (!extension_loaded('openssl')) {
            throw new RuntimeException('La extensión OpenSSL de PHP no está disponible.');
        }

        if (strlen($plaintextPayload) > self::MAX_PAYLOAD_BYTES) {
            throw new RuntimeException('El payload Web Push excede el límite seguro de ' . self::MAX_PAYLOAD_BYTES . ' bytes.');
        }

        $keys = self::validateSubscriptionKeys($uaPublicKeyBase64Url, $authSecretBase64Url);
        if (!$keys['ok']) {
            throw new RuntimeException((string) ($keys['error'] ?? 'Claves de suscripción no válidas.'));
        }
        $uaPublicRaw = (string) $keys['p256dh_raw'];
        $authSecretRaw = (string) $keys['auth_raw'];

        // 1. Generar par efímero P-256 del servidor (AS)
        $asKey = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if (!$asKey instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo generar el par efímero ECDH P-256.');
        }

        $asDetails = openssl_pkey_get_details($asKey);
        if (!is_array($asDetails) || !isset($asDetails['ec']) || !is_array($asDetails['ec'])) {
            throw new RuntimeException('No se pudieron obtener las coordenadas de la clave efímera.');
        }
        $asX = str_pad((string) ($asDetails['ec']['x'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $asY = str_pad((string) ($asDetails['ec']['y'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $asPublicRaw = "\x04" . $asX . $asY;

        // 2. Calcular secreto compartido ECDH
        $uaPubKeyResource = openssl_pkey_get_public(self::p256PublicKeyToPem($uaPublicRaw));
        if (!$uaPubKeyResource instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudo importar la clave pública p256dh del navegador.');
        }

        $ecdhSecret = openssl_pkey_derive($uaPubKeyResource, $asKey, 32);
        if (!is_string($ecdhSecret) || $ecdhSecret === '') {
            throw new RuntimeException('No se pudo derivar el secreto compartido ECDH.');
        }
        $ecdhSecret = str_pad($ecdhSecret, 32, "\x00", STR_PAD_LEFT);

        // 3. Derivación RFC 8291 §3.3: IKM = HKDF(salt=auth_secret, ikm=ecdh_secret, info="WebPush: info\0"||ua_pub||as_pub, 32)
        $keyInfo = "WebPush: info\x00" . $uaPublicRaw . $asPublicRaw;
        $ikm = hash_hkdf('sha256', $ecdhSecret, 32, $keyInfo, $authSecretRaw);

        // 4. Salt de 16 bytes y derivación de CEK (16 bytes) y NONCE (12 bytes) (RFC 8291 §3.4 / RFC 8188)
        $salt = ($fixedSalt !== null && strlen($fixedSalt) === 16) ? $fixedSalt : random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        // 5. Cifrado AES-128-GCM con delimitador de último registro 0x02 (RFC 8188 §2)
        $paddedPlaintext = $plaintextPayload . "\x02";
        $tag = '';
        $ciphertext = openssl_encrypt($paddedPlaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new RuntimeException('Fallo al cifrar el payload Web Push con AES-128-GCM.');
        }

        // 6. Cabecera binaria aes128gcm de 86 bytes: salt[16] || rs[4] || idlen[1]=65 || as_public[65]
        $header = $salt . pack('N', self::RECORD_SIZE) . chr(65) . $asPublicRaw;

        return [
            'body' => $header . $ciphertext . $tag,
            'salt' => $salt,
            'local_public_key' => $asPublicRaw,
            'cek' => $cek,
            'nonce' => $nonce,
        ];
    }

    /**
     * Descifra un cuerpo binario `aes128gcm` (RFC 8291) usando el par del receptor (para pruebas unitarias end-to-end).
     */
    public static function decryptPayloadAes128Gcm(
        string $encryptedBody,
        string $uaPublicKeyBase64Url,
        string $uaPrivateKeyBase64Url,
        string $authSecretBase64Url
    ): string {
        if (strlen($encryptedBody) < 86 + 17) {
            throw new RuntimeException('Cuerpo cifrado aes128gcm demasiado corto.');
        }

        $salt = substr($encryptedBody, 0, 16);
        $rsUnpacked = unpack('Nrs', substr($encryptedBody, 16, 4));
        $rs = is_array($rsUnpacked) ? (int) ($rsUnpacked['rs'] ?? 0) : 0;
        $idLen = ord($encryptedBody[20]);
        if ($rs < 18 || $idLen !== 65) {
            throw new RuntimeException('Cabecera aes128gcm no válida.');
        }

        $asPublicRaw = substr($encryptedBody, 21, 65);
        $cipherAndTag = substr($encryptedBody, 86);
        $ciphertext = substr($cipherAndTag, 0, -16);
        $tag = substr($cipherAndTag, -16);

        $uaPublicRaw = self::base64UrlDecode($uaPublicKeyBase64Url);
        $uaPrivateRaw = self::base64UrlDecode($uaPrivateKeyBase64Url);
        $authSecretRaw = self::base64UrlDecode($authSecretBase64Url);
        if ($uaPublicRaw === null || $uaPrivateRaw === null || $authSecretRaw === null) {
            throw new RuntimeException('Claves del receptor no válidas para descifrado.');
        }

        $uaPrivateKey = openssl_pkey_get_private(self::p256PrivateKeyToPem($uaPrivateRaw, $uaPublicRaw));
        $asPublicKey = openssl_pkey_get_public(self::p256PublicKeyToPem($asPublicRaw));
        if (!$uaPrivateKey instanceof OpenSSLAsymmetricKey || !$asPublicKey instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('No se pudieron importar las claves EC para descifrado.');
        }

        $ecdhSecret = openssl_pkey_derive($asPublicKey, $uaPrivateKey, 32);
        if (!is_string($ecdhSecret) || $ecdhSecret === '') {
            throw new RuntimeException('Fallo derivando secreto ECDH en descifrado.');
        }
        $ecdhSecret = str_pad($ecdhSecret, 32, "\x00", STR_PAD_LEFT);

        $keyInfo = "WebPush: info\x00" . $uaPublicRaw . $asPublicRaw;
        $ikm = hash_hkdf('sha256', $ecdhSecret, 32, $keyInfo, $authSecretRaw);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $decrypted = openssl_decrypt($ciphertext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '');
        if (!is_string($decrypted)) {
            throw new RuntimeException('Fallo al descifrar o autenticar el tag AES-128-GCM.');
        }

        $trimmed = rtrim($decrypted, "\x00");
        if ($trimmed === '' || $trimmed[strlen($trimmed) - 1] !== "\x02") {
            throw new RuntimeException('Delimitador de registro RFC 8188 (0x02) no encontrado.');
        }

        return substr($trimmed, 0, -1);
    }

    /**
     * Convierte una clave pública P-256 descomprimida (65 bytes) a formato SPKI PEM.
     */
    public static function p256PublicKeyToPem(string $publicRaw65): string
    {
        if (strlen($publicRaw65) !== 65 || $publicRaw65[0] !== "\x04") {
            throw new RuntimeException('Clave pública P-256 descomprimida inválida.');
        }
        $der = hex2bin(self::P256_SPKI_PREFIX_HEX) . $publicRaw65;
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Convierte un escalar privado P-256 (32 bytes) y su clave pública (65 bytes) a SEC1 EC PRIVATE KEY PEM (RFC 5915).
     */
    public static function p256PrivateKeyToPem(string $privateRaw32, ?string $publicRaw65 = null): string
    {
        if (strlen($privateRaw32) !== 32) {
            throw new RuntimeException('El escalar privado P-256 debe tener exactamente 32 bytes.');
        }

        $oidParam = "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
        if ($publicRaw65 !== null && strlen($publicRaw65) === 65 && $publicRaw65[0] === "\x04") {
            $pubPart = "\xa1\x44\x03\x42\x00" . $publicRaw65;
            $body = "\x02\x01\x01\x04\x20" . $privateRaw32 . $oidParam . $pubPart;
            $der = "\x30" . chr(strlen($body)) . $body;
        } else {
            $body = "\x02\x01\x01\x04\x20" . $privateRaw32 . $oidParam;
            $der = "\x30" . chr(strlen($body)) . $body;
        }

        return "-----BEGIN EC PRIVATE KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END EC PRIVATE KEY-----\n";
    }

    /**
     * Convierte una firma ECDSA ASN.1 DER devuelta por `openssl_sign()` a formato IEEE P1363 `R || S` (64 bytes).
     */
    public static function derSignatureToRaw(string $der, int $partLength = 32): string
    {
        $len = strlen($der);
        $offset = 0;

        if ($len < 8 || ord($der[$offset]) !== 0x30) {
            throw new RuntimeException('Firma ECDSA DER inválida (se esperaba SEQUENCE).');
        }
        $offset++;

        $seqLen = ord($der[$offset]);
        $offset++;
        if (($seqLen & 0x80) !== 0) {
            $numLenBytes = $seqLen & 0x7F;
            if ($numLenBytes < 1 || $numLenBytes > 2 || ($offset + $numLenBytes) > $len) {
                throw new RuntimeException('Longitud de secuencia DER inválida.');
            }
            $seqLen = 0;
            for ($i = 0; $i < $numLenBytes; $i++) {
                $seqLen = ($seqLen << 8) | ord($der[$offset]);
                $offset++;
            }
        }
        if (($offset + $seqLen) > $len) {
            throw new RuntimeException('Firma ECDSA DER truncada.');
        }

        $r = self::readDerInteger($der, $offset, $len, $partLength);
        $s = self::readDerInteger($der, $offset, $len, $partLength);

        return $r . $s;
    }

    /**
     * Convierte una firma IEEE P1363 `R || S` (64 bytes) a ASN.1 DER (para verificación con OpenSSL).
     */
    public static function rawSignatureToDer(string $raw64): string
    {
        if (strlen($raw64) !== 64) {
            throw new RuntimeException('La firma ES256 raw debe medir exactamente 64 bytes.');
        }

        $r = self::encodeDerInteger(substr($raw64, 0, 32));
        $s = self::encodeDerInteger(substr($raw64, 32, 32));
        $seq = $r . $s;

        return "\x30" . chr(strlen($seq)) . $seq;
    }

    private static function loadVapidPrivateKey(string $privateKeyOrPem, string $publicRaw65): OpenSSLAsymmetricKey
    {
        $clean = trim($privateKeyOrPem);
        if ($clean === '') {
            throw new RuntimeException('Falta la clave privada VAPID.');
        }

        if (str_contains($clean, '-----BEGIN')) {
            $pem = $clean;
        } elseif (is_file($clean) && is_readable($clean)) {
            $fileContent = file_get_contents($clean);
            if (!is_string($fileContent) || trim($fileContent) === '') {
                throw new RuntimeException('No se pudo leer el archivo PEM de clave privada VAPID.');
            }
            $pem = $fileContent;
        } else {
            $rawPrivate = self::base64UrlDecode($clean);
            if ($rawPrivate === null || strlen($rawPrivate) !== 32) {
                throw new RuntimeException('La clave privada VAPID debe ser un escalar P-256 de 32 bytes en Base64URL o una clave PEM.');
            }
            $pem = self::p256PrivateKeyToPem($rawPrivate, $publicRaw65);
        }

        $key = openssl_pkey_get_private($pem);
        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('OpenSSL no pudo cargar la clave privada VAPID.');
        }

        return $key;
    }

    private static function readDerInteger(string $der, int &$offset, int $totalLen, int $partLength): string
    {
        if ($offset + 2 > $totalLen || ord($der[$offset]) !== 0x02) {
            throw new RuntimeException('Componente INTEGER DER esperado en firma ECDSA.');
        }
        $offset++;

        $intLen = ord($der[$offset]);
        $offset++;
        if ($intLen <= 0 || ($offset + $intLen) > $totalLen) {
            throw new RuntimeException('Longitud de entero DER inválida en firma ECDSA.');
        }

        $bytes = substr($der, $offset, $intLen);
        $offset += $intLen;

        $bytes = ltrim($bytes, "\x00");
        if (strlen($bytes) > $partLength) {
            throw new RuntimeException('Entero ECDSA excede el tamaño de la curva P-256.');
        }

        return str_pad($bytes, $partLength, "\x00", STR_PAD_LEFT);
    }

    private static function encodeDerInteger(string $unsignedBytes): string
    {
        $trimmed = ltrim($unsignedBytes, "\x00");
        if ($trimmed === '') {
            $trimmed = "\x00";
        } elseif ((ord($trimmed[0]) & 0x80) !== 0) {
            $trimmed = "\x00" . $trimmed;
        }
        return "\x02" . chr(strlen($trimmed)) . $trimmed;
    }
}
