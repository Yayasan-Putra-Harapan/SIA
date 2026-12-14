<?php

namespace App\Http\Controllers\AdminYayasan;

use App\Http\Controllers\Controller;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\MasterDataSyncLog;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MasterDataSyncService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataIntegrationController extends Controller
{
    public function __construct(
        private readonly MasterDataApiService $apiService,
        private readonly MasterDataSyncService $syncService,
        private readonly MdmRepository $mdmRepository,
    ) {}

    public function index(Request $request): Response
    {
        $audit = $this->apiService->getAuditSummary();
        $lastSync = Schema::hasTable('master_data_sync_logs')
            ? MasterDataSyncLog::query()
                ->whereIn('endpoint', ['/sync-all', '/api/v1/*'])
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->first()
            : null;

        $isConnected = (bool) ($audit['last_status']['ok'] ?? false);
        $isLive = $this->mdmRepository->isLiveMode();

        if ($isLive) {
            $counts = $this->mdmRepository->summaryCounts();
            $syncStats = [
                'units' => ['total' => $counts['units'], 'synced' => $counts['units']],
                'semesters' => ['total' => $counts['semesters'], 'synced' => $counts['semesters']],
                'teachers' => ['total' => $counts['teachers'], 'synced' => $counts['teachers']],
                'classrooms' => ['total' => $counts['classrooms'], 'synced' => $counts['classrooms']],
                'subjects' => ['total' => $counts['subjects'], 'synced' => $counts['subjects']],
                'students' => ['total' => $counts['students'], 'synced' => $counts['students']],
                'schedules' => ['total' => $counts['schedules'], 'synced' => $counts['schedules']],
                'extracurriculars' => ['total' => $counts['extracurriculars'], 'synced' => $counts['extracurriculars']],
                'users' => ['total' => $counts['users'], 'synced' => $counts['users']],
            ];
        } else {
            $syncStats = [
                'units' => ['total' => EducationUnit::query()->count(), 'synced' => EducationUnit::query()->whereNotNull('master_data_id')->count()],
                'semesters' => ['total' => Semester::query()->count(), 'synced' => Semester::query()->whereNotNull('master_data_id')->count()],
                'teachers' => ['total' => Teacher::query()->count(), 'synced' => Teacher::query()->whereNotNull('master_data_id')->count()],
                'classrooms' => ['total' => Classroom::query()->count(), 'synced' => Classroom::query()->whereNotNull('master_data_id')->count()],
                'subjects' => ['total' => Subject::query()->count(), 'synced' => Subject::query()->whereNotNull('master_data_id')->count()],
                'students' => ['total' => Student::query()->count(), 'synced' => Student::query()->whereNotNull('master_data_id')->count()],
                'schedules' => ['total' => ClassSchedule::query()->count(), 'synced' => ClassSchedule::query()->whereNotNull('master_data_id')->count()],
                'extracurriculars' => ['total' => Extracurricular::query()->count(), 'synced' => Extracurricular::query()->whereNotNull('master_data_id')->count()],
                'users' => ['total' => User::query()->count(), 'synced' => User::query()->whereNotNull('master_data_id')->count()],
            ];
        }

        return Inertia::render('admin-yayasan/master-data-integration', [
            'configStatus' => $this->apiService->configurationStatus(),
            'lastStatus' => $audit['last_status'],
            'lastSync' => $lastSync ? [
                'ok' => $lastSync->ok,
                'message' => $lastSync->message,
                'synced_count' => $lastSync->synced_count,
                'failed_count' => $lastSync->failed_count,
                'breakdown' => $lastSync->details['breakdown'] ?? [],
                'checked_at' => $lastSync->checked_at?->toIso8601String(),
            ] : null,
            'syncStats' => $syncStats,
            'apiFirstMode' => $isLive,
            'logs' => $audit['logs'],
            'fetchedUnitsResult' => $request->session()->get('fetched_units_result'),
            'dataQualityResult' => $request->session()->get('data_quality_result'),
            'verifiedEndpoints' => [
                ['endpoint' => '/units', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Daftar unit pendidikan yayasan (PG/KB, TK, SD, SMP, SMA, Boarding, TPA).', 'verified' => $isConnected || $lastSync !== null, 'last_http_status' => $audit['last_status']['http_status'] ?? ($lastSync?->http_status)],
                ['endpoint' => '/tahun-ajaran', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Tahun ajaran & semester aktif yayasan.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/users', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Akun pengguna MDM yang dipetakan ke 5 role aplikasi.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/guru & /karyawan', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Data pendidik, guru, dan wali kelas per unit.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/kelas & /kelas/{id}/siswa', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Rombongan belajar dan penempatan siswa aktif.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/mata-pelajaran & /guru-mapel', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Daftar mata pelajaran unit dan penugasan guru.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/jadwal-pelajaran', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Jadwal pelajaran Senin–Sabtu per kelas, guru, dan ruangan.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/siswa & /orang-tua', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Data induk peserta didik beserta data orang tua/wali.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/ekstrakurikuler', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Daftar kegiatan ekstrakurikuler tiap unit.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
                ['endpoint' => '/auth/login & /auth/logout', 'method' => 'POST', 'access' => 'User Credentials', 'description' => 'Autentikasi terintegrasi akun MDM (SSO).', 'verified' => (bool) config('masterdata.sso_login_enabled', true), 'last_http_status' => 200],
                ['endpoint' => '/data-quality', 'method' => 'GET', 'access' => 'Bearer Token', 'description' => 'Ringkasan audit kualitas Master Data pusat.', 'verified' => $lastSync?->ok ?? false, 'last_http_status' => $lastSync?->http_status],
            ],
        ]);
    }

    public function testConnection(Request $request): RedirectResponse
    {
        $result = $this->apiService->testConnection();

        if ($result['ok']) {
            return back()->with(
                'success',
                sprintf(
                    'Koneksi API berhasil (HTTP %d). Ditemukan %d data pada /units.',
                    $result['http_status'],
                    $result['item_count']
                )
            );
        }

        return back()->with('error', $result['message']);
    }

    public function fetchUnits(Request $request): RedirectResponse
    {
        $page = $request->integer('page');
        $query = $page > 0 ? ['page' => $page] : [];

        $result = $this->apiService->fetchUnits($query);

        return back()
            ->with('fetched_units_result', $result)
            ->with(
                $result['ok'] ? 'success' : 'error',
                $result['ok']
                    ? sprintf('Berhasil mengambil %d data unit (HTTP %d).', $result['item_count'], $result['http_status'])
                    : $result['message']
            );
    }

    public function syncAll(Request $request): RedirectResponse
    {
        if ($this->mdmRepository->isLiveMode()) {
            $result = $this->mdmRepository->refreshLiveCache($request->user()?->id);

            return back()->with(
                $result['ok'] ? 'success' : 'error',
                $result['message']
            );
        }

        $purgeSamples = $request->boolean('purge_samples', true);
        $includeMembers = $request->boolean('include_members', true);

        $result = $this->syncService->syncAll(
            purgeSamples: $purgeSamples,
            includeClassroomMembers: $includeMembers,
            initiatedBy: $request->user()?->id
        );

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['message']
        );
    }

    public function dataQuality(Request $request): RedirectResponse
    {
        $quality = $this->apiService->fetchDataQuality();

        return back()
            ->with('data_quality_result', $quality)
            ->with(
                $quality['ok'] ? 'success' : 'error',
                $quality['message']
            );
    }
}
