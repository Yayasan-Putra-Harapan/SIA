<?php

namespace App\Auth;

use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;

class MdmUserProvider extends EloquentUserProvider
{
    public function __construct(
        Hasher $hasher,
        string $model,
        private readonly MdmRepository $mdmRepository,
    ) {
        parent::__construct($hasher, $model);
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        if (! $this->mdmRepository->isLiveMode()) {
            return parent::retrieveById($identifier);
        }

        if (session('mdm_auth_is_local') === true) {
            return User::query()->whereNull('master_data_id')->find($identifier);
        }

        $sessionPayload = session('mdm_auth_user');
        if (is_array($sessionPayload) && (int) ($sessionPayload['id'] ?? 0) === (int) $identifier) {
            $hydrated = $this->mdmRepository->hydrateUserFromPayload($sessionPayload);
            if ($hydrated !== null) {
                return $hydrated;
            }
        }

        $mdmUser = $this->mdmRepository->findUser((int) $identifier);
        if ($mdmUser !== null) {
            return $mdmUser;
        }

        return User::query()->whereNull('master_data_id')->find($identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        if (! $this->mdmRepository->isLiveMode() || session('mdm_auth_is_local') === true) {
            return parent::retrieveByToken($identifier, $token);
        }

        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        if (! $this->mdmRepository->isLiveMode() || ($user instanceof User && $user->master_data_id === null)) {
            parent::updateRememberToken($user, $token);
        }
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        if (! $this->mdmRepository->isLiveMode() || ($user instanceof User && $user->master_data_id === null)) {
            parent::rehashPasswordIfRequired($user, $credentials, $force);
        }
    }
}
