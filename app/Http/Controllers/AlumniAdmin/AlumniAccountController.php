<?php

namespace App\Http\Controllers\AlumniAdmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alumni\ManageAlumniAccountRequest;
use App\Models\Alumnus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AlumniAccountController extends Controller
{
    public function store(ManageAlumniAccountRequest $request, Alumnus $alumnus): RedirectResponse
    {
        $validated = $request->validated();

        if ($validated['mode'] === 'link') {
            $repo = app(\App\Services\MasterData\MdmRepository::class);
            $linkedUser = $repo->isLiveMode()
                ? ($repo->findUser((int) $validated['user_id']) ?? User::query()->findOrFail((int) $validated['user_id']))
                : User::query()->findOrFail((int) $validated['user_id']);

            if (
                $linkedUser->education_unit_id !== null
                && $alumnus->education_unit_id !== null
                && (int) $linkedUser->education_unit_id !== (int) $alumnus->education_unit_id
            ) {
                return back()->with('error', 'Akun alumni yang dipilih terdaftar pada unit pendidikan yang berbeda.');
            }

            DB::transaction(function () use ($alumnus, $linkedUser, $repo): void {
                if (! $repo->isLiveMode() && $linkedUser->master_data_id === null) {
                    $linkedUser->update(['education_unit_id' => $alumnus->education_unit_id]);
                }
                $alumnus->update([
                    'user_id' => $linkedUser->id,
                    'email' => $alumnus->email ?? $linkedUser->email,
                ]);
            });

            return back()->with('success', "Akun @{$linkedUser->username} berhasil ditautkan ke data alumni.");
        }

        $alumniRole = Role::firstOrCreate(
            ['name' => UserRole::ALUMNI->value],
            [
                'display_name' => UserRole::ALUMNI->label(),
                'description' => UserRole::ALUMNI->description(),
            ]
        );

        $rawPassword = $validated['password'] ?? null;
        $generatedTemporary = false;

        if (empty($rawPassword)) {
            $rawPassword = Str::password(16);
            $generatedTemporary = true;
        }

        $resetToken = null;
        $createdUser = null;

        DB::transaction(function () use ($alumnus, $validated, $alumniRole, $rawPassword, &$createdUser, &$resetToken): void {
            $createdUser = User::create([
                'name' => $alumnus->full_name ?: 'Alumni Putra Harapan',
                'username' => trim($validated['username']),
                'email' => trim($validated['email']),
                'email_verified_at' => now(),
                'password' => Hash::make($rawPassword),
                'role_id' => $alumniRole->id,
                'education_unit_id' => $alumnus->education_unit_id,
                'is_active' => true,
            ]);

            $alumnus->update([
                'user_id' => $createdUser->id,
                'email' => $alumnus->email ?? $createdUser->email,
            ]);

            $resetToken = Password::broker()->createToken($createdUser);
        });

        $resetUrl = route('password.reset', ['token' => $resetToken, 'email' => $createdUser->email]);

        return back()
            ->with('success', "Akun login alumni @{$createdUser->username} berhasil dibuat.")
            ->with('account_setup_info', [
                'username' => $createdUser->username,
                'email' => $createdUser->email,
                'temporary_password' => $generatedTemporary ? $rawPassword : null,
                'reset_url' => $resetUrl,
            ]);
    }

    public function toggleActive(Alumnus $alumnus): RedirectResponse
    {
        $this->authorize('manageAccount', $alumnus);

        if ($alumnus->user === null) {
            return back()->with('error', 'Data alumni ini belum memiliki akun login.');
        }

        if ($alumnus->user->master_data_id !== null || app(\App\Services\MasterData\MdmRepository::class)->isLiveMode()) {
            return back()->with('error', 'Status aktif akun alumni yang bersumber dari Master Data Yayasan dikelola melalui Portal MDM.');
        }

        $alumnus->user->update([
            'is_active' => ! $alumnus->user->is_active,
        ]);

        $label = $alumnus->user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun alumni @{$alumnus->user->username} berhasil {$label}.");
    }

    public function resetPassword(Alumnus $alumnus): RedirectResponse
    {
        $this->authorize('manageAccount', $alumnus);

        $user = $alumnus->user;

        if ($user === null) {
            return back()->with('error', 'Data alumni ini belum memiliki akun login.');
        }

        $token = Password::broker()->createToken($user);
        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

        return back()
            ->with('success', "Tautan atur ulang kata sandi untuk @{$user->username} berhasil dibuat.")
            ->with('account_setup_info', [
                'username' => $user->username,
                'email' => $user->email,
                'temporary_password' => null,
                'reset_url' => $resetUrl,
            ]);
    }
}
