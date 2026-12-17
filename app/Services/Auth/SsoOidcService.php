<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SsoOidcService
{
    private const DISCOVERY_CACHE_KEY = 'sso:oidc_discovery';
    private const JWKS_CACHE_KEY = 'sso:jwks';

    public function isEnabled(): bool
    {
        return (bool) config('services.sso.enabled', true);
    }

    public function isConfigured(): bool
    {
        return $this->isEnabled()
            && filled(config('services.sso.base_url'))
            && filled(config('services.sso.client_id'))
            && filled(config('services.sso.client_secret'))
            && filled(config('services.sso.redirect'));
    }

    public function publicBaseUrl(): string
    {
        return rtrim((string) config('services.sso.base_url', 'https://sso.putraharapan.my.id'), '/');
    }

    public function internalBaseUrl(): string
    {
        $internal = trim((string) config('services.sso.internal_url', ''));

        return $internal !== '' ? rtrim($internal, '/') : $this->publicBaseUrl();
    }

    /**
     * Ambil dokumen OpenID Connect Discovery (/.well-known/openid-configuration) dengan fallback resmi.
     *
     * @return array<string, mixed>
     */
    public function getDiscovery(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::DISCOVERY_CACHE_KEY);
        }

        return Cache::remember(self::DISCOVERY_CACHE_KEY, 3600, function (): array {
            $publicBase = $this->publicBaseUrl();
            $internalBase = $this->internalBaseUrl();
            $fallback = [
                'issuer' => $publicBase,
                'authorization_endpoint' => $publicBase . '/oauth/authorize',
                'token_endpoint' => $internalBase . '/oauth/token',
                'userinfo_endpoint' => $internalBase . '/oauth/userinfo',
                'jwks_uri' => $internalBase . '/.well-known/jwks.json',
                'end_session_endpoint' => $publicBase . '/oauth/logout',
            ];

            try {
                $response = Http::acceptJson()
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->timeout(max(3, (int) config('services.sso.timeout', 15)))
                    ->get($internalBase . '/.well-known/openid-configuration');

                if ($response->successful() && is_array($data = $response->json())) {
                    return array_merge($fallback, $data);
                }
            } catch (\Throwable) {
                // Gunakan fallback endpoint standar SSO Yayasan
            }

            return $fallback;
        });
    }

    /**
     * Bangun URL otorisasi OIDC Authorization Code (+ PKCE S256).
     */
    public function buildAuthorizationUrl(string $state, string $nonce, ?string $codeChallenge = null): string
    {
        $discovery = $this->getDiscovery();
        $authorizeEndpoint = (string) ($discovery['authorization_endpoint'] ?? ($this->publicBaseUrl() . '/oauth/authorize'));

        $params = [
            'response_type' => 'code',
            'client_id' => (string) config('services.sso.client_id'),
            'redirect_uri' => (string) config('services.sso.redirect'),
            'scope' => (string) config('services.sso.scope', 'openid profile email mdm'),
            'state' => $state,
            'nonce' => $nonce,
        ];

        if ($codeChallenge !== null && $codeChallenge !== '') {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        $separator = str_contains($authorizeEndpoint, '?') ? '&' : '?';

        return $authorizeEndpoint . $separator . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Hasilkan pasangan code_verifier + code_challenge (S256) untuk PKCE.
     *
     * @return array{verifier: string, challenge: string}
     */
    public function generatePkcePair(): array
    {
        $verifier = $this->base64UrlEncode(random_bytes(32));
        $challenge = $this->base64UrlEncode(hash('sha256', $verifier, true));

        return [
            'verifier' => $verifier,
            'challenge' => $challenge,
        ];
    }

    /**
     * Tukarkan authorization code menjadi access_token & id_token di endpoint /oauth/token.
     *
     * @return array<string, mixed>
     */
    public function exchangeCodeForTokens(string $code, ?string $codeVerifier = null): array
    {
        $tokenEndpoint = $this->resolveServerEndpoint('token_endpoint', '/oauth/token');

        $payload = [
            'grant_type' => 'authorization_code',
            'client_id' => (string) config('services.sso.client_id'),
            'client_secret' => (string) config('services.sso.client_secret'),
            'redirect_uri' => (string) config('services.sso.redirect'),
            'code' => $code,
        ];

        if ($codeVerifier !== null && $codeVerifier !== '') {
            $payload['code_verifier'] = $codeVerifier;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->timeout(max(5, (int) config('services.sso.timeout', 15)))
            ->post($tokenEndpoint, $payload);

        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            $detail = is_array($data) ? ($data['error_description'] ?? $data['message'] ?? $data['error'] ?? null) : null;
            throw new RuntimeException('Penukaran kode SSO gagal: ' . ($detail ?: ('HTTP ' . $response->status())));
        }

        if (empty($data['id_token']) || empty($data['access_token'])) {
            throw new RuntimeException('Respons token SSO tidak menyertakan id_token atau access_token.');
        }

        return $data;
    }

    /**
     * Verifikasi tanda tangan RS256 menggunakan JWKS portal SSO serta validasi klaim OIDC wajib.
     *
     * @return array<string, mixed>
     */
    public function verifyAndDecodeIdToken(string $idToken, ?string $expectedNonce = null): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Format ID Token SSO tidak valid.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $header = json_decode($this->base64UrlDecode($encodedHeader), true);
        $claims = json_decode($this->base64UrlDecode($encodedPayload), true);
        $signature = $this->base64UrlDecode($encodedSignature);

        if (! is_array($header) || ! is_array($claims) || $signature === '') {
            throw new RuntimeException('Struktur header, payload, atau tanda tangan ID Token SSO rusak.');
        }

        $alg = strtoupper((string) ($header['alg'] ?? ''));
        if ($alg !== 'RS256') {
            throw new RuntimeException('Algoritma ID Token SSO tidak diizinkan (wajib RS256).');
        }

        $signingInput = $encodedHeader . '.' . $encodedPayload;
        $kid = isset($header['kid']) && is_string($header['kid']) && $header['kid'] !== ''
            ? $header['kid']
            : null;

        if (! $this->verifyJwtSignature($signingInput, $signature, $kid, false)) {
            // Coba refresh JWKS sekali apabila terjadi rotasi kunci pada server SSO
            if (! $this->verifyJwtSignature($signingInput, $signature, $kid, true)) {
                throw new RuntimeException('Verifikasi tanda tangan kriptografi ID Token SSO gagal.');
            }
        }

        $this->validateClaims($claims, $expectedNonce);

        return $claims;
    }

    /**
     * Ambil klaim pengguna terkini dari GET /oauth/userinfo memakai access_token.
     *
     * @return array<string, mixed>
     */
    public function fetchUserInfo(string $accessToken): array
    {
        $userinfoEndpoint = $this->resolveServerEndpoint('userinfo_endpoint', '/oauth/userinfo');

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->timeout(max(5, (int) config('services.sso.timeout', 15)))
                ->get($userinfoEndpoint);

            if ($response->successful() && is_array($data = $response->json())) {
                return $data;
            }
        } catch (\Throwable) {
            // UserInfo opsional apabila ID token sudah memuat klaim scope openid profile email mdm
        }

        return [];
    }

    /**
     * Bangun URL RP-Initiated Logout (/oauth/logout) untuk single logout dengan portal SSO.
     */
    public function buildLogoutUrl(?string $postLogoutRedirectUri = null): ?string
    {
        if (! $this->isConfigured() || ! (bool) config('services.sso.rp_logout', true)) {
            return null;
        }

        $discovery = $this->getDiscovery();
        $logoutEndpoint = (string) ($discovery['end_session_endpoint'] ?? ($this->publicBaseUrl() . '/oauth/logout'));

        $params = [
            'client_id' => (string) config('services.sso.client_id'),
        ];

        $redirectUri = $postLogoutRedirectUri ?: (string) config('services.sso.redirect');
        if ($redirectUri !== '') {
            $params['post_logout_redirect_uri'] = $redirectUri;
        }

        $separator = str_contains($logoutEndpoint, '?') ? '&' : '?';

        return $logoutEndpoint . $separator . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function resolveServerEndpoint(string $discoveryKey, string $fallbackPath): string
    {
        $discovery = $this->getDiscovery();
        $endpoint = (string) ($discovery[$discoveryKey] ?? ($this->internalBaseUrl() . $fallbackPath));

        $publicBase = $this->publicBaseUrl();
        $internalBase = $this->internalBaseUrl();

        if ($internalBase !== $publicBase && str_starts_with($endpoint, $publicBase)) {
            return $internalBase . substr($endpoint, strlen($publicBase));
        }

        return $endpoint;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function validateClaims(array $claims, ?string $expectedNonce): void
    {
        $expectedIssuer = $this->publicBaseUrl();
        $tokenIssuer = rtrim((string) ($claims['iss'] ?? ''), '/');
        if ($tokenIssuer === '' || $tokenIssuer !== $expectedIssuer) {
            throw new RuntimeException('Klaim issuer (iss) pada ID Token tidak sesuai dengan portal SSO.');
        }

        $expectedAud = (string) config('services.sso.client_id');
        $aud = $claims['aud'] ?? null;
        $audValid = is_array($aud)
            ? in_array($expectedAud, array_map('strval', $aud), true)
            : ((string) $aud === $expectedAud);

        if (! $audValid) {
            throw new RuntimeException('Klaim audience (aud) pada ID Token tidak sesuai dengan Client ID aplikasi.');
        }

        $now = time();
        $exp = $claims['exp'] ?? null;
        if (! is_numeric($exp) || (int) $exp < ($now - 30)) {
            throw new RuntimeException('ID Token SSO sudah kedaluwarsa.');
        }

        if (isset($claims['iat']) && is_numeric($claims['iat']) && (int) $claims['iat'] > ($now + 120)) {
            throw new RuntimeException('Waktu penerbitan ID Token (iat) tidak valid.');
        }

        if ($expectedNonce !== null && $expectedNonce !== '') {
            $tokenNonce = (string) ($claims['nonce'] ?? '');
            if ($tokenNonce === '' || ! hash_equals($expectedNonce, $tokenNonce)) {
                throw new RuntimeException('Klaim nonce pada ID Token tidak cocok.');
            }
        }

        $sub = trim((string) ($claims['sub'] ?? ''));
        if ($sub === '') {
            throw new RuntimeException('Klaim sub (ID pengguna MDM) kosong pada ID Token SSO.');
        }
    }

    private function verifyJwtSignature(string $signingInput, string $signature, ?string $kid, bool $forceRefresh): bool
    {
        $jwks = $this->getJwks($forceRefresh);
        $keys = is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [];
        if ($keys === []) {
            return false;
        }

        // Sesuai dokumentasi SSO: apabila header JWT tidak menyertakan kid atau kid tidak cocok,
        // gunakan kunci RSA pertama yang tersedia pada JWKS.
        $candidates = [];
        if ($kid !== null) {
            foreach ($keys as $jwk) {
                if (is_array($jwk) && (string) ($jwk['kid'] ?? '') === $kid) {
                    $candidates[] = $jwk;
                }
            }
        }
        if ($candidates === []) {
            foreach ($keys as $jwk) {
                if (is_array($jwk)) {
                    $candidates[] = $jwk;
                }
            }
        }

        foreach ($candidates as $jwk) {
            if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
                continue;
            }

            $pem = $this->rsaJwkToPem((string) $jwk['n'], (string) $jwk['e']);
            if ($pem === null) {
                continue;
            }

            $verified = openssl_verify($signingInput, $signature, $pem, OPENSSL_ALGO_SHA256);
            if ($verified === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function getJwks(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::JWKS_CACHE_KEY);
        }

        return Cache::remember(self::JWKS_CACHE_KEY, 3600, function (): array {
            $jwksUri = $this->resolveServerEndpoint('jwks_uri', '/.well-known/jwks.json');
            $response = Http::acceptJson()
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->timeout(max(5, (int) config('services.sso.timeout', 15)))
                ->get($jwksUri);

            if (! $response->successful() || ! is_array($data = $response->json())) {
                return [];
            }

            return $data;
        });
    }

    private function rsaJwkToPem(string $nB64Url, string $eB64Url): ?string
    {
        $modulus = $this->base64UrlDecode($nB64Url);
        $exponent = $this->base64UrlDecode($eB64Url);

        if ($modulus === '' || $exponent === '') {
            return null;
        }

        $modulusEncoded = $this->asn1Integer($modulus);
        $exponentEncoded = $this->asn1Integer($exponent);
        $rsaPublicKey = $this->asn1Sequence($modulusEncoded . $exponentEncoded);

        // AlgorithmIdentifier: rsaEncryption OID (1.2.840.113549.1.1.1) + NULL
        $rsaOid = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03" . $this->asn1Length(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $subjectPublicKeyInfo = $this->asn1Sequence($rsaOid . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function asn1Integer(string $value): string
    {
        $value = ltrim($value, "\x00");
        if ($value === '') {
            $value = "\x00";
        }
        if (ord($value[0]) > 0x7f) {
            $value = "\x00" . $value;
        }

        return "\x02" . $this->asn1Length(strlen($value)) . $value;
    }

    private function asn1Sequence(string $content): string
    {
        return "\x30" . $this->asn1Length(strlen($content)) . $content;
    }

    private function asn1Length(int $length): string
    {
        if ($length <= 0x7f) {
            return chr($length);
        }

        $packed = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($packed)) . $packed;
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        $remainder = strlen($encoded) % 4;
        if ($remainder > 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
