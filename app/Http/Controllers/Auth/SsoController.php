<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\EducationUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\SsoOidcService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SsoController extends Controller
{
    public function __construct(
        private readonly SsoOidcService $ssoService,
        private readonly MdmRepository $mdmRepository,
    ) {}

    /**
     * Arahkan browser ke endpoint otorisasi Portal SSO Yayasan (/oauth/authorize).
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->ssoService->isEnabled()) {
            return redirect()->route('login')
                ->with('error', 'Integrasi login SSO Yayasan sedang dinonaktifkan.');
        }

        if (! $this->ssoService->isConfigured()) {
            return redirect()->route('login')
                ->with('error', 'Konfigurasi SSO belum lengkap. Daftarkan aplikasi ini pada Portal SSO Yayasan lalu isi SSO_CLIENT_ID dan SSO_CLIENT_SECRET di file .env.');
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        $pkce = $this->ssoService->generatePkcePair();

        $request->session()->put([
            'sso_state' => $state,
            'sso_nonce' => $nonce,
            'sso_code_verifier' => $pkce['verifier'],
        ]);

        return redirect()->away(
            $this->ssoService->buildAuthorizationUrl($state, $nonce, $pkce['challenge'])
        );
    }

    /**
     * Tangani callback OIDC (/auth/callback), tukar authorization code, verifikasi ID token RS256,
     * lalu buat sesi pengguna stateless MDM atau sinkronisasi user lokal.
     */
    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            $request->session()->forget(['sso_state', 'sso_nonce', 'sso_code_verifier']);
            $reason = $request->string('error_description')->toString()
                ?: $request->string('error')->toString();

            return redirect()->route('login')
                ->with('error', 'Autentikasi SSO dibatalkan atau ditolak: ' . $reason);
        }

        // RP-Initiated Logout dapat mengarahkan browser kembali ke redirect_uri tanpa parameter code/state
        if (! $request->filled('code') && ! $request->filled('state')) {
            if ($request->user() !== null) {
                $user = $request->user()->loadMissing('role');

                return redirect()->route($user->dashboardRoute());
            }

            return redirect()->route('login')
                ->with('status', 'Anda telah keluar dari Portal SSO dan aplikasi.');
        }

        if (! $this->ssoService->isConfigured()) {
            return redirect()->route('login')
                ->with('error', 'Konfigurasi SSO belum lengkap pada server aplikasi.');
        }

        $expectedState = $request->session()->pull('sso_state');
        $expectedNonce = $request->session()->pull('sso_nonce');
        $codeVerifier = $request->session()->pull('sso_code_verifier');

        $incomingState = (string) $request->input('state', '');
        if (! is_string($expectedState) || $expectedState === '' || ! hash_equals($expectedState, $incomingState)) {
            return redirect()->route('login')
                ->with('error', 'Sesi autentikasi SSO tidak valid atau kedaluwarsa (state tidak cocok). Silakan masuk ulang.');
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '') {
            return redirect()->route('login')
                ->with('error', 'Kode otorisasi SSO tidak ditemukan.');
        }

        try {
            $tokens = $this->ssoService->exchangeCodeForTokens($code, is_string($codeVerifier) ? $codeVerifier : null);
            $idClaims = $this->ssoService->verifyAndDecodeIdToken(
                (string) $tokens['id_token'],
                is_string($expectedNonce) ? $expectedNonce : null
            );

            $userInfo = $this->ssoService->fetchUserInfo((string) $tokens['access_token']);
            $claims = array_merge($userInfo, $idClaims);
            if ($userInfo !== []) {
                // Pastikan klaim MDM terbaru dari /oauth/userinfo melengkapi id_token apabila belum terisi
                foreach (['name', 'nickname', 'email', 'username', 'role', 'roles', 'unit_id', 'is_aktif'] as $field) {
                    if (! isset($claims[$field]) && isset($userInfo[$field])) {
                        $claims[$field] = $userInfo[$field];
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('SSO OIDC callback error', [
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('login')
                ->with('error', 'Verifikasi login SSO gagal: ' . $e->getMessage());
        }

        $sub = trim((string) $idClaims['sub']);
        $isAktif = array_key_exists('is_aktif', $claims) ? (bool) $claims['is_aktif'] : true;
        if (! $isAktif) {
            return redirect()->route('login')
                ->with('error', 'Akun Anda berstatus nonaktif di Master Data / Portal SSO Yayasan.');
        }

        $mdmPayload = [
            'id' => is_numeric($sub) ? (int) $sub : $sub,
            'name' => (string) ($claims['name'] ?? ($claims['nickname'] ?? 'Pengguna SSO')),
            'username' => isset($claims['username']) && is_string($claims['username']) && trim($claims['username']) !== ''
                ? trim($claims['username'])
                : null,
            'email' => isset($claims['email']) && is_string($claims['email']) && trim($claims['email']) !== ''
                ? strtolower(trim($claims['email']))
                : null,
            'role' => $claims['role'] ?? null,
            'roles' => is_array($claims['roles'] ?? null)
                ? $claims['roles']
                : (! empty($claims['role']) ? [(string) $claims['role']] : []),
            'unit_id' => isset($claims['unit_id']) && is_numeric($claims['unit_id']) ? (int) $claims['unit_id'] : null,
            'is_aktif' => true,
        ];

        $localRoleName = $this->mdmRepository->resolveLocalRoleName($mdmPayload);
        if ($localRoleName === null) {
            return redirect()->route('login')
                ->with('error', 'Akun SSO Anda tidak memiliki role yang diizinkan mengakses sistem akademik ini.');
        }

        if ($this->mdmRepository->isLiveMode()) {
            $hydratedUser = $this->mdmRepository->hydrateUserFromPayload($mdmPayload);
            if ($hydratedUser === null || ! $hydratedUser->is_active) {
                return redirect()->route('login')
                    ->with('error', 'Profil pengguna SSO gagal dimuat dari Master Data Yayasan.');
            }

            $request->session()->put([
                'mdm_auth_user' => $mdmPayload,
                'mdm_auth_is_local' => false,
                'sso_authenticated' => true,
                'sso_sub' => $sub,
            ]);

            Auth::login($hydratedUser, true);
            $request->session()->regenerate();

            if ($hydratedUser->hasRole(\App\Enums\UserRole::ALUMNI)) {
                app(\App\Services\AlumniMdmSyncService::class)->syncForUser($hydratedUser);
            }

            return redirect()->intended(route($hydratedUser->dashboardRoute(), absolute: false));
        }

        $localUser = $this->syncLocalSsoUser($sub, $mdmPayload, $localRoleName);
        if (! $localUser->is_active) {
            return redirect()->route('login')
                ->with('error', 'Akun lokal Anda berstatus nonaktif.');
        }

        $request->session()->put([
            'sso_authenticated' => true,
            'sso_sub' => $sub,
        ]);

        Auth::login($localUser, true);
        $request->session()->regenerate();

        $localUser->loadMissing('role');

        return redirect()->intended(route($localUser->dashboardRoute(), absolute: false));
    }

    /**
     * Sinkronisasi akun SSO pada tabel users lokal apabila aplikasi berjalan tanpa mode MDM stateless.
     *
     * @param  array<string, mixed>  $mdmPayload
     */
    private function syncLocalSsoUser(string $sub, array $mdmPayload, string $localRoleName): User
    {
        $role = Role::query()->where('name', $localRoleName)->firstOrFail();

        $unitId = null;
        if ($mdmPayload['unit_id'] !== null && EducationUnit::query()->whereKey((int) $mdmPayload['unit_id'])->exists()) {
            $unitId = (int) $mdmPayload['unit_id'];
        }

        $email = $mdmPayload['email'] ?? ($sub . '@sso.local');
        $rawUsername = $mdmPayload['username'] ?? Str::before($email, '@');
        $username = Str::limit(preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $rawUsername) ?: ('sso_' . $sub), 60, '');

        $existing = User::query()
            ->where('sso_sub', $sub)
            ->orWhere(function ($q) use ($email): void {
                if ($email !== '' && ! str_ends_with($email, '@sso.local')) {
                    $q->where('email', $email);
                }
            })
            ->first();

        if ($existing !== null) {
            $existing->forceFill([
                'sso_sub' => $sub,
                'master_data_id' => $existing->master_data_id ?? (is_numeric($sub) ? (int) $sub : null),
                'name' => $mdmPayload['name'],
                'email' => $email,
                'role_id' => $role->id,
                'education_unit_id' => $unitId,
                'email_verified_at' => $existing->email_verified_at ?? now(),
                'last_synced_at' => now(),
            ])->save();

            return $existing;
        }

        return User::query()->create([
            'sso_sub' => $sub,
            'master_data_id' => is_numeric($sub) ? (int) $sub : null,
            'name' => $mdmPayload['name'],
            'username' => User::query()->where('username', $username)->exists()
                ? Str::limit($username . '_' . substr($sub, 0, 8), 60, '')
                : $username,
            'email' => $email,
            'password' => null,
            'role_id' => $role->id,
            'education_unit_id' => $unitId,
            'is_active' => true,
            'email_verified_at' => now(),
            'last_synced_at' => now(),
        ]);
    }
}
