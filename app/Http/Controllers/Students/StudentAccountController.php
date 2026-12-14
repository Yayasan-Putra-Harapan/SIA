<?php

namespace App\Http\Controllers\Students;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\ManageStudentAccountRequest;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StudentAccountController extends Controller
{
    public function __construct(
        private readonly MdmRepository $mdmRepository,
        private readonly MasterDataApiService $apiService
    ) {}

    public function store(ManageStudentAccountRequest $request, Student $student): RedirectResponse
    {
        if ($this->mdmRepository->isLiveMode()) {
            $validated = $request->validated();
            if (($validated['mode'] ?? 'create') === 'create') {
                $rawPassword = ! empty($validated['password']) ? (string) $validated['password'] : Str::password(12);
                $res = $this->apiService->put('/siswa/' . $student->id, [
                    'nisn' => $student->getAttribute('mdm_raw_nisn') ?? $student->nisn,
                    'nis' => $student->nis,
                    'nik' => $student->getAttribute('mdm_nik'),
                    'nama_lengkap' => $student->full_name,
                    'nama_panggilan' => $student->getAttribute('mdm_nama_panggilan'),
                    'jenis_kelamin' => $student->gender ?? 'L',
                    'tempat_lahir' => $student->birth_place ?? 'Purwokerto',
                    'tanggal_lahir' => $student->birth_date?->format('Y-m-d') ?? '2010-01-01',
                    'agama' => $student->religion,
                    'unit_id' => (int) $student->education_unit_id,
                    'orang_tua_id' => $student->getAttribute('mdm_orang_tua_id'),
                    'no_hp' => $student->phone,
                    'alamat' => $student->address ?? '-',
                    'angkatan' => (int) ($student->getAttribute('mdm_angkatan') ?? now()->format('Y')),
                    'status' => $student->getAttribute('mdm_raw_status') ?? 'aktif',
                    'username' => trim((string) $validated['username']),
                    'password' => $rawPassword,
                ]);

                if (! ($res['ok'] ?? false)) {
                    $this->apiService->throwValidationException($res, [], 'username');
                }

                $this->mdmRepository->clearCache();

                return back()
                    ->with('success', 'Akun login siswa berhasil diperbarui di server Master Data (MDM).')
                    ->with('account_setup_info', [
                        'username' => trim((string) $validated['username']),
                        'email' => $validated['email'] ?? $student->email,
                        'temporary_password' => empty($validated['password']) ? $rawPassword : null,
                        'reset_url' => null,
                    ]);
            }

            return back()->with('error', 'Penautan akun pengguna pada mode integrasi MDM dikelola langsung dari portal MDM.');
        }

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

        if ($this->mdmRepository->isLiveMode()) {
            return back()->with('error', 'Aktivasi/nonaktifkan akun pengguna siswa dikelola terpusat di server MDM.');
        }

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

        if ($this->mdmRepository->isLiveMode()) {
            return back()->with('error', 'Reset password akun pengguna pada mode integrasi dilakukan melalui portal Master Data (MDM).');
        }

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
