<?php

namespace App\Services\MasterData;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\ReportCardTemplate;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentExtracurricular;
use App\Models\StudentGuardian;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MasterDataSyncService
{
    /**
     * Sample accounts seeded by FoundationSampleSeeder before MDM integration.
     * Purged only during MDM sync cleanup so sample records do not conflict with MDM users.
     *
     * @var list<string>
     */
    private const LEGACY_SAMPLE_USERNAMES = [
        'admin.yayasan',
        'admin.smp',
        'guru.putraharapan',
        'siswa.putraharapan',
    ];

    public function __construct(private readonly MasterDataApiService $apiService) {}

    /**
     * Tarik seluruh data resmi dari MDM REST API dan sinkronkan ke database lokal.
     *
     * @return array<string, mixed>
     */
    public function syncAll(
        bool $purgeSamples = true,
        bool $includeClassroomMembers = true,
        ?int $initiatedBy = null
    ): array {
        $checkedAt = now()->toIso8601String();

        $endpoints = [
            'units' => '/units',
            'tahun_ajaran' => '/tahun-ajaran',
            'guru' => '/guru',
            'karyawan' => '/karyawan',
            'mata_pelajaran' => '/mata-pelajaran',
            'kelas' => '/kelas',
            'guru_mapel' => '/guru-mapel',
            'jadwal_pelajaran' => '/jadwal-pelajaran',
            'siswa' => '/siswa',
            'orang_tua' => '/orang-tua',
            'ekstrakurikuler' => '/ekstrakurikuler',
            'users' => '/users',
        ];

        $fetched = [];
        foreach ($endpoints as $key => $endpoint) {
            $res = $this->apiService->fetchAllPages($endpoint);
            if (! $res['ok']) {
                $failure = [
                    'ok' => false,
                    'endpoint' => $res['endpoint'],
                    'http_status' => $res['http_status'],
                    'error_type' => $res['error_type'],
                    'message' => sprintf('Sinkronisasi dibatalkan karena gagal mengambil %s: %s', $endpoint, $res['message']),
                    'item_count' => 0,
                    'synced_count' => 0,
                    'failed_count' => 1,
                    'checked_at' => $checkedAt,
                    'breakdown' => [],
                ];
                $this->apiService->recordAudit($failure, 'Sinkronisasi Master Data MDM', $initiatedBy);

                return $failure;
            }
            $fetched[$key] = $res['items'];
        }

        $classroomMembersByClass = [];
        if ($includeClassroomMembers && $fetched['kelas'] !== []) {
            $activeYearIds = collect($fetched['tahun_ajaran'])
                ->filter(fn (array $ta): bool => (bool) ($ta['is_aktif'] ?? false))
                ->pluck('id')
                ->all();

            $latestTaId = collect($fetched['tahun_ajaran'])->max('id');
            $targetTaIds = $activeYearIds !== [] ? $activeYearIds : ($latestTaId ? [$latestTaId] : []);

            foreach ($fetched['kelas'] as $k) {
                $mdmKelasId = (int) ($k['id'] ?? 0);
                $taId = (int) ($k['tahun_ajaran_id'] ?? 0);
                if ($mdmKelasId <= 0 || ($targetTaIds !== [] && ! in_array($taId, $targetTaIds, true))) {
                    continue;
                }

                $memberRes = $this->apiService->fetchAllPages("/kelas/{$mdmKelasId}/siswa");
                if ($memberRes['ok'] && $memberRes['items'] !== []) {
                    $classroomMembersByClass[$mdmKelasId] = $memberRes['items'];
                }
            }
        }

        $breakdown = [];
        $totalFetched = array_sum(array_map('count', $fetched));
        $totalSynced = 0;
        $totalFailed = 0;

        try {
            DB::transaction(function () use ($fetched, $classroomMembersByClass, $purgeSamples, &$breakdown, &$totalSynced, &$totalFailed): void {
                if ($purgeSamples) {
                    $breakdown['cleaned_samples'] = $this->purgeConflictingSampleRecords();
                }

                $unitMap = $this->syncUnits($fetched['units']);
                $breakdown['units'] = count($unitMap);

                [$yearMap, $semesterMap] = $this->syncAcademicYearsAndSemesters($fetched['tahun_ajaran']);
                $breakdown['academic_years'] = count($yearMap);
                $breakdown['semesters'] = count($semesterMap);

                $teacherMap = $this->syncTeachers($fetched['guru'], $fetched['karyawan'], $fetched['kelas'], $unitMap);
                $breakdown['teachers'] = count($teacherMap);

                $subjectMap = $this->syncSubjects($fetched['mata_pelajaran'], $unitMap);
                $breakdown['subjects'] = count($subjectMap);

                $classroomMap = $this->syncClassrooms($fetched['kelas'], $unitMap, $semesterMap, $teacherMap);
                $breakdown['classrooms'] = count($classroomMap);

                $assignmentResult = $this->syncTeacherAssignments($fetched['guru_mapel'], $teacherMap, $classroomMap, $subjectMap);
                $breakdown['teacher_assignments'] = $assignmentResult;

                $scheduleCount = $this->syncSchedules(
                    $fetched['jadwal_pelajaran'],
                    $unitMap,
                    $semesterMap,
                    $classroomMap,
                    $subjectMap,
                    $teacherMap
                );
                $breakdown['schedules'] = $scheduleCount;

                $orangTuaMap = $this->indexOrangTua($fetched['orang_tua']);
                $breakdown['orang_tua'] = count($orangTuaMap);

                $studentResult = $this->syncStudents($fetched['siswa'], $unitMap, $classroomMap, $classroomMembersByClass, $orangTuaMap);
                $breakdown['students'] = $studentResult['synced'];
                $totalFailed += $studentResult['failed'];

                $ekskulCount = $this->syncExtracurriculars($fetched['ekstrakurikuler'], $unitMap);
                $breakdown['extracurriculars'] = $ekskulCount;

                $userResult = $this->syncUsers($fetched['users'], $unitMap);
                $breakdown['users'] = $userResult['synced'];
                $breakdown['users_skipped_unmapped_role'] = $userResult['skipped'];
                $totalFailed += $userResult['failed'];

                $totalSynced = $breakdown['units']
                    + $breakdown['semesters']
                    + $breakdown['teachers']
                    + $breakdown['subjects']
                    + $breakdown['classrooms']
                    + $breakdown['teacher_assignments']
                    + $breakdown['schedules']
                    + $breakdown['students']
                    + $breakdown['extracurriculars']
                    + $breakdown['users'];
            });
        } catch (Throwable $e) {
            $failure = [
                'ok' => false,
                'endpoint' => '/sync-all',
                'http_status' => 500,
                'error_type' => 'sync_exception',
                'message' => 'Sinkronisasi gagal saat menyimpan ke database lokal: ' . $e->getMessage(),
                'item_count' => $totalFetched,
                'synced_count' => 0,
                'failed_count' => 1,
                'checked_at' => $checkedAt,
                'breakdown' => $breakdown,
            ];
            $this->apiService->recordAudit($failure, 'Sinkronisasi Master Data MDM', $initiatedBy);

            return $failure;
        }

        $result = [
            'ok' => true,
            'endpoint' => '/sync-all',
            'http_status' => 200,
            'error_type' => null,
            'message' => sprintf(
                'Sinkronisasi selesai: %d unit, %d semester, %d guru, %d kelas, %d mapel, %d jadwal, %d siswa, %d ekskul, %d akun pengguna.',
                $breakdown['units'] ?? 0,
                $breakdown['semesters'] ?? 0,
                $breakdown['teachers'] ?? 0,
                $breakdown['classrooms'] ?? 0,
                $breakdown['subjects'] ?? 0,
                $breakdown['schedules'] ?? 0,
                $breakdown['students'] ?? 0,
                $breakdown['extracurriculars'] ?? 0,
                $breakdown['users'] ?? 0
            ),
            'item_count' => $totalFetched,
            'synced_count' => $totalSynced,
            'failed_count' => $totalFailed,
            'checked_at' => $checkedAt,
            'breakdown' => $breakdown,
            'fields' => array_keys($breakdown),
            'raw_top_keys' => ['units', 'tahun-ajaran', 'guru', 'mata-pelajaran', 'kelas', 'guru-mapel', 'jadwal-pelajaran', 'siswa', 'orang-tua', 'ekstrakurikuler', 'users'],
        ];

        $this->apiService->recordAudit($result, 'Sinkronisasi Master Data MDM', $initiatedBy);

        return $result;
    }

    /**
     * Sinkronkan atau buat akun User lokal dari payload UserResource MDM (digunakan saat sync & login).
     *
     * @param  array<string, mixed>  $mdmUser
     * @param  array<int, EducationUnit>  $unitMap
     */
    public function upsertMdmUser(array $mdmUser, array $unitMap = [], ?string $plainPasswordForLocalHash = null): ?User
    {
        $mdmId = (int) ($mdmUser['id'] ?? 0);
        $email = $this->normalizeEmail($mdmUser['email'] ?? null);
        $rawUsername = $this->cleanString($mdmUser['username'] ?? null);

        if ($mdmId <= 0 && $email === null && $rawUsername === null) {
            return null;
        }

        $localRoleName = $this->resolveLocalRoleName($mdmUser);
        if ($localRoleName === null) {
            return null;
        }

        $role = Role::query()->where('name', $localRoleName)->first();
        if (! $role) {
            return null;
        }

        $unitId = null;
        if ($localRoleName !== UserRole::ADMIN_YAYASAN->value) {
            $mdmUnitId = (int) ($mdmUser['unit_id'] ?? ($mdmUser['unit']['id'] ?? 0));
            if ($mdmUnitId > 0) {
                $unit = $unitMap[$mdmUnitId] ?? EducationUnit::query()->where('master_data_id', $mdmUnitId)->first();
                if (! $unit && is_array($mdmUser['unit'] ?? null)) {
                    $unit = $this->upsertSingleUnit($mdmUser['unit']);
                }
                $unitId = $unit?->id;
            }
        }

        $user = $mdmId > 0
            ? User::query()->where('master_data_id', $mdmId)->first()
            : null;

        if (! $user && $email !== null) {
            $user = User::query()->where('email', $email)->first();
        }

        if (! $user && $rawUsername !== null) {
            $user = User::query()->where('username', $rawUsername)->first();
        }

        $resolvedEmail = $email ?? ($user?->email ?: sprintf('mdm.user.%d@putraharapan.my.id', max(1, $mdmId)));
        if ($user) {
            $emailCollision = User::query()
                ->where('email', $resolvedEmail)
                ->where('id', '!=', $user->id)
                ->exists();
            if ($emailCollision) {
                $resolvedEmail = sprintf('mdm.%d.%s', max(1, $mdmId), $resolvedEmail);
            }
        } else {
            while (User::query()->where('email', $resolvedEmail)->exists()) {
                $resolvedEmail = sprintf('mdm.%d.%s', max(1, $mdmId), $resolvedEmail);
            }
        }

        $baseUsername = $rawUsername
            ?? ($email !== null ? Str::before($email, '@') : sprintf('mdm.%d', max(1, $mdmId)));
        $baseUsername = Str::limit(preg_replace('/[^a-zA-Z0-9._-]/', '_', $baseUsername) ?: 'user', 50, '');
        $resolvedUsername = $this->ensureUniqueUsername($baseUsername, $user?->id);

        $attributes = [
            'master_data_id' => $mdmId > 0 ? $mdmId : $user?->master_data_id,
            'name' => $this->cleanString($mdmUser['name'] ?? null) ?? $resolvedUsername,
            'username' => $resolvedUsername,
            'email' => $resolvedEmail,
            'role_id' => $role->id,
            'education_unit_id' => $unitId,
            'is_active' => (bool) ($mdmUser['is_aktif'] ?? true),
            'last_synced_at' => now(),
        ];

        if ($plainPasswordForLocalHash !== null && $plainPasswordForLocalHash !== '') {
            $attributes['password'] = Hash::make($plainPasswordForLocalHash);
        } elseif (! $user) {
            // Akun baru hasil sinkronisasi memakai password acak kuat karena autentikasi diarahkan ke MDM.
            $attributes['password'] = Hash::make(Str::random(40));
        }

        if ($user) {
            $user->fill($attributes);
            $user->save();
        } else {
            $user = User::query()->create($attributes);
        }

        $this->linkUserProfileRelations($user, $mdmUser, $unitId);

        return $user;
    }

    /**
     * Petakan role dari MDM UserResource menjadi salah satu dari 5 role resmi aplikasi lokal.
     *
     * @param  array<string, mixed>  $mdmUser
     */
    public function resolveLocalRoleName(array $mdmUser): ?string
    {
        $primary = strtolower((string) ($mdmUser['role'] ?? ''));
        $roles = array_values(array_unique(array_filter(array_map(
            static fn ($item): string => strtolower((string) $item),
            array_merge([$primary], is_array($mdmUser['roles'] ?? null) ? $mdmUser['roles'] : [])
        ))));

        if (array_intersect($roles, ['superadmin', 'ketua_yayasan', 'admin_yayasan']) !== []) {
            return UserRole::ADMIN_YAYASAN->value;
        }

        if ($primary === 'guru' || (! in_array('kepala_sekolah', $roles, true) && in_array('guru', $roles, true))) {
            return UserRole::GURU->value;
        }

        if (array_intersect($roles, ['kepala_sekolah', 'staf', 'admin_sekolah']) !== []) {
            return UserRole::ADMIN_SEKOLAH->value;
        }

        if (in_array('siswa', $roles, true)) {
            return UserRole::SISWA->value;
        }

        if (in_array('alumni', $roles, true)) {
            return UserRole::ALUMNI->value;
        }

        // Role khusus di MDM seperti orang_tua tidak masuk ke 5 role portal akademik ini.
        return null;
    }

    /**
     * Hapus data sampel awal hasil seeder (yang belum punya master_data_id) agar tidak bentrok dengan MDM.
     *
     * @return array<string, int>
     */
    public function purgeConflictingSampleRecords(): array
    {
        $summary = [
            'users' => 0,
            'teachers' => 0,
            'students' => 0,
            'classrooms' => 0,
            'subjects' => 0,
            'academic_years' => 0,
            'extracurriculars' => 0,
            'schedules' => 0,
            'teacher_assignments' => 0,
        ];

        $sampleStudentIds = Student::withTrashed()
            ->whereNull('master_data_id')
            ->where('nis', '202607001')
            ->pluck('id')
            ->all();

        $sampleTeacherIds = Teacher::withTrashed()
            ->whereNull('master_data_id')
            ->where('nip', '198804152015031001')
            ->pluck('id')
            ->all();

        $sampleSubjectIds = Subject::withTrashed()
            ->whereNull('master_data_id')
            ->whereIn('code', ['SMP-MTK', 'SMP-PAI', 'SMP-PP', 'SMP-BIN', 'SMP-IPA'])
            ->pluck('id')
            ->all();

        $sampleClassroomIds = Classroom::withTrashed()
            ->whereNull('master_data_id')
            ->whereIn('name', ['VII-A', 'VIII-B'])
            ->where('academic_year', '2026/2027')
            ->pluck('id')
            ->all();

        if ($sampleStudentIds !== []) {
            if (Schema::hasTable('report_card_histories')) {
                $rcIds = ReportCard::query()->whereIn('student_id', $sampleStudentIds)->pluck('id')->all();
                if ($rcIds !== []) {
                    DB::table('report_card_histories')->whereIn('report_card_id', $rcIds)->delete();
                }
            }
            ReportCard::query()->whereIn('student_id', $sampleStudentIds)->delete();
            StudentExtracurricular::query()->whereIn('student_id', $sampleStudentIds)->delete();
            if (Schema::hasTable('attendance_histories')) {
                DB::table('attendance_histories')->whereIn('student_id', $sampleStudentIds)->delete();
            }
            Attendance::query()->whereIn('student_id', $sampleStudentIds)->delete();
            if (Schema::hasTable('grade_histories')) {
                DB::table('grade_histories')->whereIn('student_id', $sampleStudentIds)->delete();
            }
            Grade::query()->whereIn('student_id', $sampleStudentIds)->delete();
            StudentGuardian::query()->whereIn('student_id', $sampleStudentIds)->delete();
            DB::table('student_status_histories')->whereIn('student_id', $sampleStudentIds)->delete();
            DB::table('student_profile_change_requests')->whereIn('student_id', $sampleStudentIds)->delete();
            if (Schema::hasTable('student_risk_assessments')) {
                DB::table('student_risk_assessments')->whereIn('student_id', $sampleStudentIds)->delete();
            }
            if (Schema::hasTable('risk_analysis_runs')) {
                DB::table('risk_analysis_runs')->whereIn('student_id', $sampleStudentIds)->update(['student_id' => null]);
            }

            $summary['students'] = Student::withTrashed()->whereIn('id', $sampleStudentIds)->forceDelete();
        }

        if ($sampleClassroomIds !== [] || $sampleSubjectIds !== [] || $sampleTeacherIds !== []) {
            if (Schema::hasTable('attendance_sessions')) {
                DB::table('attendance_sessions')
                    ->when($sampleClassroomIds !== [], fn ($q) => $q->orWhereIn('classroom_id', $sampleClassroomIds))
                    ->when($sampleSubjectIds !== [], fn ($q) => $q->orWhereIn('subject_id', $sampleSubjectIds))
                    ->when($sampleTeacherIds !== [], fn ($q) => $q->orWhereIn('teacher_id', $sampleTeacherIds))
                    ->delete();
            }
            if (Schema::hasTable('grade_histories') && ($sampleSubjectIds !== [])) {
                DB::table('grade_histories')->whereIn('subject_id', $sampleSubjectIds)->delete();
            }
            if ($sampleClassroomIds !== [] || $sampleSubjectIds !== []) {
                Grade::query()
                    ->when($sampleClassroomIds !== [], fn ($q) => $q->orWhereIn('classroom_id', $sampleClassroomIds))
                    ->when($sampleSubjectIds !== [], fn ($q) => $q->orWhereIn('subject_id', $sampleSubjectIds))
                    ->delete();
            }
            if ($sampleClassroomIds !== []) {
                Attendance::query()->whereIn('classroom_id', $sampleClassroomIds)->delete();
                ReportCard::query()->whereIn('classroom_id', $sampleClassroomIds)->delete();
                if (Schema::hasTable('student_risk_assessments')) {
                    DB::table('student_risk_assessments')->whereIn('classroom_id', $sampleClassroomIds)->update(['classroom_id' => null]);
                }
                if (Schema::hasTable('risk_analysis_runs')) {
                    DB::table('risk_analysis_runs')->whereIn('classroom_id', $sampleClassroomIds)->update(['classroom_id' => null]);
                }
            }

            TeacherAssignment::query()
                ->when($sampleClassroomIds !== [], fn ($q) => $q->orWhereIn('classroom_id', $sampleClassroomIds))
                ->when($sampleSubjectIds !== [], fn ($q) => $q->orWhereIn('subject_id', $sampleSubjectIds))
                ->when($sampleTeacherIds !== [], fn ($q) => $q->orWhereIn('teacher_id', $sampleTeacherIds))
                ->delete();
        }

        if ($sampleSubjectIds !== []) {
            DB::table('report_card_template_subjects')->whereIn('subject_id', $sampleSubjectIds)->delete();
            if (Schema::hasTable('assessment_components')) {
                DB::table('assessment_components')->whereIn('subject_id', $sampleSubjectIds)->delete();
            }
            SubjectKkm::query()->whereIn('subject_id', $sampleSubjectIds)->delete();
            $summary['subjects'] = Subject::withTrashed()->whereIn('id', $sampleSubjectIds)->forceDelete();
        }

        if ($sampleClassroomIds !== []) {
            Student::withTrashed()->whereIn('classroom_id', $sampleClassroomIds)->update(['classroom_id' => null]);
            $summary['classrooms'] = Classroom::withTrashed()->whereIn('id', $sampleClassroomIds)->forceDelete();
        }

        if ($sampleTeacherIds !== []) {
            Classroom::withTrashed()->whereIn('homeroom_teacher_id', $sampleTeacherIds)->update(['homeroom_teacher_id' => null]);
            Attendance::query()->whereIn('teacher_id', $sampleTeacherIds)->update(['teacher_id' => null]);
            Grade::query()->whereIn('teacher_id', $sampleTeacherIds)->update(['teacher_id' => null]);
            $summary['teachers'] = Teacher::withTrashed()->whereIn('id', $sampleTeacherIds)->forceDelete();
        }

        // Bersihkan ekstra sampel lama yang belum ditautkan ke MDM dan belum memiliki peserta siswa aktif
        $sampleEkskulIds = Extracurricular::query()
            ->whereNull('master_data_id')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('student_extracurriculars')
                    ->whereColumn('student_extracurriculars.extracurricular_id', 'extracurriculars.id');
            })
            ->pluck('id')
            ->all();

        if ($sampleEkskulIds !== []) {
            $summary['extracurriculars'] = Extracurricular::query()->whereIn('id', $sampleEkskulIds)->delete();
        }

        // Bersihkan academic year sampel awal bila belum terhubung ke kelas/nilai/absensi manapun
        $sampleYearIds = AcademicYear::withTrashed()
            ->whereNull('master_data_id')
            ->whereDoesntHave('classrooms')
            ->whereDoesntHave('subjectKkms')
            ->pluck('id')
            ->all();

        if ($sampleYearIds !== []) {
            Semester::query()
                ->whereIn('academic_year_id', $sampleYearIds)
                ->whereNull('master_data_id')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('grades')->whereColumn('grades.semester_id', 'semesters.id'))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('attendances')->whereColumn('attendances.semester_id', 'semesters.id'))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('report_cards')->whereColumn('report_cards.semester_id', 'semesters.id'))
                ->delete();

            $deletableYears = AcademicYear::withTrashed()
                ->whereIn('id', $sampleYearIds)
                ->whereDoesntHave('semesters')
                ->pluck('id')
                ->all();

            if ($deletableYears !== []) {
                $summary['academic_years'] = AcademicYear::withTrashed()->whereIn('id', $deletableYears)->forceDelete();
            }
        }

        // Bersihkan user sampel lama selain alumni (FK nullable disetel NULL oleh DB/secara eksplisit)
        $sampleUsers = User::query()
            ->whereNull('master_data_id')
            ->whereIn('username', self::LEGACY_SAMPLE_USERNAMES)
            ->get();

        foreach ($sampleUsers as $sampleUser) {
            Teacher::withTrashed()->where('user_id', $sampleUser->id)->update(['user_id' => null]);
            Student::withTrashed()->where('user_id', $sampleUser->id)->update(['user_id' => null]);
            $sampleUser->delete();
            $summary['users']++;
        }

        // Bersihkan jadwal dan penugasan guru non-MDM agar seluruhnya berasal dari MDM
        if (Schema::hasTable('class_schedules') && Schema::hasColumn('class_schedules', 'master_data_id')) {
            $summary['schedules'] = ClassSchedule::query()->whereNull('master_data_id')->delete();
        }
        $summary['teacher_assignments'] = TeacherAssignment::query()->whereNull('master_data_id')->delete();

        return $summary;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<int, EducationUnit>
     */
    private function syncUnits(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            $unit = $this->upsertSingleUnit($item);
            if ($unit && isset($item['id'])) {
                $map[(int) $item['id']] = $unit;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function upsertSingleUnit(array $item): ?EducationUnit
    {
        $mdmId = (int) ($item['id'] ?? 0);
        $rawCode = strtoupper(trim((string) ($item['kode_unit'] ?? '')));
        $rawLevel = strtoupper(trim((string) ($item['jenjang'] ?? $rawCode)));

        if ($mdmId <= 0 && $rawCode === '') {
            return null;
        }

        $localLevel = match ($rawLevel) {
            'PG', 'KB' => 'kb',
            'TK' => 'tk',
            'SD' => 'sd',
            'SMP' => 'smp',
            'SMA' => 'sma',
            'BOARDING' => 'boarding',
            'TPA' => 'tpa',
            default => strtolower($rawLevel !== '' ? $rawLevel : $rawCode),
        };

        $unit = $mdmId > 0
            ? EducationUnit::withTrashed()->where('master_data_id', $mdmId)->first()
            : null;

        if (! $unit && $rawCode !== '') {
            $candidateCodes = $rawCode === 'PG' ? ['PG', 'KB'] : [$rawCode];
            $unit = EducationUnit::withTrashed()->whereIn('code', $candidateCodes)->first();
        }

        $code = Str::limit($rawCode !== '' ? $rawCode : strtoupper($localLevel), 20, '');
        $name = Str::limit($this->cleanString($item['nama_unit'] ?? null) ?? $code, 120, '');
        $hasRisk = EducationUnit::levelSupportsRiskAnalysis($localLevel);

        $data = [
            'master_data_id' => $mdmId > 0 ? $mdmId : null,
            'code' => $code,
            'name' => $name,
            'level' => $localLevel,
            'has_risk_analysis' => $hasRisk,
            'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
            'phone' => Str::limit((string) ($item['telepon'] ?? ''), 30, '') ?: null,
            'is_active' => (bool) ($item['is_aktif'] ?? true),
        ];

        if ($unit) {
            if ($unit->trashed()) {
                $unit->restore();
            }
            $unit->fill($data);
            $unit->save();
        } else {
            $unit = EducationUnit::query()->create($data);
        }

        // Sinkronkan nama sekolah & kepala sekolah pada template rapor agar selalu akurat
        $principal = $this->cleanString($item['kepala_sekolah'] ?? null);
        $templateQuery = ReportCardTemplate::query()->where('education_unit_id', $unit->id);
        if ($templateQuery->exists()) {
            $templateQuery->update(array_filter([
                'school_name' => $unit->name,
                'school_address' => $unit->address,
                'school_phone' => $unit->phone,
                'principal_name' => $principal,
            ], static fn ($v) => $v !== null));
        }

        return $unit;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{0: array<string, AcademicYear>, 1: array<int, Semester>}
     */
    private function syncAcademicYearsAndSemesters(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $yearName = $this->extractAcademicYearName($item);
            $grouped[$yearName][] = $item;
        }

        $anyActiveYear = false;
        $anyActiveSemester = false;
        foreach ($items as $item) {
            if ((bool) ($item['is_aktif'] ?? false)) {
                $anyActiveYear = true;
                $anyActiveSemester = true;
                break;
            }
        }

        if ($anyActiveYear) {
            AcademicYear::query()->update(['is_active' => false]);
        }
        if ($anyActiveSemester) {
            Semester::query()->update(['is_active' => false]);
        }

        $yearMap = [];
        $semesterMap = [];

        foreach ($grouped as $yearName => $rows) {
            $minStart = collect($rows)->pluck('tanggal_mulai')->filter()->min();
            $maxEnd = collect($rows)->pluck('tanggal_selesai')->filter()->max();
            $isYearActive = collect($rows)->contains(fn (array $r): bool => (bool) ($r['is_aktif'] ?? false));

            $year = AcademicYear::withTrashed()
                ->whereNull('education_unit_id')
                ->where('name', $yearName)
                ->first();

            $yearData = [
                'education_unit_id' => null,
                'name' => Str::limit($yearName, 20, ''),
                'start_date' => $this->parseDate($minStart),
                'end_date' => $this->parseDate($maxEnd),
                'is_active' => $isYearActive,
            ];

            if ($year) {
                if ($year->trashed()) {
                    $year->restore();
                }
                $year->fill($yearData);
                $year->save();
            } else {
                $year = AcademicYear::query()->create($yearData);
            }

            $yearMap[$yearName] = $year;

            foreach ($rows as $row) {
                $mdmTaId = (int) ($row['id'] ?? 0);
                $type = strtolower(trim((string) ($row['semester'] ?? 'ganjil')));
                $type = in_array($type, ['ganjil', 'genap'], true) ? $type : 'ganjil';

                $semester = $mdmTaId > 0
                    ? Semester::query()->where('master_data_id', $mdmTaId)->first()
                    : null;

                if (! $semester) {
                    $semester = Semester::query()
                        ->where('academic_year_id', $year->id)
                        ->where('type', $type)
                        ->first();
                }

                $semData = [
                    'master_data_id' => $mdmTaId > 0 ? $mdmTaId : null,
                    'academic_year_id' => $year->id,
                    'type' => $type,
                    'name' => Str::limit($this->cleanString($row['nama'] ?? null) ?? ($type === 'ganjil' ? 'Semester Ganjil' : 'Semester Genap'), 60, ''),
                    'start_date' => $this->parseDate($row['tanggal_mulai'] ?? null),
                    'end_date' => $this->parseDate($row['tanggal_selesai'] ?? null),
                    'is_active' => (bool) ($row['is_aktif'] ?? false),
                ];

                if ($semester) {
                    $semester->fill($semData);
                    $semester->save();
                } else {
                    $semester = Semester::query()->create($semData);
                }

                if ($mdmTaId > 0) {
                    $semesterMap[$mdmTaId] = $semester;
                }
            }
        }

        return [$yearMap, $semesterMap];
    }

    /**
     * @param  list<array<string, mixed>>  $guruItems
     * @param  list<array<string, mixed>>  $karyawanItems
     * @param  list<array<string, mixed>>  $kelasItems
     * @param  array<int, EducationUnit>  $unitMap
     * @return array<int, Teacher>
     */
    private function syncTeachers(array $guruItems, array $karyawanItems, array $kelasItems, array $unitMap): array
    {
        $homeroomTeacherIds = collect($kelasItems)
            ->pluck('wali_kelas_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $merged = [];
        foreach ($karyawanItems as $row) {
            $id = (int) ($row['id'] ?? 0);
            $roles = array_map('strtolower', array_merge([(string) ($row['role'] ?? '')], is_array($row['roles'] ?? null) ? $row['roles'] : []));
            if ($id > 0 && (in_array('guru', $roles, true) || in_array($id, $homeroomTeacherIds, true))) {
                $merged[$id] = $row;
            }
        }
        foreach ($guruItems as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $merged[$id] = array_merge($merged[$id] ?? [], $row);
            }
        }

        $fallbackUnit = collect($unitMap)->first() ?? EducationUnit::query()->first();
        $map = [];

        foreach ($merged as $mdmId => $item) {
            $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $unitMap[$mdmUnitId] ?? ($fallbackUnit ?? null);
            if (! $unit) {
                continue;
            }

            $nip = $this->cleanUniqueCode($item['nip'] ?? null, 40);
            $nuptk = $this->cleanUniqueCode($item['nuptk'] ?? null, 40);
            $email = $this->normalizeEmail($item['email'] ?? null);

            $teacher = Teacher::withTrashed()->where('master_data_id', $mdmId)->first();
            if (! $teacher && $nip !== null) {
                $teacher = Teacher::withTrashed()->where('nip', $nip)->first();
            }
            if (! $teacher && $email !== null) {
                $teacher = Teacher::withTrashed()->where('email', $email)->first();
            }

            $ignoreId = $teacher?->id;
            if ($nip !== null && Teacher::withTrashed()->where('nip', $nip)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                $nip = null;
            }
            if ($nuptk !== null && Teacher::withTrashed()->where('nuptk', $nuptk)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                $nuptk = null;
            }
            if ($email !== null && Teacher::withTrashed()->where('email', $email)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                $email = null;
            }

            $gender = strtoupper(trim((string) ($item['jenis_kelamin'] ?? '')));
            $data = [
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'full_name' => Str::limit($this->cleanString($item['nama'] ?? null) ?? ('Guru ' . $mdmId), 150, ''),
                'nip' => $nip,
                'nuptk' => $nuptk,
                'gender' => in_array($gender, ['L', 'P'], true) ? $gender : null,
                'birth_place' => Str::limit((string) ($item['tempat_lahir'] ?? ''), 100, '') ?: null,
                'birth_date' => $this->parseDate($item['tanggal_lahir'] ?? null),
                'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
                'phone' => Str::limit((string) ($item['telepon'] ?? ''), 30, '') ?: null,
                'email' => $email,
                'is_active' => (bool) ($item['is_aktif'] ?? true),
            ];

            if ($teacher) {
                if ($teacher->trashed()) {
                    $teacher->restore();
                }
                $teacher->fill($data);
                $teacher->save();
            } else {
                $teacher = Teacher::query()->create($data);
            }

            $map[$mdmId] = $teacher;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     * @return array<int, Subject>
     */
    private function syncSubjects(array $items, array $unitMap): array
    {
        $map = [];
        $fallbackUnit = collect($unitMap)->first() ?? EducationUnit::query()->first();

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $unitMap[$mdmUnitId] ?? $fallbackUnit;
            if (! $unit || $mdmId <= 0) {
                continue;
            }

            $code = Str::limit($this->cleanString($item['kode_mapel'] ?? null) ?? ('MAPEL-' . $mdmId), 30, '');
            $name = Str::limit($this->cleanString($item['nama_mapel'] ?? null) ?? $code, 120, '');

            $subject = Subject::withTrashed()->where('master_data_id', $mdmId)->first()
                ?? Subject::withTrashed()
                    ->where('education_unit_id', $unit->id)
                    ->where('code', $code)
                    ->first();

            $ignoreId = $subject?->id;
            if (Subject::withTrashed()
                ->where('education_unit_id', $unit->id)
                ->where('code', $code)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()) {
                $code = Str::limit($code . '-' . $mdmId, 30, '');
            }

            $data = [
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'code' => $code,
                'name' => $name,
                'subject_group' => Str::limit((string) ($item['kelompok'] ?? ''), 60, '') ?: null,
                'default_kkm' => $subject?->default_kkm ?? 75.00,
                'is_active' => true,
            ];

            if ($subject) {
                if ($subject->trashed()) {
                    $subject->restore();
                }
                $subject->fill($data);
                $subject->save();
            } else {
                $subject = Subject::query()->create($data);
            }

            $map[$mdmId] = $subject;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     * @param  array<int, Semester>  $semesterMap
     * @param  array<int, Teacher>  $teacherMap
     * @return array<int, Classroom>
     */
    private function syncClassrooms(array $items, array $unitMap, array $semesterMap, array $teacherMap): array
    {
        $map = [];
        $fallbackUnit = collect($unitMap)->first() ?? EducationUnit::query()->first();
        $fallbackYear = AcademicYear::query()->where('is_active', true)->first() ?? AcademicYear::query()->first();

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $unitMap[$mdmUnitId] ?? $fallbackUnit;
            if (! $unit || $mdmId <= 0) {
                continue;
            }

            $mdmTaId = (int) ($item['tahun_ajaran_id'] ?? ($item['tahun_ajaran']['id'] ?? 0));
            $semester = $semesterMap[$mdmTaId] ?? null;
            $academicYear = $semester?->academicYear ?? $fallbackYear;
            $yearName = $academicYear?->name ?? $this->extractAcademicYearName($item['tahun_ajaran'] ?? []);

            $rawName = $this->cleanString($item['nama_kelas'] ?? null) ?? ($this->cleanString($item['kode_kelas'] ?? null) ?? ('Kelas ' . $mdmId));
            $name = Str::limit($rawName, 60, '');

            $waliId = (int) ($item['wali_kelas_id'] ?? 0);
            $homeroomTeacher = $waliId > 0 ? ($teacherMap[$waliId] ?? Teacher::query()->where('master_data_id', $waliId)->first()) : null;

            $classroom = Classroom::withTrashed()->where('master_data_id', $mdmId)->first()
                ?? Classroom::withTrashed()
                    ->where('education_unit_id', $unit->id)
                    ->where('name', $name)
                    ->where('academic_year', $yearName)
                    ->first();

            // Jika bentrok unik nama kelas pada tahun ajaran yang sama (misal Ganjil vs Genap di MDM), bedakan dengan kode_kelas ringkas
            $ignoreId = $classroom?->id;
            if (Classroom::withTrashed()
                ->where('education_unit_id', $unit->id)
                ->where('name', $name)
                ->where('academic_year', $yearName)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()) {
                $name = Str::limit($name . ' #' . $mdmId, 60, '');
            }

            $data = [
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'name' => $name,
                'grade_level' => isset($item['tingkat']) ? Str::limit((string) $item['tingkat'], 30, '') : null,
                'academic_year_id' => $academicYear?->id,
                'academic_year' => Str::limit($yearName, 20, ''),
                'homeroom_teacher_id' => $homeroomTeacher?->id,
                'is_active' => true,
            ];

            if ($classroom) {
                if ($classroom->trashed()) {
                    $classroom->restore();
                }
                $classroom->fill($data);
                $classroom->save();
            } else {
                $classroom = Classroom::query()->create($data);
            }

            $map[$mdmId] = $classroom;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, Teacher>  $teacherMap
     * @param  array<int, Classroom>  $classroomMap
     * @param  array<int, Subject>  $subjectMap
     */
    private function syncTeacherAssignments(array $items, array $teacherMap, array $classroomMap, array $subjectMap): int
    {
        $count = 0;

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $teacher = $teacherMap[(int) ($item['guru_id'] ?? 0)] ?? Teacher::query()->where('master_data_id', (int) ($item['guru_id'] ?? 0))->first();
            $classroom = $classroomMap[(int) ($item['kelas_id'] ?? 0)] ?? Classroom::query()->where('master_data_id', (int) ($item['kelas_id'] ?? 0))->first();
            $subject = $subjectMap[(int) ($item['mata_pelajaran_id'] ?? 0)] ?? Subject::query()->where('master_data_id', (int) ($item['mata_pelajaran_id'] ?? 0))->first();

            if (! $teacher || ! $classroom || ! $subject) {
                continue;
            }

            $assignment = $mdmId > 0 ? TeacherAssignment::query()->where('master_data_id', $mdmId)->first() : null;
            if (! $assignment) {
                $assignment = TeacherAssignment::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('classroom_id', $classroom->id)
                    ->where('subject_id', $subject->id)
                    ->first();
            }

            $data = [
                'master_data_id' => $mdmId > 0 ? $mdmId : null,
                'teacher_id' => $teacher->id,
                'classroom_id' => $classroom->id,
                'subject_id' => $subject->id,
                'is_homeroom' => $classroom->homeroom_teacher_id === $teacher->id,
            ];

            if ($assignment) {
                $assignment->fill($data);
                $assignment->save();
            } else {
                TeacherAssignment::query()->create($data);
            }
            $count++;
        }

        return $count;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     * @param  array<int, Semester>  $semesterMap
     * @param  array<int, Classroom>  $classroomMap
     * @param  array<int, Subject>  $subjectMap
     * @param  array<int, Teacher>  $teacherMap
     */
    private function syncSchedules(
        array $items,
        array $unitMap,
        array $semesterMap,
        array $classroomMap,
        array $subjectMap,
        array $teacherMap
    ): int {
        if (! Schema::hasTable('class_schedules')) {
            return 0;
        }

        $dayMap = [
            'senin' => 1,
            'selasa' => 2,
            'rabu' => 3,
            'kamis' => 4,
            'jumat' => 5,
            'sabtu' => 6,
        ];

        $syncedIds = [];

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            if ($mdmId <= 0) {
                continue;
            }

            $classroom = $classroomMap[(int) ($item['kelas_id'] ?? 0)]
                ?? Classroom::query()->where('master_data_id', (int) ($item['kelas_id'] ?? 0))->first();
            $subject = $subjectMap[(int) ($item['mata_pelajaran_id'] ?? 0)]
                ?? Subject::query()->where('master_data_id', (int) ($item['mata_pelajaran_id'] ?? 0))->first();

            if (! $classroom || ! $subject) {
                continue;
            }

            $mdmGuruId = (int) ($item['guru_id'] ?? 0);
            $teacher = $mdmGuruId > 0
                ? ($teacherMap[$mdmGuruId] ?? Teacher::query()->where('master_data_id', $mdmGuruId)->first())
                : null;

            $mdmTaId = (int) ($item['tahun_ajaran_id'] ?? 0);
            $semester = $mdmTaId > 0
                ? ($semesterMap[$mdmTaId] ?? Semester::query()->where('master_data_id', $mdmTaId)->first())
                : null;

            $academicYearId = $semester?->academic_year_id ?? $classroom->academic_year_id;
            if (! $academicYearId) {
                continue;
            }

            $hariStr = strtolower(trim((string) ($item['hari'] ?? 'senin')));
            $dayOfWeek = $dayMap[$hariStr] ?? 1;

            $startRaw = trim((string) ($item['jam_mulai'] ?? '07:00'));
            $endRaw = trim((string) ($item['jam_selesai'] ?? '08:00'));
            $startTime = strlen($startRaw) === 5 ? $startRaw . ':00' : Str::limit($startRaw, 8, '');
            $endTime = strlen($endRaw) === 5 ? $endRaw . ':00' : Str::limit($endRaw, 8, '');

            $roomName = is_array($item['ruang'] ?? null)
                ? $this->cleanString($item['ruang']['nama_ruang'] ?? null)
                : $this->cleanString($item['ruang'] ?? null);

            ClassSchedule::query()->updateOrCreate(
                ['master_data_id' => $mdmId],
                [
                    'education_unit_id' => $classroom->education_unit_id,
                    'academic_year_id' => $academicYearId,
                    'semester_id' => $semester?->id,
                    'classroom_id' => $classroom->id,
                    'subject_id' => $subject->id,
                    'teacher_id' => $teacher?->id,
                    'day_of_week' => $dayOfWeek,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'room' => $roomName ? Str::limit($roomName, 80, '') : null,
                    'notes' => $this->cleanString($item['keterangan'] ?? null)
                        ? Str::limit((string) $item['keterangan'], 255, '')
                        : null,
                    'is_active' => (bool) ($item['is_aktif'] ?? true),
                ]
            );

            $syncedIds[] = $mdmId;
        }

        if ($syncedIds !== []) {
            ClassSchedule::query()
                ->whereNotNull('master_data_id')
                ->whereNotIn('master_data_id', $syncedIds)
                ->delete();
        }

        return count($syncedIds);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function indexOrangTua(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id > 0) {
                $map[$id] = $item;
            }
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     * @param  array<int, Classroom>  $classroomMap
     * @param  array<int, list<array<string, mixed>>>  $classroomMembersByClass
     * @param  array<int, array<string, mixed>>  $orangTuaMap
     * @return array{synced: int, failed: int}
     */
    private function syncStudents(
        array $items,
        array $unitMap,
        array $classroomMap,
        array $classroomMembersByClass,
        array $orangTuaMap = []
    ): array {
        $fallbackUnit = collect($unitMap)->first() ?? EducationUnit::query()->first();
        $studentByMdmId = [];
        $synced = 0;
        $failed = 0;

        $studentClassroomLookup = [];
        foreach ($classroomMembersByClass as $mdmKelasId => $members) {
            foreach ($members as $member) {
                $sId = (int) ($member['siswa_id'] ?? ($member['siswa']['id'] ?? 0));
                $memberStatus = strtolower((string) ($member['status'] ?? 'aktif'));
                if ($sId > 0 && $memberStatus === 'aktif') {
                    $studentClassroomLookup[$sId] = $mdmKelasId;
                }
            }
        }

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $unitMap[$mdmUnitId] ?? $fallbackUnit;

            if ($mdmId <= 0 || ! $unit) {
                $failed++;
                continue;
            }

            $nis = $this->cleanUniqueCode($item['nis'] ?? null, 30);
            $nisn = $this->cleanUniqueCode($item['nisn'] ?? null, 30, ['0000000000']);

            $student = Student::withTrashed()->where('master_data_id', $mdmId)->first();
            if (! $student && $nis !== null) {
                $student = Student::withTrashed()->where('nis', $nis)->first();
            }
            if (! $student && $nisn !== null) {
                $student = Student::withTrashed()->where('nisn', $nisn)->first();
            }

            $ignoreId = $student?->id;
            if ($nis !== null && Student::withTrashed()->where('nis', $nis)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                $nis = null;
            }
            if ($nisn !== null && Student::withTrashed()->where('nisn', $nisn)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                $nisn = null;
            }

            $gender = strtoupper(trim((string) ($item['jenis_kelamin'] ?? '')));
            $rawStatus = strtolower(trim((string) ($item['status'] ?? 'aktif')));
            $localStatus = match ($rawStatus) {
                'aktif' => 'aktif',
                'lulus' => 'lulus',
                'mutasi', 'pindah' => 'pindah',
                'keluar' => 'keluar',
                default => 'tidak_aktif',
            };

            $mappedClassroom = null;
            if (isset($studentClassroomLookup[$mdmId])) {
                $mappedClassroom = $classroomMap[$studentClassroomLookup[$mdmId]] ?? null;
            }

            $entryYear = null;
            if (! empty($item['angkatan']) && is_numeric($item['angkatan'])) {
                $angkatan = (int) $item['angkatan'];
                $entryYear = AcademicYear::query()
                    ->where('name', 'like', $angkatan . '/%')
                    ->first();
            }

            $data = [
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'classroom_id' => $mappedClassroom?->id ?? $student?->classroom_id,
                'entry_academic_year_id' => $entryYear?->id ?? $student?->entry_academic_year_id,
                'full_name' => Str::limit($this->cleanString($item['nama_lengkap'] ?? null) ?? ('Siswa ' . $mdmId), 150, ''),
                'nis' => $nis,
                'nisn' => $nisn,
                'gender' => in_array($gender, ['L', 'P'], true) ? $gender : null,
                'birth_place' => Str::limit((string) ($item['tempat_lahir'] ?? ''), 100, '') ?: null,
                'birth_date' => $this->parseDate($item['tanggal_lahir'] ?? null),
                'religion' => Str::limit((string) ($item['agama'] ?? ''), 40, '') ?: null,
                'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
                'phone' => Str::limit((string) ($item['no_hp'] ?? ''), 30, '') ?: null,
                'photo_path' => Str::limit((string) ($item['foto_url'] ?? ''), 255, '') ?: ($student?->photo_path),
                'status' => $localStatus,
            ];

            if ($student) {
                if ($student->trashed()) {
                    $student->restore();
                }
                $student->fill($data);
                $student->save();
            } else {
                $student = Student::query()->create($data);
            }

            $orangTuaId = (int) ($item['orang_tua_id'] ?? 0);
            $orangTua = is_array($item['orang_tua'] ?? null)
                ? $item['orang_tua']
                : ($orangTuaMap[$orangTuaId] ?? null);
            if ($orangTua !== null) {
                StudentGuardian::query()->updateOrCreate(
                    ['student_id' => $student->id],
                    [
                        'father_name' => Str::limit((string) ($orangTua['nama_ayah'] ?? ''), 150, '') ?: null,
                        'mother_name' => Str::limit((string) ($orangTua['nama_ibu'] ?? ''), 150, '') ?: null,
                        'guardian_name' => Str::limit((string) ($orangTua['nama_wali'] ?? ''), 150, '') ?: null,
                        'phone' => Str::limit((string) ($orangTua['telepon'] ?? ''), 30, '') ?: null,
                        'address' => Str::limit((string) ($orangTua['alamat'] ?? ''), 255, '') ?: null,
                    ]
                );
            }

            $studentByMdmId[$mdmId] = $student;
            $synced++;
        }

        return ['synced' => $synced, 'failed' => $failed];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     */
    private function syncExtracurriculars(array $items, array $unitMap): int
    {
        $count = 0;

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            if ($mdmId <= 0) {
                continue;
            }

            $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $unitMap[$mdmUnitId] ?? null;
            $name = Str::limit($this->cleanString($item['nama_ekskul'] ?? null) ?? ('Ekskul ' . $mdmId), 120, '');

            $ekskul = Extracurricular::query()->where('master_data_id', $mdmId)->first()
                ?? Extracurricular::query()
                    ->where('education_unit_id', $unit?->id)
                    ->where('name', $name)
                    ->first();

            $data = [
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit?->id,
                'code' => Str::limit((string) ($item['kode_ekskul'] ?? ''), 40, '') ?: null,
                'name' => $name,
                'category' => Str::limit((string) ($item['kategori'] ?? ''), 50, '') ?: null,
                'quota' => isset($item['kuota_default']) ? max(1, (int) $item['kuota_default']) : null,
                'description' => $this->cleanString($item['deskripsi'] ?? null),
                'is_active' => (bool) ($item['is_aktif'] ?? true),
            ];

            if ($ekskul) {
                $ekskul->fill($data);
                $ekskul->save();
            } else {
                Extracurricular::query()->create($data);
            }

            $count++;
        }

        return $count;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $unitMap
     * @return array{synced: int, skipped: int, failed: int}
     */
    private function syncUsers(array $items, array $unitMap): array
    {
        $synced = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($items as $item) {
            if ($this->resolveLocalRoleName($item) === null) {
                $skipped++;
                continue;
            }

            $user = $this->upsertMdmUser($item, $unitMap);
            if ($user) {
                $synced++;
            } else {
                $failed++;
            }
        }

        return ['synced' => $synced, 'skipped' => $skipped, 'failed' => $failed];
    }

    /**
     * Tautkan User hasil sinkronisasi/login MDM dengan data Teacher atau Student terkait.
     *
     * @param  array<string, mixed>  $mdmUser
     */
    private function linkUserProfileRelations(User $user, array $mdmUser, ?int $unitId): void
    {
        $karyawanId = (int) ($mdmUser['karyawan_id'] ?? ($mdmUser['karyawan']['id'] ?? 0));
        if ($karyawanId > 0) {
            $teacher = Teacher::withTrashed()->where('master_data_id', $karyawanId)->first();
            if ($teacher) {
                Teacher::withTrashed()
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $teacher->id)
                    ->update(['user_id' => null]);

                if ($teacher->trashed()) {
                    $teacher->restore();
                }
                $teacher->user_id = $user->id;
                $teacher->save();
            } elseif ($user->hasRole(UserRole::GURU) && $unitId !== null && is_array($mdmUser['karyawan'] ?? null)) {
                $this->syncTeachers([$mdmUser['karyawan']], [], [], []);
                Teacher::query()
                    ->where('master_data_id', $karyawanId)
                    ->update(['user_id' => $user->id]);
            }
        }

        $siswaId = (int) ($mdmUser['siswa_id'] ?? ($mdmUser['siswa']['id'] ?? 0));
        if ($siswaId > 0) {
            $student = Student::withTrashed()->where('master_data_id', $siswaId)->first();
            if ($student) {
                Student::withTrashed()
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $student->id)
                    ->update(['user_id' => null]);

                if ($student->trashed()) {
                    $student->restore();
                }
                $student->user_id = $user->id;
                if ($student->email === null && $user->email !== '' && ! Student::withTrashed()->where('email', $user->email)->where('id', '!=', $student->id)->exists()) {
                    $student->email = $user->email;
                }
                $student->save();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function extractAcademicYearName(array $item): string
    {
        foreach ([$item['nama'] ?? null, $item['kode'] ?? null] as $candidate) {
            if (is_string($candidate) && preg_match('/(\d{4}\/\d{4})/', $candidate, $matches) === 1) {
                return $matches[1];
            }
        }

        return now()->format('Y') . '/' . ((int) now()->format('Y') + 1);
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  list<string>  $placeholders
     */
    private function cleanUniqueCode(mixed $value, int $maxLength, array $placeholders = []): ?string
    {
        $str = $this->cleanString($value);
        if ($str === null || in_array($str, $placeholders, true)) {
            return null;
        }

        return Str::limit($str, $maxLength, '');
    }

    private function normalizeEmail(mixed $value): ?string
    {
        $str = $this->cleanString($value);

        return $str !== null ? Str::limit(strtolower($str), 150, '') : null;
    }

    private function ensureUniqueUsername(string $base, ?int $ignoreUserId = null): string
    {
        $candidate = Str::limit($base, 60, '');
        $suffix = 1;

        while (
            User::query()
                ->where('username', $candidate)
                ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                ->exists()
        ) {
            $suffixStr = '_' . $suffix;
            $candidate = Str::limit($base, 60 - strlen($suffixStr), '') . $suffixStr;
            $suffix++;
        }

        return $candidate;
    }
}
