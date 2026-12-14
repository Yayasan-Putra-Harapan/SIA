<?php

namespace App\Http\Controllers\Students;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\ManageStudentAccountRequest;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StudentAccountController extends Controller
{
    public function store(ManageStudentAccountRequest $request, Student $student): RedirectResponse
    {
        $validated = $request->validated();

        if ($validated['mode'] === 'link') {
            $linkedUser = User::query()->findOrFail((int) $validated['user_id']);

            if (
                $linkedUser->education_unit_id !== null
                && (int) $linkedUser->education_unit_id !== (int) $student->education_unit_id
            ) {
                return back()->with('error', 'Akun siswa yang dipilih terdaftar pada unit pendidikan yang berbeda.');
            }

            DB::transaction(function () use ($student, $linkedUser): void {
                $linkedUser->update(['education_unit_id' => $student->education_unit_id]);
                $student->update(['user_id' => $linkedUser->id]);
            });

            return back()->with('success', "Akun @{$linkedUser->username} berhasil dihubungkan ke data siswa.");
        }

        $siswaRole = Role::firstOrCreate(
            ['name' => UserRole::SISWA->value],
            [
                'display_name' => UserRole::SISWA->label(),
                'description' => UserRole::SISWA->description(),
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

        DB::transaction(function () use ($student, $validated, $siswaRole, $rawPassword, &$createdUser, &$resetToken): void {
            $createdUser = User::create([
                'name' => $student->full_name ?: 'Siswa Putra Harapan',
                'username' => trim($validated['username']),
                'email' => trim($validated['email']),
                'email_verified_at' => now(),
                'password' => Hash::make($rawPassword),
                'role_id' => $siswaRole->id,
                'education_unit_id' => $student->education_unit_id,
                'is_active' => true,
            ]);

            $student->update([
                'user_id' => $createdUser->id,
                'email' => $student->email ?? $createdUser->email,
            ]);

            $resetToken = Password::broker()->createToken($createdUser);
        });

        $resetUrl = route('password.reset', ['token' => $resetToken, 'email' => $createdUser->email]);

        return back()
            ->with('success', "Akun login siswa @{$createdUser->username} berhasil dibuat.")
            ->with('account_setup_info', [
                'username' => $createdUser->username,
                'email' => $createdUser->email,
                'temporary_password' => $generatedTemporary ? $rawPassword : null,
                'reset_url' => $resetUrl,
            ]);
    }

    public function toggleActive(Student $student): RedirectResponse
    {
        $this->authorize('manageAccount', $student);

        if ($student->user === null) {
            return back()->with('error', 'Siswa ini belum memiliki akun login.');
        }

        $student->user->update([
            'is_active' => ! $student->user->is_active,
        ]);

        $label = $student->user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun login siswa @{$student->user->username} berhasil {$label}.");
    }

    public function resetPassword(Student $student): RedirectResponse
    {
        $this->authorize('manageAccount', $student);

        $user = $student->user;

        if ($user === null) {
            return back()->with('error', 'Siswa ini belum memiliki akun login.');
        }

        $token = Password::broker()->createToken($user);
        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

        return back()
            ->with('success', "Tautan atur ulang password aman berhasil dibuat untuk @{$user->username}.")
            ->with('account_setup_info', [
                'username' => $user->username,
                'email' => $user->email,
                'temporary_password' => null,
                'reset_url' => $resetUrl,
            ]);
    }
}
