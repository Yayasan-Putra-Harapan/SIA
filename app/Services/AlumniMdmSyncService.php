<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\Alumnus;
use App\Models\Student;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Support\Collection;

class AlumniMdmSyncService
{
    public function __construct(
        private readonly MdmRepository $mdmRepository
    ) {}

    /**
     * Tarik dan sinkronkan seluruh siswa berstatus "lulus" serta user ber-role "alumni" dari MDM ke tabel alumni lokal.
     */
    public function syncAllFromMdm(?int $limitUnitId = null, bool $forceRefresh = false): int
    {
        if (! $this->mdmRepository->isLiveMode()) {
            return 0;
        }

        if ($forceRefresh) {
            $this->mdmRepository->forgetCache();
        }

        $mdmStudents = $this->mdmRepository->students();
        $mdmUsers = $this->mdmRepository->users();
        $alumniUsers = $mdmUsers->filter(
            fn (User $u): bool => $u->roleSlug() === UserRole::ALUMNI->value
        )->values();

        $usersById = $mdmUsers->keyBy('id');
        $alumniUsersByEmail = $alumniUsers
            ->filter(fn (User $u): bool => ! empty($u->email))
            ->keyBy(fn (User $u): string => strtolower((string) $u->email));
        $alumniUsersByUsername = $alumniUsers
            ->filter(fn (User $u): bool => ! empty($u->username))
            ->keyBy(fn (User $u): string => strtolower((string) $u->username));

        $syncedCount = 0;

        $graduatedStudents = $mdmStudents
            ->where('status', StudentStatus::LULUS->value)
            ->when(
                $limitUnitId !== null,
                fn (Collection $col) => $col->where('education_unit_id', $limitUnitId)
            )
            ->values();

        foreach ($graduatedStudents as $student) {
            /** @var Student $student */
            $linkedUser = $this->resolveLinkedMdmUser(
                $student,
                $usersById,
                $alumniUsersByEmail,
                $alumniUsersByUsername
            );

            if ($this->upsertFromMdmStudent($student, $linkedUser) !== null) {
                $syncedCount++;
            }
        }

        // Pastikan user MDM ber-role alumni yang belum memiliki siswa berstatus lulus juga terhubung ke data alumni
        foreach ($alumniUsers as $alumniUser) {
            /** @var User $alumniUser */
            if ($limitUnitId !== null && $alumniUser->education_unit_id !== null && (int) $alumniUser->education_unit_id !== $limitUnitId) {
                continue;
            }

            if (Alumnus::query()->where('user_id', (int) $alumniUser->id)->exists()) {
                continue;
            }

            $matchedStudent = $mdmStudents->first(function (Student $s) use ($alumniUser): bool {
                if ($s->user_id !== null && (int) $s->user_id === (int) $alumniUser->id) {
                    return true;
                }
                if (! empty($alumniUser->username) && in_array((string) $alumniUser->username, [(string) $s->nis, (string) $s->nisn], true)) {
                    return true;
                }

                return ! empty($alumniUser->email)
                    && ! empty($s->email)
                    && strtolower((string) $alumniUser->email) === strtolower((string) $s->email);
            });

            if ($matchedStudent !== null) {
                if ($this->upsertFromMdmStudent($matchedStudent, $alumniUser) !== null) {
                    $syncedCount++;
                }

                continue;
            }

            if ($this->upsertFromMdmUser($alumniUser) !== null) {
                $syncedCount++;
            }
        }

        return $syncedCount;
    }

