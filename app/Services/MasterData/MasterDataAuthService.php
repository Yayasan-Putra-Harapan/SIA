<?php

namespace App\Services\MasterData;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class MasterDataAuthService
{
    public function __construct(
        private readonly MasterDataApiService $apiService,
        private readonly MdmRepository $repository,
    ) {}

    /**
     * Otentikasi kredensial melalui REST API MDM (/auth/login) dan sinkronkan sesi lokal.
     *
     * @throws ValidationException
     */
    public function attemptLogin(string $login, string $password, bool $remember = false): User
    {
        $result = $this->apiService->authenticateUser($login, $password);

        if (! $result['ok'] || ! is_array($result['user'])) {
            // Fallback hanya untuk akun lokal murni (seperti Alumni yang dikelola secara lokal di luar MDM).
            if (in_array($result['error_type'], ['unauthorized', 'validation_error'], true)) {
                $localOnlyUser = $this->attemptLocalOnlyLogin($login, $password, $remember);
                if ($localOnlyUser !== null) {
                    return $localOnlyUser;
                }
            }

            $message = match ($result['error_type']) {
                'connection_error', 'timeout' => 'Server autentikasi Master Data tidak dapat dihubungi. Silakan coba beberapa saat lagi.',
                default => 'Username/email atau password salah, atau akun tidak aktif di Master Data.',
            };

            throw ValidationException::withMessages([
                'login' => $message,
            ]);
        }

        $mdmUser = $result['user'];

        if (! (bool) ($mdmUser['is_aktif'] ?? true)) {
            if (is_string($result['token']) && $result['token'] !== '') {
                $this->apiService->logoutUserToken($result['token']);
            }

            throw ValidationException::withMessages([
                'login' => 'Akun Anda berstatus nonaktif di Master Data Yayasan.',
            ]);
        }

        if ($this->repository->resolveLocalRoleName($mdmUser) === null) {
            if (is_string($result['token']) && $result['token'] !== '') {
                $this->apiService->logoutUserToken($result['token']);
            }

            throw ValidationException::withMessages([
                'login' => 'Akun Anda tidak memiliki role yang diizinkan mengakses portal akademik ini.',
            ]);
        }

        $hydratedUser = $this->repository->hydrateUserFromPayload($mdmUser);

        if (! $hydratedUser || ! $hydratedUser->is_active) {
            throw ValidationException::withMessages([
                'login' => 'Akun tidak dapat dimuat atau berstatus nonaktif.',
            ]);
        }

        session([
            'mdm_auth_user' => $mdmUser,
            'mdm_auth_is_local' => false,
        ]);

        if (is_string($result['token']) && $result['token'] !== '') {
            session(['mdm_user_token' => $result['token']]);
        }

        Auth::login($hydratedUser, $remember);

        if ($hydratedUser->hasRole(\App\Enums\UserRole::ALUMNI)) {
            app(\App\Services\AlumniMdmSyncService::class)->syncForUser($hydratedUser);
        }

        return $hydratedUser;
    }

    private function attemptLocalOnlyLogin(string $login, string $password, bool $remember): ?User
    {
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $candidate = User::query()
            ->where($field, $login)
            ->whereNull('master_data_id')
            ->first();

        if (! $candidate) {
            return null;
        }

        $credentials = [
            $field => $login,
            'password' => $password,
            'is_active' => true,
        ];

        if (! Auth::attempt($credentials, $remember)) {
            return null;
        }

        session([
            'mdm_auth_is_local' => true,
        ]);
        session()->forget(['mdm_auth_user', 'mdm_user_token']);

        /** @var User|null $authenticated */
        $authenticated = Auth::user();

        return $authenticated;
    }
}
