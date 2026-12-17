<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\EducationUnit;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SsoOidcTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
        ]);

        config()->set('services.sso.enabled', true);
        config()->set('services.sso.base_url', 'https://sso.putraharapan.my.id');
        config()->set('services.sso.internal_url', null);
        config()->set('services.sso.client_id', 'test-client-id');
        config()->set('services.sso.client_secret', 'test-client-secret');
        config()->set('services.sso.redirect', 'http://localhost/auth/callback');
        config()->set('services.sso.scope', 'openid profile email mdm');
        config()->set('services.sso.rp_logout', true);
    }

    /**
     * @return array{privateKey: \OpenSSLCertificate|\OpenSSLAsymmetricKey, jwk: array<string, string>}
     */
    private function generateRsaKeyPairAndJwk(string $kid = 'test-key-1'): array
    {
        $config = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if (PHP_OS_FAMILY === 'Windows') {
            $possible = [
                'D:/laragon/bin/php/php-8.3.16-Win32-vs16-x64/extras/ssl/openssl.cnf',
                'D:/laragon/etc/ssl/openssl.cnf',
            ];
            foreach ($possible as $path) {
                if (file_exists($path)) {
                    $config['config'] = $path;
                    break;
                }
            }
        }

        $res = openssl_pkey_new($config);
        $this->assertNotFalse($res, 'OpenSSL RSA key generation must succeed: ' . openssl_error_string());
        $details = openssl_pkey_get_details($res);
        $this->assertIsArray($details);

        $b64Url = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        return [
            'privateKey' => $res,
            'jwk' => [
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'kid' => $kid,
                'n' => $b64Url($details['rsa']['n']),
                'e' => $b64Url($details['rsa']['e']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $claims
     */
    private function signJwt(array $header, array $claims, mixed $privateKey): string
    {
        $b64Url = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        $h = $b64Url((string) json_encode($header));
        $p = $b64Url((string) json_encode($claims));
        $signingInput = $h . '.' . $p;
        $sig = '';
        openssl_sign($signingInput, $sig, $privateKey, OPENSSL_ALGO_SHA256);

        return $signingInput . '.' . $b64Url($sig);
    }

    public function test_login_page_shows_sso_option_and_redirect_requires_configuration(): void
    {
        config()->set('services.sso.client_id', '');
        config()->set('services.sso.client_secret', '');

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('sso.enabled', true)
                ->where('sso.configured', false)
            );

        $this->get(route('sso.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
    }

    public function test_sso_oidc_flow_authenticates_stateless_mdm_user_without_kid_and_triggers_rp_logout(): void
    {
        config()->set('masterdata.base_url', 'https://mdm.putraharapan.my.id/api/v1');
        config()->set('masterdata.token', 'app-mdm-token');
        app(MdmRepository::class)->clearCache();

        ['privateKey' => $privKey, 'jwk' => $jwk] = $this->generateRsaKeyPairAndJwk('sso-k1');

        Http::fake([
            'https://sso.putraharapan.my.id/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.putraharapan.my.id',
                'authorization_endpoint' => 'https://sso.putraharapan.my.id/oauth/authorize',
                'token_endpoint' => 'https://sso.putraharapan.my.id/oauth/token',
                'userinfo_endpoint' => 'https://sso.putraharapan.my.id/oauth/userinfo',
                'jwks_uri' => 'https://sso.putraharapan.my.id/.well-known/jwks.json',
                'end_session_endpoint' => 'https://sso.putraharapan.my.id/oauth/logout',
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response([
                'keys' => [$jwk],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/units*' => Http::response([
                'data' => [['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'is_aktif' => true]],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/tahun-ajaran*' => Http::response([
                'data' => [['id' => 5, 'kode' => 'TA-2026/2027-GANJIL', 'nama' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'is_aktif' => true]],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/*' => Http::response([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ], 200),
        ]);

        // Step 1: /auth/redirect sets state, nonce, PKCE and redirects to /oauth/authorize
        $redirectRes = $this->get(route('sso.redirect'));
        $redirectRes->assertRedirect();
        $location = (string) $redirectRes->headers->get('Location');
        $this->assertStringStartsWith('https://sso.putraharapan.my.id/oauth/authorize?', $location);
        $this->assertStringContainsString('code_challenge_method=S256', $location);

        $state = session('sso_state');
        $nonce = session('sso_nonce');
        $verifier = session('sso_code_verifier');
        $this->assertNotEmpty($state);
        $this->assertNotEmpty($nonce);
        $this->assertNotEmpty($verifier);

        // Sign ID Token WITHOUT kid header (matches Yayasan Putra Harapan SSO specification)
        $idToken = $this->signJwt(
            ['typ' => 'JWT', 'alg' => 'RS256'],
            [
                'iss' => 'https://sso.putraharapan.my.id',
                'sub' => '501',
                'aud' => 'test-client-id',
                'exp' => time() + 600,
                'iat' => time(),
                'nonce' => $nonce,
                'name' => 'Kepala SMP SSO',
                'email' => 'kepsek.smp@putraharapan.my.id',
                'username' => 'kepsek.smp',
                'role' => 'kepala_sekolah',
                'roles' => ['kepala_sekolah'],
                'unit_id' => 4,
                'is_aktif' => true,
            ],
            $privKey
        );

        Http::fake([
            'https://sso.putraharapan.my.id/oauth/token' => Http::response([
                'token_type' => 'Bearer',
                'expires_in' => 900,
                'access_token' => 'sso-access-token-abc',
                'id_token' => $idToken,
            ], 200),
            'https://sso.putraharapan.my.id/oauth/userinfo' => Http::response([
                'sub' => '501',
                'name' => 'Kepala SMP SSO',
                'email' => 'kepsek.smp@putraharapan.my.id',
                'username' => 'kepsek.smp',
                'role' => 'kepala_sekolah',
                'roles' => ['kepala_sekolah'],
                'unit_id' => 4,
                'is_aktif' => true,
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.putraharapan.my.id',
                'authorization_endpoint' => 'https://sso.putraharapan.my.id/oauth/authorize',
                'token_endpoint' => 'https://sso.putraharapan.my.id/oauth/token',
                'userinfo_endpoint' => 'https://sso.putraharapan.my.id/oauth/userinfo',
                'jwks_uri' => 'https://sso.putraharapan.my.id/.well-known/jwks.json',
                'end_session_endpoint' => 'https://sso.putraharapan.my.id/oauth/logout',
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response([
                'keys' => [$jwk],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/units*' => Http::response([
                'data' => [['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'is_aktif' => true]],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/tahun-ajaran*' => Http::response([
                'data' => [['id' => 5, 'kode' => 'TA-2026/2027-GANJIL', 'nama' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'is_aktif' => true]],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/*' => Http::response([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ], 200),
        ]);

        // Step 2: Callback exchanges code and authenticates stateless Admin Sekolah
        $cbResponse = $this->get(route('sso.callback', [
            'code' => 'auth-code-123',
            'state' => $state,
        ]));

        $cbResponse->assertRedirect(route('admin-sekolah.dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertDatabaseCount('users', 0);

        $this->get(route('admin-sekolah.dashboard'))->assertOk();

        // Step 3: Logout clears local session and initiates RP-Logout at SSO portal
        $logoutRes = $this->post(route('logout'));
        $this->assertGuest();
        $logoutRes->assertRedirectContains('https://sso.putraharapan.my.id/oauth/logout');
        $logoutRes->assertRedirectContains('client_id=test-client-id');

        // Step 4: SSO redirects back to /auth/callback without code/state after logout
        $this->get(route('sso.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');
    }

    public function test_sso_oidc_syncs_local_user_when_running_in_local_mode_and_rejects_invalid_tokens(): void
    {
        // Local DB mode (no MASTER_DATA_API_TOKEN)
        config()->set('masterdata.base_url', '');
        config()->set('masterdata.token', '');

        ['privateKey' => $privKey, 'jwk' => $jwk] = $this->generateRsaKeyPairAndJwk('local-k1');

        Http::fake([
            'https://sso.putraharapan.my.id/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.putraharapan.my.id',
                'authorization_endpoint' => 'https://sso.putraharapan.my.id/oauth/authorize',
                'token_endpoint' => 'https://sso.putraharapan.my.id/oauth/token',
                'userinfo_endpoint' => 'https://sso.putraharapan.my.id/oauth/userinfo',
                'jwks_uri' => 'https://sso.putraharapan.my.id/.well-known/jwks.json',
                'end_session_endpoint' => 'https://sso.putraharapan.my.id/oauth/logout',
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response(['keys' => [$jwk]], 200),
        ]);

        // State mismatch rejection
        $this->withSession(['sso_state' => 'expected-state', 'sso_nonce' => 'nonce-1'])
            ->get(route('sso.callback', ['code' => 'c1', 'state' => 'wrong-state']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        // Unsigned alg=none token rejection
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        $b64Url = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $noneToken = $b64Url('{"alg":"none","typ":"JWT"}') . '.' . $b64Url('{"sub":"1","iss":"https://sso.putraharapan.my.id","aud":"test-client-id"}') . '.sig';

        Http::fake([
            'https://sso.putraharapan.my.id/oauth/token' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'at-none',
                'id_token' => $noneToken,
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.putraharapan.my.id',
                'token_endpoint' => 'https://sso.putraharapan.my.id/oauth/token',
                'jwks_uri' => 'https://sso.putraharapan.my.id/.well-known/jwks.json',
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response(['keys' => [$jwk]], 200),
        ]);

        $this->withSession(['sso_state' => 'state-none', 'sso_nonce' => 'nonce-none'])
            ->get(route('sso.callback', ['code' => 'c1', 'state' => 'state-none']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        // Valid RS256 local sync creates user with sso_sub
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        $validIdToken = $this->signJwt(
            ['typ' => 'JWT', 'alg' => 'RS256'],
            [
                'iss' => 'https://sso.putraharapan.my.id',
                'sub' => '1',
                'aud' => 'test-client-id',
                'exp' => time() + 600,
                'iat' => time(),
                'nonce' => 'nonce-valid',
                'name' => 'Admin Yayasan SSO',
                'email' => 'admin@yayasan.ac.id',
                'role' => 'superadmin',
                'is_aktif' => true,
            ],
            $privKey
        );

        Http::fake([
            'https://sso.putraharapan.my.id/oauth/token' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'at-valid',
                'id_token' => $validIdToken,
            ], 200),
            'https://sso.putraharapan.my.id/oauth/userinfo' => Http::response([
                'sub' => '1',
                'name' => 'Admin Yayasan SSO',
                'email' => 'admin@yayasan.ac.id',
                'role' => 'superadmin',
                'is_aktif' => true,
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.putraharapan.my.id',
                'token_endpoint' => 'https://sso.putraharapan.my.id/oauth/token',
                'userinfo_endpoint' => 'https://sso.putraharapan.my.id/oauth/userinfo',
                'jwks_uri' => 'https://sso.putraharapan.my.id/.well-known/jwks.json',
            ], 200),
            'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response(['keys' => [$jwk]], 200),
        ]);

        $this->withSession(['sso_state' => 'state-valid', 'sso_nonce' => 'nonce-valid'])
            ->get(route('sso.callback', ['code' => 'c-valid', 'state' => 'state-valid']))
            ->assertRedirect(route('admin-yayasan.dashboard', absolute: false));

        $this->assertAuthenticated();
        $user = User::query()->where('sso_sub', '1')->firstOrFail();
        $this->assertSame('Admin Yayasan SSO', $user->name);
        $this->assertTrue($user->hasRole(UserRole::ADMIN_YAYASAN));
    }
}