    /**
     * Pastikan akun alumni MDM yang sedang login langsung memiliki relasi profil Alumnus lokal.
     */
    public function syncForUser(User $user): ?Alumnus
    {
        $existing = Alumnus::query()->where('user_id', (int) $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        if (! $this->mdmRepository->isLiveMode() || ! $user->hasRole(UserRole::ALUMNI)) {
            return null;
        }

        $this->syncAllFromMdm();

        $synced = Alumnus::query()->where('user_id', (int) $user->id)->first();
        if ($synced !== null) {
            return $synced;
        }

        return $this->upsertFromMdmUser($user);
    }

    private function resolveLinkedMdmUser(
        Student $student,
        Collection $usersById,
        Collection $alumniUsersByEmail,
        Collection $alumniUsersByUsername
    ): ?User {
        if ($student->user_id !== null) {
            $candidate = $usersById->get((int) $student->user_id);
            if ($candidate instanceof User) {
                return $candidate;
            }
        }

        if (! empty($student->email)) {
            $byEmail = $alumniUsersByEmail->get(strtolower((string) $student->email));
            if ($byEmail instanceof User) {
                return $byEmail;
            }
        }

        foreach ([$student->nisn, $student->nis] as $code) {
            if (! empty($code)) {
                $byCode = $alumniUsersByUsername->get(strtolower((string) $code));
                if ($byCode instanceof User) {
                    return $byCode;
                }
            }
        }

        return null;
    }

    private function upsertFromMdmStudent(Student $student, ?User $linkedUser): ?Alumnus
    {
        $unitId = (int) ($student->education_unit_id ?? $linkedUser?->education_unit_id ?? 0);
        if ($unitId <= 0) {
            $unitId = (int) ($this->mdmRepository->units()->first()?->id ?? 0);
        }
        if ($unitId <= 0) {
            return null;
        }

        $existing = Alumnus::withTrashed()
            ->where(function ($q) use ($student, $linkedUser, $unitId): void {
                $q->where('student_id', (int) $student->id);

                if ($linkedUser !== null) {
                    $q->orWhere('user_id', (int) $linkedUser->id);
                }

                if (! empty($student->nis)) {
                    $q->orWhere(function ($sub) use ($student, $unitId): void {
                        $sub->where('education_unit_id', $unitId)
                            ->where('nis', (string) $student->nis);
                    });
                }

                if (! empty($student->nisn)) {
                    $q->orWhere('nisn', (string) $student->nisn);
                }
            })
            ->first();

        if ($existing !== null && $existing->trashed()) {
            $existing->restore();
        }

        $graduationYear = $this->resolveGraduationYear($student);
        $entryYear = $student->enrolled_at?->format('Y')
            ?? ($student->entryAcademicYear ? substr((string) $student->entryAcademicYear->name, 0, 4) : null);

        $rawEmail = trim((string) ($student->email ?: $linkedUser?->email ?: ''));
        $safeEmail = $existing?->email;
        if ($rawEmail !== '') {
            $emailConflict = Alumnus::withTrashed()
                ->where('email', $rawEmail)
                ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();
            if (! $emailConflict) {
                $safeEmail = $rawEmail;
            }
        }

        $historyText = $student->classroom
            ? "{$student->educationUnit?->name} — Kelas terakhir {$student->classroom->name} ({$student->classroom->academic_year})"
            : ($student->educationUnit?->name ?? 'Yayasan Pendidikan Putra Harapan');

        $payload = [
            'student_id' => (int) $student->id,
            'user_id' => $linkedUser ? (int) $linkedUser->id : ($existing?->user_id),
            'education_unit_id' => $unitId,
            'nis' => $student->nis ?: $existing?->nis,
            'nisn' => $student->nisn ?: $existing?->nisn,
            'full_name' => $student->full_name ?: ($linkedUser?->name ?? $existing?->full_name ?? 'Alumni'),
            'gender' => $student->gender ?: $existing?->gender,
            'birth_place' => $student->birth_place ?: $existing?->birth_place,
            'birth_date' => $student->birth_date ?: $existing?->birth_date,
            'phone' => $existing?->phone ?: $student->phone,
            'email' => $safeEmail,
            'address' => $existing?->address ?: $student->address,
            'entry_year' => $entryYear ?: $existing?->entry_year,
            'graduation_year' => $existing?->graduation_year ?: $graduationYear,
            'last_class_name' => $student->classroom?->name ?: $existing?->last_class_name,
            'education_history' => $existing?->education_history ?: $historyText,
            'alumni_status' => $existing?->alumni_status ?: 'aktif',
        ];

        if ($existing !== null) {
            $existing->update($payload);

            return $existing->fresh();
        }

        return Alumnus::create($payload);
    }

    private function upsertFromMdmUser(User $alumniUser): ?Alumnus
    {
        $unitId = (int) ($alumniUser->education_unit_id ?: ($this->mdmRepository->units()->first()?->id ?? 0));
        if ($unitId <= 0) {
            return null;
        }

        $existing = Alumnus::withTrashed()
            ->where('user_id', (int) $alumniUser->id)
            ->first();

        if ($existing !== null && $existing->trashed()) {
            $existing->restore();
        }

        $safeEmail = $existing?->email;
        $rawEmail = trim((string) ($alumniUser->email ?? ''));
        if ($rawEmail !== '') {
            $emailConflict = Alumnus::withTrashed()
                ->where('email', $rawEmail)
                ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();
            if (! $emailConflict) {
                $safeEmail = $rawEmail;
            }
        }

        $payload = [
            'user_id' => (int) $alumniUser->id,
            'education_unit_id' => $unitId,
            'nisn' => is_numeric($alumniUser->username) && strlen((string) $alumniUser->username) >= 8
                ? (string) $alumniUser->username
                : $existing?->nisn,
            'full_name' => $alumniUser->name ?: $existing?->full_name ?? 'Alumni',
            'email' => $safeEmail,
            'graduation_year' => $existing?->graduation_year ?: now()->format('Y'),
            'alumni_status' => $existing?->alumni_status ?: 'aktif',
        ];

        if ($existing !== null) {
            $existing->update($payload);

            return $existing->fresh();
        }

        return Alumnus::create($payload);
    }

    private function resolveGraduationYear(Student $student): string
    {
        if ($student->left_at !== null) {
            return $student->left_at->format('Y');
        }

        $academicYearName = (string) ($student->classroom?->academic_year ?? '');
        if (preg_match('/(\d{4})\D+(\d{4})/', $academicYearName, $matches)) {
            return $matches[2];
        }
        if (preg_match('/(\d{4})/', $academicYearName, $matches)) {
            return $matches[1];
        }

        return now()->format('Y');
    }
}
