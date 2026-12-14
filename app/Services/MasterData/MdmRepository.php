<?php

namespace App\Services\MasterData;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\ReportCardTemplate;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MdmRepository
{
    private const CACHE_PREFIX = 'mdm_stateless_v2:';

    private const CACHE_TTL_SECONDS = 600;

    /**
     * In-request cache agar panggilan berulang dalam 1 request HTTP tidak mendeserialisasi ulang.
     *
     * @var array<string, mixed>
     */
    private array $memoryCache = [];

    public function __construct(private readonly MasterDataApiService $apiService) {}

    /**
     * Mode API-First aktif ketika base_url dan token MDM terkonfigurasi.
     * Pada suite test default (phpunit.xml mengosongkan token/base_url), mode lokal SQLite tetap dipakai.
     */
    public function isLiveMode(): bool
    {
        return filled(config('masterdata.base_url')) && filled(config('masterdata.token'));
    }

    public function clearCache(): void
    {
        $this->memoryCache = [];

        $store = $this->cacheStore();
        $store->forget($this->cacheKey('snapshot'));
        $store->forget('mdm_stateless_v1:snapshot');
    }

    /**
     * @return EloquentCollection<int, EducationUnit>
     */
    public function units(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['units']));
    }

    public function findUnit(int $id): ?EducationUnit
    {
        $state = $this->hydratedSnapshot();

        return $state['units'][$id] ?? null;
    }

    /**
     * @return EloquentCollection<int, AcademicYear>
     */
    public function academicYears(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['academic_years']));
    }

    public function findAcademicYear(int $id): ?AcademicYear
    {
        $state = $this->hydratedSnapshot();

        return $state['academic_years'][$id] ?? null;
    }

    public function activeAcademicYear(): ?AcademicYear
    {
        return $this->academicYears()->firstWhere('is_active', true)
            ?? $this->academicYears()->sortByDesc('name')->first();
    }

    /**
     * @return EloquentCollection<int, Semester>
     */
    public function semesters(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['semesters']));
    }

    public function findSemester(int $id): ?Semester
    {
        $state = $this->hydratedSnapshot();

        return $state['semesters'][$id] ?? null;
    }

    public function activeSemester(): ?Semester
    {
        return $this->semesters()->firstWhere('is_active', true)
            ?? $this->semesters()->sortByDesc('id')->first();
    }

    /**
     * @return EloquentCollection<int, Teacher>
     */
    public function teachers(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['teachers']));
    }

    public function findTeacher(int $id): ?Teacher
    {
        $state = $this->hydratedSnapshot();

        return $state['teachers'][$id] ?? null;
    }

    public function findTeacherByUserId(int $userId): ?Teacher
    {
        $state = $this->hydratedSnapshot();

        return $state['teachers_by_user_id'][$userId] ?? null;
    }

    /**
     * @return EloquentCollection<int, Subject>
     */
    public function subjects(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['subjects']));
    }

    public function findSubject(int $id): ?Subject
    {
        $state = $this->hydratedSnapshot();

        return $state['subjects'][$id] ?? null;
    }

    /**
     * @return EloquentCollection<int, Classroom>
     */
    public function classrooms(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['classrooms']));
    }

    public function findClassroom(int $id): ?Classroom
    {
        $state = $this->hydratedSnapshot();

        return $state['classrooms'][$id] ?? null;
    }

    /**
     * @return EloquentCollection<int, TeacherAssignment>
     */
    public function teacherAssignments(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['teacher_assignments']));
    }

    /**
     * @return EloquentCollection<int, ClassSchedule>
     */
    public function schedules(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['schedules']));
    }

    public function findSchedule(int $id): ?ClassSchedule
    {
        $state = $this->hydratedSnapshot();

        return $state['schedules'][$id] ?? null;
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function students(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['students']));
    }

    public function findStudent(int $id): ?Student
    {
        $state = $this->hydratedSnapshot();

        return $state['students'][$id] ?? null;
    }

    public function findStudentByUserId(int $userId): ?Student
    {
        $state = $this->hydratedSnapshot();

        return $state['students_by_user_id'][$userId] ?? null;
    }

    /**
     * @return EloquentCollection<int, Extracurricular>
     */
    public function extracurriculars(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['extracurriculars']));
    }

    public function findExtracurricular(int $id): ?Extracurricular
    {
        $state = $this->hydratedSnapshot();

        return $state['extracurriculars'][$id] ?? null;
    }

    /**
     * @return EloquentCollection<int, User>
     */
    public function users(): EloquentCollection
    {
        $state = $this->hydratedSnapshot();

        return new EloquentCollection(array_values($state['users']));
    }

    public function findUser(int $id): ?User
    {
        $state = $this->hydratedSnapshot();

        return $state['users'][$id] ?? null;
    }

    /**
     * Cari entitas MDM berdasarkan class model (digunakan oleh MdmBelongsTo & MdmPresenceVerifier).
     */
    public function findByModelClass(string $modelClass, mixed $id): mixed
    {
        $intId = is_numeric($id) ? (int) $id : 0;
        if ($intId <= 0) {
            return null;
        }

        return match ($modelClass) {
            EducationUnit::class => $this->findUnit($intId),
            AcademicYear::class => $this->findAcademicYear($intId),
            Semester::class => $this->findSemester($intId),
            Teacher::class => $this->findTeacher($intId),
            Subject::class => $this->findSubject($intId),
            Classroom::class => $this->findClassroom($intId),
            Student::class => $this->findStudent($intId),
            Extracurricular::class => $this->findExtracurricular($intId),
            ClassSchedule::class => $this->findSchedule($intId),
            User::class => $this->findUser($intId),
            default => null,
        };
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<int|string, mixed>
     */
    public function findManyByModelClass(string $modelClass, array $ids): array
    {
        $state = $this->hydratedSnapshot();
        $map = match ($modelClass) {
            EducationUnit::class => $state['units'],
            AcademicYear::class => $state['academic_years'],
            Semester::class => $state['semesters'],
            Teacher::class => $state['teachers'],
            Subject::class => $state['subjects'],
            Classroom::class => $state['classrooms'],
            Student::class => $state['students'],
            Extracurricular::class => $state['extracurriculars'],
            ClassSchedule::class => $state['schedules'],
            User::class => $state['users'],
            default => [],
        };

        $result = [];
        foreach ($ids as $id) {
            $intId = (int) $id;
            if (isset($map[$intId])) {
                $result[$intId] = $map[$intId];
            }
        }

        return $result;
    }

    /**
     * Cek apakah tabel MySQL merupakan entitas MDM yang dikelola via REST API.
     */
    public function isMdmModelClass(string $modelClass): bool
    {
        return in_array($modelClass, [
            EducationUnit::class,
            AcademicYear::class,
            Semester::class,
            Teacher::class,
            Subject::class,
            Classroom::class,
            TeacherAssignment::class,
            ClassSchedule::class,
            Student::class,
            Extracurricular::class,
            User::class,
        ], true);
    }

    public function existsInMdmTable(string $table, string $column, mixed $value): bool
    {
        return $this->countInMdmTable($table, $column, $value) > 0;
    }

    /**
     * Hitung kemunculan nilai di koleksi MDM dengan mendukung excludeId dan kondisi ekstra (Rule::unique / exists).
     *
     * @param  array<string, mixed>  $extra
     */
    public function countInMdmTable(
        string $table,
        string $column,
        mixed $value,
        mixed $excludeId = null,
        ?string $idColumn = null,
        array $extra = []
    ): int {
        $items = match ($table) {
            'education_units' => $this->units(),
            'academic_years' => $this->academicYears(),
            'semesters' => $this->semesters(),
            'teachers' => $this->teachers(),
            'subjects' => $this->subjects(),
            'classrooms' => $this->classrooms(),
            'teacher_assignments' => $this->teacherAssignments(),
            'class_schedules' => $this->schedules(),
            'students' => $this->students(),
            'extracurriculars' => $this->extracurriculars(),
            'users' => $this->users(),
            default => null,
        };

        if ($items === null) {
            return 0;
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return 0;
        }

        $resolvedIdColumn = $idColumn ?: 'id';
        $normalizedTarget = is_string($value) ? mb_strtolower(trim($value)) : $value;

        return $items->filter(function ($item) use ($column, $value, $normalizedTarget, $excludeId, $resolvedIdColumn, $extra): bool {
            if ($excludeId !== null && $excludeId !== 'NULL') {
                $itemId = data_get($item, $resolvedIdColumn);
                if ($itemId !== null && (string) $itemId === (string) $excludeId) {
                    return false;
                }
            }

            $itemVal = data_get($item, $column);
            if ($itemVal === null || (is_string($itemVal) && trim($itemVal) === '')) {
                return false;
            }

            $matchesValue = is_string($value) && is_string($itemVal)
                ? mb_strtolower(trim($itemVal)) === $normalizedTarget
                : $itemVal == $value;

            if (! $matchesValue) {
                return false;
            }

            foreach ($extra as $extraCol => $extraVal) {
                $colVal = data_get($item, (string) $extraCol);
                if ($extraVal === 'NULL' || $extraVal === null) {
                    if ($colVal !== null) {
                        return false;
                    }
                } elseif ($extraVal === 'NOT_NULL') {
                    if ($colVal === null) {
                        return false;
                    }
                } elseif (is_string($extraVal) && str_starts_with($extraVal, '!')) {
                    $negated = substr($extraVal, 1);
                    if ((string) $colVal === $negated) {
                        return false;
                    }
                } elseif ($colVal != $extraVal) {
                    return false;
                }
            }

            return true;
        })->count();
    }

    /**
     * Hydrate model User transient langsung dari payload /auth/login atau session tanpa menyentuh MySQL.
     *
     * @param  array<string, mixed>  $mdmUser
     */
    public function hydrateUserFromPayload(array $mdmUser): ?User
    {
        $mdmId = (int) ($mdmUser['id'] ?? 0);
        if ($mdmId <= 0) {
            return null;
        }

        $localRoleName = $this->resolveLocalRoleName($mdmUser);
        if ($localRoleName === null) {
            return null;
        }

        $role = $this->resolveRoleModel($localRoleName);
        if (! $role) {
            return null;
        }

        $state = $this->hydratedSnapshot();
        if (isset($state['users'][$mdmId])) {
            /** @var User $cachedUser */
            $cachedUser = clone $state['users'][$mdmId];
            $cachedUser->setRelation('role', $role);
            $cachedUser->role_id = $role->id;

            return $cachedUser;
        }

        $unitId = null;
        $unitModel = null;
        if ($localRoleName !== UserRole::ADMIN_YAYASAN->value) {
            $mdmUnitId = (int) ($mdmUser['unit_id'] ?? ($mdmUser['unit']['id'] ?? 0));
            if ($mdmUnitId > 0) {
                $unitModel = $state['units'][$mdmUnitId] ?? (is_array($mdmUser['unit'] ?? null) ? $this->buildUnitModel($mdmUser['unit']) : null);
                $unitId = $unitModel?->id;
            }
        }

        $email = $this->normalizeEmail($mdmUser['email'] ?? null)
            ?? sprintf('mdm.user.%d@putraharapan.my.id', $mdmId);
        $rawUsername = $this->cleanString($mdmUser['username'] ?? null)
            ?? Str::before($email, '@');

        $user = $this->makeTransientModel(User::class, [
            'id' => $mdmId,
            'master_data_id' => $mdmId,
            'name' => $this->cleanString($mdmUser['name'] ?? null) ?? $rawUsername,
            'username' => Str::limit(preg_replace('/[^a-zA-Z0-9._-]/', '_', $rawUsername) ?: 'user', 60, ''),
            'email' => $email,
            'role_id' => $role->id,
            'education_unit_id' => $unitId,
            'is_active' => (bool) ($mdmUser['is_aktif'] ?? true),
            'last_synced_at' => now(),
        ]);

        $user->setRelation('role', $role);
        if ($unitModel) {
            $user->setRelation('educationUnit', $unitModel);
        }

        $karyawanId = (int) ($mdmUser['karyawan_id'] ?? ($mdmUser['karyawan']['id'] ?? 0));
        if ($karyawanId > 0 && isset($state['teachers'][$karyawanId])) {
            $teacher = clone $state['teachers'][$karyawanId];
            $teacher->user_id = $mdmId;
            $user->setRelation('teacher', $teacher);
        }

        $siswaId = (int) ($mdmUser['siswa_id'] ?? ($mdmUser['siswa']['id'] ?? 0));
        if ($siswaId > 0 && isset($state['students'][$siswaId])) {
            $student = clone $state['students'][$siswaId];
            $student->user_id = $mdmId;
            $user->setRelation('student', $student);
        }

        return $user;
    }

    /**
     * Hitung ringkasan jumlah data langsung dari MDM REST API (untuk halaman Integrasi & Dashboard).
     *
     * @return array<string, int>
     */
    public function summaryCounts(): array
    {
        $state = $this->hydratedSnapshot();

        return [
            'units' => count($state['units']),
            'academic_years' => count($state['academic_years']),
            'semesters' => count($state['semesters']),
            'teachers' => count($state['teachers']),
            'subjects' => count($state['subjects']),
            'classrooms' => count($state['classrooms']),
            'teacher_assignments' => count($state['teacher_assignments']),
            'schedules' => count($state['schedules']),
            'students' => count($state['students']),
            'extracurriculars' => count($state['extracurriculars']),
            'users' => count($state['users']),
        ];
    }

    /**
     * Refresh semua endpoint MDM secara live ke cache file tanpa menyentuh tabel MDM MySQL.
     *
     * @return array<string, mixed>
     */
    public function refreshLiveCache(?int $initiatedBy = null): array
    {
        $this->clearCache();
        $checkedAt = now()->toIso8601String();

        $probe = $this->apiService->get('/units', ['per_page' => 1]);
        if (! ($probe['ok'] ?? false)) {
            $failure = [
                'ok' => false,
                'endpoint' => $probe['endpoint'] ?? '/units',
                'http_status' => $probe['http_status'] ?? null,
                'error_type' => $probe['error_type'] ?? 'connection_error',
                'message' => 'Gagal menyegarkan data MDM API: ' . ($probe['message'] ?? 'Koneksi bermasalah.'),
                'item_count' => 0,
                'synced_count' => 0,
                'failed_count' => 1,
                'checked_at' => $checkedAt,
                'breakdown' => [],
            ];
            $this->apiService->recordAudit($failure, 'Refresh Cache API-First MDM', $initiatedBy);

            return $failure;
        }

        $counts = $this->summaryCounts();
        $total = array_sum($counts);

        $result = [
            'ok' => true,
            'endpoint' => '/api/v1/*',
            'http_status' => 200,
            'error_type' => null,
            'message' => sprintf(
                'Data MDM API aktif disegarkan (%d unit, %d semester, %d guru, %d kelas, %d mapel, %d jadwal, %d siswa, %d ekskul, %d akun pengguna).',
                $counts['units'],
                $counts['semesters'],
                $counts['teachers'],
                $counts['classrooms'],
                $counts['subjects'],
                $counts['schedules'],
                $counts['students'],
                $counts['extracurriculars'],
                $counts['users']
            ),
            'item_count' => $total,
            'synced_count' => $total,
            'failed_count' => 0,
            'checked_at' => $checkedAt,
            'breakdown' => $counts,
        ];

        $this->apiService->recordAudit($result, 'Refresh Cache API-First MDM', $initiatedBy);

        return $result;
    }

    /**
     * Bangun seluruh snapshot model MDM terhidrasi di memori + cache file (0 query ke tabel MDM MySQL).
     *
     * @return array{
     *     units: array<int, EducationUnit>,
     *     academic_years: array<int, AcademicYear>,
     *     semesters: array<int, Semester>,
     *     teachers: array<int, Teacher>,
     *     teachers_by_user_id: array<int, Teacher>,
     *     subjects: array<int, Subject>,
     *     classrooms: array<int, Classroom>,
     *     teacher_assignments: list<TeacherAssignment>,
     *     schedules: array<int, ClassSchedule>,
     *     students: array<int, Student>,
     *     students_by_user_id: array<int, Student>,
     *     extracurriculars: array<int, Extracurricular>,
     *     users: array<int, User>
     * }
     */
    private function hydratedSnapshot(): array
    {
        if (isset($this->memoryCache['snapshot'])) {
            return $this->memoryCache['snapshot'];
        }

        $raw = $this->rememberFile('snapshot', function (): array {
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

            $payloads = [];
            $allOk = true;
            foreach ($endpoints as $key => $endpoint) {
                $res = $this->apiService->fetchAllPages($endpoint);
                if (! ($res['ok'] ?? false)) {
                    $allOk = false;
                }
                $payloads[$key] = ($res['ok'] ?? false) ? $res['items'] : [];
            }

            $payloads['classroom_members'] = $this->fetchActiveClassroomMembersPooled(
                $payloads['kelas'],
                $payloads['tahun_ajaran']
            );
            $payloads['_complete'] = $allOk;

            return $payloads;
        });

        $units = $this->hydrateUnits($raw['units']);
        [$academicYears, $semesters] = $this->hydrateAcademicYearsAndSemesters($raw['tahun_ajaran']);
        $yearMapShallow = [];
        foreach ($academicYears as $yId => $y) {
            $yc = clone $y;
            $yc->unsetRelation('semesters');
            $yearMapShallow[$yId] = $yc;
        }

        $teachers = $this->hydrateTeachers($raw['guru'], $raw['karyawan'], $raw['kelas'], $units);
        $subjects = $this->hydrateSubjects($raw['mata_pelajaran'], $units);
        $classrooms = $this->hydrateClassrooms($raw['kelas'], $units, $yearMapShallow, $semesters, $teachers);
        $assignments = $this->hydrateTeacherAssignments($raw['guru_mapel'], $teachers, $classrooms, $subjects);
        $schedules = $this->hydrateSchedules($raw['jadwal_pelajaran'], $units, $yearMapShallow, $semesters, $classrooms, $subjects, $teachers);
        $students = $this->hydrateStudents($raw['siswa'], $units, $yearMapShallow, $classrooms, $raw['classroom_members'], $raw['orang_tua']);
        $extracurriculars = $this->hydrateExtracurriculars($raw['ekstrakurikuler'], $units);

        $this->attachReverseRelations($units, $academicYears, $semesters, $teachers, $subjects, $classrooms, $assignments, $students, $extracurriculars);

        [$users, $teachersByUserId, $studentsByUserId] = $this->hydrateUsers(
            $raw['users'],
            $units,
            $teachers,
            $students
        );

        $snapshot = [
            'units' => $units,
            'academic_years' => $academicYears,
            'semesters' => $semesters,
            'teachers' => $teachers,
            'teachers_by_user_id' => $teachersByUserId,
            'subjects' => $subjects,
            'classrooms' => $classrooms,
            'teacher_assignments' => $assignments,
            'schedules' => $schedules,
            'students' => $students,
            'students_by_user_id' => $studentsByUserId,
            'extracurriculars' => $extracurriculars,
            'users' => $users,
        ];

        $this->memoryCache['snapshot'] = $snapshot;

        return $snapshot;
    }

    /**
     * Ambil anggota rombel (/kelas/{id}/siswa) secara paralel via Http::pool() untuk kelas aktif agar sangat cepat.
     *
     * @param  list<array<string, mixed>>  $kelasItems
     * @param  list<array<string, mixed>>  $tahunAjaranItems
     * @return array<int, list<array<string, mixed>>>
     */
    private function fetchActiveClassroomMembersPooled(array $kelasItems, array $tahunAjaranItems): array
    {
        if ($kelasItems === [] || ! $this->isLiveMode()) {
            return [];
        }

        $activeYearIds = collect($tahunAjaranItems)
            ->filter(fn (array $ta): bool => (bool) ($ta['is_aktif'] ?? false))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $latestTaId = collect($tahunAjaranItems)->max('id');
        $targetTaIds = $activeYearIds !== []
            ? $activeYearIds
            : ($latestTaId ? [(int) $latestTaId] : []);

        $targetKelasIds = [];
        foreach ($kelasItems as $kelas) {
            $id = (int) ($kelas['id'] ?? 0);
            $taId = (int) ($kelas['tahun_ajaran_id'] ?? 0);
            if ($id > 0 && ($targetTaIds === [] || in_array($taId, $targetTaIds, true))) {
                $targetKelasIds[] = $id;
            }
        }

        if ($targetKelasIds === []) {
            return [];
        }

        $baseUrl = rtrim((string) config('masterdata.base_url'), '/');
        $token = (string) config('masterdata.token');
        $timeout = (int) config('masterdata.timeout', 30);

        $membersByClass = [];

        foreach (array_chunk($targetKelasIds, 25) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $baseUrl, $token, $timeout): array {
                    $calls = [];
                    foreach ($chunk as $kelasId) {
                        $calls[] = $pool->as((string) $kelasId)
                            ->withToken($token)
                            ->acceptJson()
                            ->timeout($timeout)
                            ->get($baseUrl . "/kelas/{$kelasId}/siswa", ['per_page' => 100]);
                    }

                    return $calls;
                });

                foreach ($chunk as $kelasId) {
                    $res = $responses[(string) $kelasId] ?? null;
                    if (! $res || $res instanceof Throwable || ! $res->successful()) {
                        continue;
                    }
                    $json = $res->json();
                    $items = is_array($json['data'] ?? null)
                        ? $json['data']
                        : (is_array($json) && array_is_list($json) ? $json : []);
                    if ($items !== []) {
                        $membersByClass[$kelasId] = $items;
                    }
                }
            } catch (Throwable) {
                // Abaikan kegagalan pool sementara; fallback ke data /siswa tanpa pemetaan kelas tambahan
            }
        }

        return $membersByClass;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<int, EducationUnit>
     */
    private function hydrateUnits(array $items): array
    {
        $units = [];
        foreach ($items as $item) {
            $model = $this->buildUnitModel($item);
            if ($model && $model->id > 0) {
                $units[(int) $model->id] = $model;
            }
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function buildUnitModel(array $item): ?EducationUnit
    {
        $mdmId = (int) ($item['id'] ?? 0);
        if ($mdmId <= 0) {
            return null;
        }

        $rawCode = strtoupper(trim((string) ($item['kode_unit'] ?? '')));
        $rawLevel = strtoupper(trim((string) ($item['jenjang'] ?? $rawCode)));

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

        $code = Str::limit($rawCode !== '' ? $rawCode : strtoupper($localLevel), 20, '');
        $name = Str::limit($this->cleanString($item['nama_unit'] ?? null) ?? $code, 120, '');

        return $this->makeTransientModel(EducationUnit::class, [
            'id' => $mdmId,
            'master_data_id' => $mdmId,
            'code' => $code,
            'name' => $name,
            'level' => $localLevel,
            'has_risk_analysis' => EducationUnit::levelSupportsRiskAnalysis($localLevel),
            'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
            'phone' => Str::limit((string) ($item['telepon'] ?? ''), 30, '') ?: null,
            'is_active' => (bool) ($item['is_aktif'] ?? true),
            'principal_name' => $this->cleanString($item['kepala_sekolah'] ?? null),
            'mdm_raw_level' => $rawLevel !== '' ? $rawLevel : strtoupper($localLevel),
            'mdm_email' => $this->normalizeEmail($item['email'] ?? null),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{0: array<int, AcademicYear>, 1: array<int, Semester>}
     */
    private function hydrateAcademicYearsAndSemesters(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $yearName = $this->extractAcademicYearName($item);
            $grouped[$yearName][] = $item;
        }

        $academicYears = [];
        $semesters = [];

        foreach ($grouped as $yearName => $rows) {
            $yearId = (int) substr($yearName, 0, 4);
            if ($yearId <= 0) {
                $yearId = (int) ($rows[0]['id'] ?? 2026);
            }

            $minStart = collect($rows)->pluck('tanggal_mulai')->filter()->min();
            $maxEnd = collect($rows)->pluck('tanggal_selesai')->filter()->max();
            $isYearActive = collect($rows)->contains(fn (array $r): bool => (bool) ($r['is_aktif'] ?? false));

            $academicYear = $this->makeTransientModel(AcademicYear::class, [
                'id' => $yearId,
                'master_data_id' => $yearId,
                'education_unit_id' => null,
                'name' => Str::limit($yearName, 20, ''),
                'start_date' => $this->parseDate($minStart),
                'end_date' => $this->parseDate($maxEnd),
                'is_active' => $isYearActive,
            ]);

            $shallowYear = clone $academicYear;
            $yearSemesters = [];

            foreach ($rows as $row) {
                $semId = (int) ($row['id'] ?? 0);
                if ($semId <= 0) {
                    continue;
                }

                $type = strtolower(trim((string) ($row['semester'] ?? 'ganjil')));
                $type = in_array($type, ['ganjil', 'genap'], true) ? $type : 'ganjil';

                $semester = $this->makeTransientModel(Semester::class, [
                    'id' => $semId,
                    'master_data_id' => $semId,
                    'academic_year_id' => $yearId,
                    'type' => $type,
                    'name' => Str::limit(
                        $this->cleanString($row['nama'] ?? null) ?? ($type === 'ganjil' ? 'Semester Ganjil' : 'Semester Genap'),
                        60,
                        ''
                    ),
                    'start_date' => $this->parseDate($row['tanggal_mulai'] ?? null),
                    'end_date' => $this->parseDate($row['tanggal_selesai'] ?? null),
                    'is_active' => (bool) ($row['is_aktif'] ?? false),
                    'mdm_kode' => $this->cleanString($row['kode'] ?? null),
                    'mdm_nama' => $this->cleanString($row['nama'] ?? null),
                ]);

                // Attach shallow semester without back-reference to AcademicYear to avoid JSON recursion cycle
                $yearSemesters[] = clone $semester;

                $semester->setRelation('academicYear', $shallowYear);
                $semesters[$semId] = $semester;
            }

            $academicYear->setRelation('semesters', new EloquentCollection($yearSemesters));
            $academicYears[$yearId] = $academicYear;
        }

        krsort($academicYears);
        ksort($semesters);

        return [$academicYears, $semesters];
    }

    /**
     * @param  list<array<string, mixed>>  $guruItems
     * @param  list<array<string, mixed>>  $karyawanItems
     * @param  list<array<string, mixed>>  $kelasItems
     * @param  array<int, EducationUnit>  $units
     * @return array<int, Teacher>
     */
    private function hydrateTeachers(array $guruItems, array $karyawanItems, array $kelasItems, array $units): array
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

        $fallbackUnit = collect($units)->first();
        $teachers = [];

        foreach ($merged as $mdmId => $item) {
            $unitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $units[$unitId] ?? $fallbackUnit;
            if (! $unit) {
                continue;
            }

            $gender = strtoupper(trim((string) ($item['jenis_kelamin'] ?? '')));
            $teacher = $this->makeTransientModel(Teacher::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'user_id' => null,
                'education_unit_id' => $unit->id,
                'full_name' => Str::limit($this->cleanString($item['nama'] ?? null) ?? ('Guru ' . $mdmId), 150, ''),
                'nip' => $this->cleanUniqueCode($item['nip'] ?? null, 40),
                'nuptk' => $this->cleanUniqueCode($item['nuptk'] ?? null, 40),
                'gender' => in_array($gender, ['L', 'P'], true) ? $gender : null,
                'birth_place' => Str::limit((string) ($item['tempat_lahir'] ?? ''), 100, '') ?: null,
                'birth_date' => $this->parseDate($item['tanggal_lahir'] ?? null),
                'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
                'phone' => Str::limit((string) ($item['telepon'] ?? ''), 30, '') ?: null,
                'email' => $this->normalizeEmail($item['email'] ?? null),
                'is_active' => (bool) ($item['is_aktif'] ?? true),
                'mdm_nik' => $this->cleanString($item['nik'] ?? null),
                'mdm_role' => $this->cleanString($item['role'] ?? null) ?? 'guru',
                'mdm_roles' => is_array($item['roles'] ?? null) ? $item['roles'] : ['guru'],
                'mdm_status_kepegawaian' => $this->cleanString($item['status_kepegawaian'] ?? null) ?? 'tetap',
                'mdm_tanggal_masuk' => $this->parseDate($item['tanggal_masuk'] ?? null),
                'mdm_pendidikan_terakhir' => $this->cleanString($item['pendidikan_terakhir'] ?? null),
            ]);

            $teacher->setRelation('educationUnit', $unit);
            $teachers[$mdmId] = $teacher;
        }

        return $teachers;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @return array<int, Subject>
     */
    private function hydrateSubjects(array $items, array $units): array
    {
        $fallbackUnit = collect($units)->first();
        $subjects = [];

        $localKkms = [];
        if (Schema::hasTable('subject_kkms')) {
            $localKkms = SubjectKkm::query()
                ->orderByDesc('academic_year_id')
                ->get(['subject_id', 'kkm'])
                ->unique('subject_id')
                ->pluck('kkm', 'subject_id')
                ->all();
        }

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $unitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $units[$unitId] ?? $fallbackUnit;
            if ($mdmId <= 0 || ! $unit) {
                continue;
            }

            $code = Str::limit($this->cleanString($item['kode_mapel'] ?? null) ?? ('MAPEL-' . $mdmId), 30, '');
            $name = Str::limit($this->cleanString($item['nama_mapel'] ?? null) ?? $code, 120, '');

            $subject = $this->makeTransientModel(Subject::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'code' => $code,
                'name' => $name,
                'subject_group' => Str::limit((string) ($item['kelompok'] ?? ''), 60, '') ?: null,
                'default_kkm' => isset($localKkms[$mdmId]) ? (float) $localKkms[$mdmId] : 75.00,
                'is_active' => true,
                'mdm_kelompok' => $this->cleanString($item['kelompok'] ?? null) ?? 'wajib',
                'mdm_beban_jam' => max(1, (int) ($item['beban_jam'] ?? 2)),
                'mdm_keterangan' => $this->cleanString($item['keterangan'] ?? null),
            ]);

            $subject->setRelation('educationUnit', $unit);
            $subjects[$mdmId] = $subject;
        }

        return $subjects;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @param  array<int, AcademicYear>  $academicYears
     * @param  array<int, Semester>  $semesters
     * @param  array<int, Teacher>  $teachers
     * @return array<int, Classroom>
     */
    private function hydrateClassrooms(
        array $items,
        array $units,
        array $academicYears,
        array $semesters,
        array $teachers
    ): array {
        $fallbackUnit = collect($units)->first();
        $fallbackYear = collect($academicYears)->firstWhere('is_active', true) ?? collect($academicYears)->first();
        $classrooms = [];

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $unitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $units[$unitId] ?? $fallbackUnit;
            if ($mdmId <= 0 || ! $unit) {
                continue;
            }

            $semId = (int) ($item['tahun_ajaran_id'] ?? ($item['tahun_ajaran']['id'] ?? 0));
            $semester = $semesters[$semId] ?? null;
            $academicYear = $semester
                ? ($academicYears[(int) $semester->academic_year_id] ?? $fallbackYear)
                : $fallbackYear;
            $yearName = $academicYear?->name ?? $this->extractAcademicYearName($item['tahun_ajaran'] ?? []);

            $rawName = $this->cleanString($item['nama_kelas'] ?? null)
                ?? $this->cleanString($item['kode_kelas'] ?? null)
                ?? ('Kelas ' . $mdmId);

            $waliId = (int) ($item['wali_kelas_id'] ?? 0);
            $homeroomTeacher = $waliId > 0 && isset($teachers[$waliId])
                ? $this->shallowTeacher($teachers[$waliId])
                : null;

            $classroom = $this->makeTransientModel(Classroom::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit->id,
                'name' => Str::limit($rawName, 60, ''),
                'grade_level' => isset($item['tingkat']) ? Str::limit((string) $item['tingkat'], 30, '') : null,
                'academic_year_id' => $academicYear?->id,
                'academic_year' => Str::limit($yearName, 20, ''),
                'homeroom_teacher_id' => $homeroomTeacher?->id,
                'semester_id' => $semester?->id,
                'is_active' => $semester ? (bool) $semester->is_active : true,
                'mdm_kode_kelas' => $this->cleanString($item['kode_kelas'] ?? null),
                'mdm_kapasitas' => max(1, (int) ($item['kapasitas'] ?? 30)),
                'mdm_tahun_ajaran_id' => $semId > 0 ? $semId : $semester?->id,
                'mdm_tingkat' => is_numeric($item['tingkat'] ?? null) ? (int) $item['tingkat'] : 1,
            ]);

            $classroom->setRelation('educationUnit', $unit);
            if ($academicYear) {
                $classroom->setRelation('academicYearRelation', $academicYear);
            }
            if ($homeroomTeacher) {
                $classroom->setRelation('homeroomTeacher', $homeroomTeacher);
            }

            $classrooms[$mdmId] = $classroom;
        }

        return $classrooms;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, Teacher>  $teachers
     * @param  array<int, Classroom>  $classrooms
     * @param  array<int, Subject>  $subjects
     * @return list<TeacherAssignment>
     */
    private function hydrateTeacherAssignments(
        array $items,
        array $teachers,
        array $classrooms,
        array $subjects
    ): array {
        $assignments = [];

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $teacher = $teachers[(int) ($item['guru_id'] ?? 0)] ?? null;
            $classroom = $classrooms[(int) ($item['kelas_id'] ?? 0)] ?? null;
            $subject = $subjects[(int) ($item['mata_pelajaran_id'] ?? 0)] ?? null;

            if (! $teacher || ! $classroom || ! $subject) {
                continue;
            }

            $assignment = $this->makeTransientModel(TeacherAssignment::class, [
                'id' => $mdmId > 0 ? $mdmId : (count($assignments) + 1),
                'master_data_id' => $mdmId > 0 ? $mdmId : null,
                'teacher_id' => $teacher->id,
                'classroom_id' => $classroom->id,
                'subject_id' => $subject->id,
                'is_homeroom' => (int) $classroom->homeroom_teacher_id === (int) $teacher->id,
            ]);

            $assignment->setRelation('teacher', $this->shallowTeacher($teacher));
            $assignment->setRelation('classroom', $classroom);
            $assignment->setRelation('subject', $subject);
            $assignments[] = $assignment;
        }

        return $assignments;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @param  array<int, AcademicYear>  $academicYears
     * @param  array<int, Semester>  $semesters
     * @param  array<int, Classroom>  $classrooms
     * @param  array<int, Subject>  $subjects
     * @param  array<int, Teacher>  $teachers
     * @return array<int, ClassSchedule>
     */
    private function hydrateSchedules(
        array $items,
        array $units,
        array $academicYears,
        array $semesters,
        array $classrooms,
        array $subjects,
        array $teachers
    ): array {
        $dayMap = [
            'senin' => 1,
            'selasa' => 2,
            'rabu' => 3,
            'kamis' => 4,
            'jumat' => 5,
            'sabtu' => 6,
        ];

        $schedules = [];
        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $classroom = $classrooms[(int) ($item['kelas_id'] ?? 0)] ?? null;
            $subject = $subjects[(int) ($item['mata_pelajaran_id'] ?? 0)] ?? null;

            if ($mdmId <= 0 || ! $classroom || ! $subject) {
                continue;
            }

            $teacher = $teachers[(int) ($item['guru_id'] ?? 0)] ?? null;
            $semester = $semesters[(int) ($item['tahun_ajaran_id'] ?? 0)] ?? null;
            $academicYearId = $semester?->academic_year_id ?? $classroom->academic_year_id;
            $academicYear = $academicYearId ? ($academicYears[(int) $academicYearId] ?? null) : null;
            $unit = $units[(int) $classroom->education_unit_id] ?? null;

            $hariStr = strtolower(trim((string) ($item['hari'] ?? 'senin')));
            $dayOfWeek = $dayMap[$hariStr] ?? 1;

            $startRaw = trim((string) ($item['jam_mulai'] ?? '07:00'));
            $endRaw = trim((string) ($item['jam_selesai'] ?? '08:00'));
            $startTime = strlen($startRaw) === 5 ? $startRaw . ':00' : Str::limit($startRaw, 8, '');
            $endTime = strlen($endRaw) === 5 ? $endRaw . ':00' : Str::limit($endRaw, 8, '');

            $roomName = is_array($item['ruang'] ?? null)
                ? $this->cleanString($item['ruang']['nama_ruang'] ?? null)
                : $this->cleanString($item['ruang'] ?? null);

            $schedule = $this->makeTransientModel(ClassSchedule::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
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
            ]);

            if ($unit) {
                $schedule->setRelation('educationUnit', $unit);
            }
            if ($academicYear) {
                $schedule->setRelation('academicYear', $academicYear);
            }
            if ($semester) {
                $semShallow = clone $semester;
                $semShallow->unsetRelation('academicYear');
                $schedule->setRelation('semester', $semShallow);
            }
            $schedule->setRelation('classroom', $classroom);
            $schedule->setRelation('subject', $subject);
            if ($teacher) {
                $schedule->setRelation('teacher', $this->shallowTeacher($teacher));
            }

            $schedules[$mdmId] = $schedule;
        }

        return $schedules;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @param  array<int, AcademicYear>  $academicYears
     * @param  array<int, Classroom>  $classrooms
     * @param  array<int, list<array<string, mixed>>>  $classroomMembersByClass
     * @param  list<array<string, mixed>>  $orangTuaItems
     * @return array<int, Student>
     */
    private function hydrateStudents(
        array $items,
        array $units,
        array $academicYears,
        array $classrooms,
        array $classroomMembersByClass,
        array $orangTuaItems
    ): array {
        $fallbackUnit = collect($units)->first();

        $orangTuaMap = [];
        foreach ($orangTuaItems as $ot) {
            $otId = (int) ($ot['id'] ?? 0);
            if ($otId > 0) {
                $orangTuaMap[$otId] = $ot;
            }
        }

        $studentClassroomLookup = [];
        foreach ($classroomMembersByClass as $kelasId => $members) {
            foreach ($members as $member) {
                $sId = (int) ($member['siswa_id'] ?? ($member['siswa']['id'] ?? 0));
                $memberStatus = strtolower((string) ($member['status'] ?? 'aktif'));
                if ($sId > 0 && $memberStatus === 'aktif') {
                    $studentClassroomLookup[$sId] = (int) $kelasId;
                }
            }
        }

        $students = [];
        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            $unitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $units[$unitId] ?? $fallbackUnit;
            if ($mdmId <= 0 || ! $unit) {
                continue;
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

            $mappedClassroomId = $studentClassroomLookup[$mdmId] ?? null;
            $classroom = $mappedClassroomId ? ($classrooms[$mappedClassroomId] ?? null) : null;

            $entryYear = null;
            if (! empty($item['angkatan']) && is_numeric($item['angkatan'])) {
                $entryYear = $academicYears[(int) $item['angkatan']] ?? null;
            }

            $nis = $this->cleanUniqueCode($item['nis'] ?? null, 30);
            $nisn = $this->cleanUniqueCode($item['nisn'] ?? null, 30, ['0000000000']);

            $student = $this->makeTransientModel(Student::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'user_id' => null,
                'education_unit_id' => $unit->id,
                'classroom_id' => $classroom?->id,
                'entry_academic_year_id' => $entryYear?->id,
                'full_name' => Str::limit($this->cleanString($item['nama_lengkap'] ?? null) ?? ('Siswa ' . $mdmId), 150, ''),
                'nis' => $nis,
                'nisn' => $nisn,
                'gender' => in_array($gender, ['L', 'P'], true) ? $gender : null,
                'birth_place' => Str::limit((string) ($item['tempat_lahir'] ?? ''), 100, '') ?: null,
                'birth_date' => $this->parseDate($item['tanggal_lahir'] ?? null),
                'religion' => Str::limit((string) ($item['agama'] ?? ''), 40, '') ?: null,
                'address' => Str::limit((string) ($item['alamat'] ?? ''), 255, '') ?: null,
                'phone' => Str::limit((string) ($item['no_hp'] ?? ''), 30, '') ?: null,
                'email' => $this->normalizeEmail($item['email'] ?? null),
                'photo_path' => Str::limit((string) ($item['foto_url'] ?? ''), 255, '') ?: null,
                'status' => $localStatus,
                'enrolled_at' => $entryYear?->start_date?->toDateString() ?? null,
                'left_at' => null,
                'mdm_nik' => $this->cleanString($item['nik'] ?? null),
                'mdm_nama_panggilan' => $this->cleanString($item['nama_panggilan'] ?? null),
                'mdm_orang_tua_id' => ($orangTuaId = (int) ($item['orang_tua_id'] ?? 0)) > 0 ? $orangTuaId : null,
                'mdm_angkatan' => is_numeric($item['angkatan'] ?? null) ? (int) $item['angkatan'] : (int) now()->format('Y'),
                'mdm_raw_status' => $rawStatus !== '' ? $rawStatus : 'aktif',
                'mdm_raw_nisn' => $this->cleanString($item['nisn'] ?? null),
            ]);

            $student->setRelation('educationUnit', $unit);
            if ($classroom) {
                $student->setRelation('classroom', $classroom);
            }
            if ($entryYear) {
                $student->setRelation('entryAcademicYear', $entryYear);
            }

            $orangTuaId = (int) ($item['orang_tua_id'] ?? 0);
            $orangTua = is_array($item['orang_tua'] ?? null)
                ? $item['orang_tua']
                : ($orangTuaMap[$orangTuaId] ?? null);

            if ($orangTua !== null) {
                $guardian = $this->makeTransientModel(StudentGuardian::class, [
                    'student_id' => $mdmId,
                    'father_name' => Str::limit((string) ($orangTua['nama_ayah'] ?? ''), 150, '') ?: null,
                    'mother_name' => Str::limit((string) ($orangTua['nama_ibu'] ?? ''), 150, '') ?: null,
                    'guardian_name' => Str::limit((string) ($orangTua['nama_wali'] ?? ''), 150, '') ?: null,
                    'phone' => Str::limit((string) ($orangTua['telepon'] ?? ''), 30, '') ?: null,
                    'address' => Str::limit((string) ($orangTua['alamat'] ?? ''), 255, '') ?: null,
                ]);
                $student->setRelation('guardian', $guardian);
            } else {
                $student->setRelation('guardian', null);
            }

            $students[$mdmId] = $student;
        }

        return $students;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @return array<int, Extracurricular>
     */
    private function hydrateExtracurriculars(array $items, array $units): array
    {
        $ekskuls = [];

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            if ($mdmId <= 0) {
                continue;
            }

            $unitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
            $unit = $units[$unitId] ?? null;

            $ekskul = $this->makeTransientModel(Extracurricular::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'education_unit_id' => $unit?->id,
                'code' => Str::limit((string) ($item['kode_ekskul'] ?? ''), 40, '') ?: null,
                'name' => Str::limit($this->cleanString($item['nama_ekskul'] ?? null) ?? ('Ekskul ' . $mdmId), 120, ''),
                'category' => Str::limit((string) ($item['kategori'] ?? ''), 50, '') ?: null,
                'coach_name' => $this->cleanString($item['pembina'] ?? null),
                'quota' => isset($item['kuota_default']) ? max(1, (int) $item['kuota_default']) : null,
                'description' => $this->cleanString($item['deskripsi'] ?? null),
                'is_active' => (bool) ($item['is_aktif'] ?? true),
            ]);

            if ($unit) {
                $ekskul->setRelation('educationUnit', $unit);
            }

            $ekskuls[$mdmId] = $ekskul;
        }

        return $ekskuls;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, EducationUnit>  $units
     * @param  array<int, Teacher>  $teachers
     * @param  array<int, Student>  $students
     * @return array{0: array<int, User>, 1: array<int, Teacher>, 2: array<int, Student>}
     */
    private function hydrateUsers(array $items, array $units, array $teachers, array $students): array
    {
        $users = [];
        $teachersByUserId = [];
        $studentsByUserId = [];

        foreach ($items as $item) {
            $mdmId = (int) ($item['id'] ?? 0);
            if ($mdmId <= 0) {
                continue;
            }

            $localRoleName = $this->resolveLocalRoleName($item);
            if ($localRoleName === null) {
                continue;
            }

            $role = $this->resolveRoleModel($localRoleName);
            if (! $role) {
                continue;
            }

            $unitId = null;
            $unitModel = null;
            if ($localRoleName !== UserRole::ADMIN_YAYASAN->value) {
                $mdmUnitId = (int) ($item['unit_id'] ?? ($item['unit']['id'] ?? 0));
                $unitModel = $units[$mdmUnitId] ?? null;
                $unitId = $unitModel?->id;
            }

            $email = $this->normalizeEmail($item['email'] ?? null)
                ?? sprintf('mdm.user.%d@putraharapan.my.id', $mdmId);
            $rawUsername = $this->cleanString($item['username'] ?? null)
                ?? Str::before($email, '@');

            $user = $this->makeTransientModel(User::class, [
                'id' => $mdmId,
                'master_data_id' => $mdmId,
                'name' => $this->cleanString($item['name'] ?? null) ?? $rawUsername,
                'username' => Str::limit(preg_replace('/[^a-zA-Z0-9._-]/', '_', $rawUsername) ?: 'user', 60, ''),
                'email' => $email,
                'role_id' => $role->id,
                'education_unit_id' => $unitId,
                'is_active' => (bool) ($item['is_aktif'] ?? true),
                'last_synced_at' => now(),
            ]);

            $user->setRelation('role', $role);
            if ($unitModel) {
                $user->setRelation('educationUnit', $unitModel);
            }

            $userShallow = clone $user;

            $karyawanId = (int) ($item['karyawan_id'] ?? ($item['karyawan']['id'] ?? 0));
            if ($karyawanId > 0 && isset($teachers[$karyawanId])) {
                $teacher = $teachers[$karyawanId];
                $teacher->user_id = $mdmId;
                $teacher->setRelation('user', $userShallow);
                $userTeacher = clone $teacher;
                $userTeacher->unsetRelation('user');
                $user->setRelation('teacher', $userTeacher);
                $teachersByUserId[$mdmId] = $teacher;
            }

            $siswaId = (int) ($item['siswa_id'] ?? ($item['siswa']['id'] ?? 0));
            if ($siswaId > 0 && isset($students[$siswaId])) {
                $student = $students[$siswaId];
                $student->user_id = $mdmId;
                if ($student->email === null) {
                    $student->email = $email;
                }
                $student->setRelation('user', $userShallow);
                $userStudent = clone $student;
                $userStudent->unsetRelation('user');
                $user->setRelation('student', $userStudent);
                $studentsByUserId[$mdmId] = $student;
            }

            $users[$mdmId] = $user;
        }

        return [$users, $teachersByUserId, $studentsByUserId];
    }

    /**
     * Pasang relasi HasMany terbalik pada model MDM terhidrasi sehingga pemanggilan seperti
     * `$classroom->students`, `$teacher->assignments`, `$unit->subjects`, `$academicYear->semesters`
     * bekerja tanpa query database.
     *
     * @param  array<int, EducationUnit>  $units
     * @param  array<int, AcademicYear>  $academicYears
     * @param  array<int, Semester>  $semesters
     * @param  array<int, Teacher>  $teachers
     * @param  array<int, Subject>  $subjects
     * @param  array<int, Classroom>  $classrooms
     * @param  list<TeacherAssignment>  $assignments
     * @param  array<int, Student>  $students
     * @param  array<int, Extracurricular>  $extracurriculars
     */
    private function attachReverseRelations(
        array $units,
        array $academicYears,
        array $semesters,
        array $teachers,
        array $subjects,
        array $classrooms,
        array $assignments,
        array $students,
        array $extracurriculars
    ): void {
        // Attach acyclic one-way child collections (never create bidirectional object cycles that break JSON/Inertia serialization).
        $assignmentsByTeacher = collect($assignments)->groupBy('teacher_id');
        foreach ($teachers as $teacherId => $teacher) {
            $teacherAssignments = $assignmentsByTeacher->get($teacherId, collect())
                ->map(function (TeacherAssignment $a): TeacherAssignment {
                    $shallow = clone $a;
                    $shallow->unsetRelation('teacher');

                    return $shallow;
                })
                ->values()
                ->all();
            $teacher->setRelation('assignments', new EloquentCollection($teacherAssignments));
        }

        // Also update pre-linked user->teacher copies so assignments relation is present without user cycle
        // Note: attachReverseRelations runs after hydrateUsers, so refresh user->teacher relation here cleanly.
    }

    private function shallowTeacher(Teacher $teacher): Teacher
    {
        $shallow = clone $teacher;
        $shallow->unsetRelation('assignments');
        $shallow->unsetRelation('homeroomClassrooms');
        $shallow->unsetRelation('user');

        return $shallow;
    }

    /**
     * Bangun instance model Eloquent transient (exists = true tanpa menyisipkan baris ke MySQL).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function makeTransientModel(string $modelClass, array $attributes)
    {
        /** @var TModel $model */
        $model = new $modelClass();
        $model->forceFill($attributes);
        $model->syncOriginal();
        $model->exists = true;
        $model->wasRecentlyCreated = false;

        return $model;
    }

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

        return null;
    }

    private function resolveRoleModel(string $roleName): ?Role
    {
        if (! isset($this->memoryCache['roles_map'])) {
            $map = [];
            if (Schema::hasTable('roles')) {
                $map = Role::query()->get()->keyBy('name')->all();
            }

            if ($map === []) {
                $index = 1;
                foreach (UserRole::cases() as $case) {
                    $role = $this->makeTransientModel(Role::class, [
                        'id' => $index++,
                        'name' => $case->value,
                        'display_name' => $case->label(),
                    ]);
                    $map[$case->value] = $role;
                }
            }

            $this->memoryCache['roles_map'] = $map;
        }

        return $this->memoryCache['roles_map'][$roleName] ?? null;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function rememberFile(string $key, callable $callback): mixed
    {
        $cacheKey = $this->cacheKey($key);
        $store = $this->cacheStore();

        $cached = $store->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();
        if (is_array($value) && ($value['_complete'] ?? false) === true && ($value['units'] ?? []) !== []) {
            $store->put($cacheKey, $value, now()->addSeconds(self::CACHE_TTL_SECONDS));
        }

        return $value;
    }

    private function cacheKey(string $key): string
    {
        $envScope = app()->environment() . ':' . substr(sha1((string) config('masterdata.base_url') . '|' . (string) config('masterdata.token')), 0, 12);

        return self::CACHE_PREFIX . $envScope . ':' . $key;
    }

    private function cacheStore(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store('file');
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
}
