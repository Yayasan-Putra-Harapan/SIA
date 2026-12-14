<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Extracurricular;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MasterData\MasterDataApiService;
use App\Services\MasterData\MasterDataSyncService;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MasterDataApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
        ]);
    }

    public function test_configuration_reads_env_values_without_exposing_token(): void
    {
        config()->set('masterdata.base_url', 'https://gevano.my.id/api/v1');
        config()->set('masterdata.token', 'secret-token-value-12345');
        config()->set('masterdata.timeout', 30);

        Http::fake([
            'https://gevano.my.id/api/v1/*' => Http::response([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ], 200),
        ]);

        $service = app(MasterDataApiService::class);
        $status = $service->configurationStatus();

        $this->assertSame('https://gevano.my.id/api/v1', $status['base_url']);
        $this->assertTrue($status['token_configured']);
        $this->assertSame(30, $status['timeout']);
        $this->assertArrayNotHasKey('token', $status);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $this->actingAs($adminYayasan)
            ->get(route('admin-yayasan.master-data-integration.index'))
            ->assertOk()
            ->assertDontSee('secret-token-value-12345')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin-yayasan/master-data-integration')
                ->where('configStatus.token_configured', true)
                ->where('configStatus.base_url', 'https://gevano.my.id/api/v1')
            );
    }

    public function test_only_admin_yayasan_can_access_master_data_integration_routes(): void
    {
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();

        $otherRoles = [
            User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $smp)->create(),
            User::factory()->withRole(UserRole::GURU, $smp)->create(),
            User::factory()->withRole(UserRole::SISWA, $smp)->create(),
            User::factory()->withRole(UserRole::ALUMNI, $smp)->create(),
        ];

        foreach ($otherRoles as $user) {
            $this->actingAs($user)
                ->get(route('admin-yayasan.master-data-integration.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('admin-yayasan.master-data-integration.test'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('admin-yayasan.master-data-integration.fetch-units'))
                ->assertForbidden();
        }
    }

    public function test_successful_units_fetch_parses_paginated_json_and_sends_bearer_token(): void
    {
        config()->set('masterdata.base_url', 'https://gevano.my.id/api/v1');
        config()->set('masterdata.token', 'valid-mdm-bearer-token');
        config()->set('masterdata.timeout', 30);

        Http::fake([
            'https://gevano.my.id/api/v1/units*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => 'SD', 'name' => 'SD Putra Harapan'],
                    ['id' => 2, 'code' => 'SMP', 'name' => 'SMP Putra Harapan'],
                ],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 2,
                    'per_page' => 2,
                    'total' => 4,
                ],
            ], 200),
        ]);

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();

        $this->actingAs($adminYayasan)
            ->post(route('admin-yayasan.master-data-integration.fetch-units', ['page' => 1]))
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHas('fetched_units_result', function (array $res): bool {
                return $res['ok'] === true
                    && $res['http_status'] === 200
                    && $res['item_count'] === 2
                    && $res['fields'] === ['id', 'code', 'name']
                    && $res['pagination']['total'] === 4;
            });

        Http::assertSent(function ($request): bool {
            return $request->hasHeader('Authorization', 'Bearer valid-mdm-bearer-token')
                && $request->hasHeader('Accept', 'application/json')
                && str_starts_with($request->url(), 'https://gevano.my.id/api/v1/units');
        });
    }

    public function test_handles_http_errors_401_403_404_422_429_500_timeout_and_connection_error_without_leaking_token(): void
    {
        config()->set('masterdata.base_url', 'https://gevano.my.id/api/v1');
        config()->set('masterdata.token', 'super-secret-mdm-token');
        config()->set('masterdata.timeout', 15);

        $service = app(MasterDataApiService::class);

        $statusCases = [
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            422 => 'validation_error',
            429 => 'rate_limited',
            500 => 'server_error',
        ];

        $sequence = Http::fakeSequence();
        foreach ($statusCases as $httpStatus => $expectedType) {
            $sequence->push(['message' => 'Error with token super-secret-mdm-token'], $httpStatus);
        }

        foreach ($statusCases as $httpStatus => $expectedType) {
            $result = $service->testConnection();

            $this->assertFalse($result['ok']);
            $this->assertSame($httpStatus, $result['http_status']);
            $this->assertSame($expectedType, $result['error_type']);
            $this->assertStringNotContainsString('super-secret-mdm-token', $result['message']);
        }
    }

    public function test_handles_timeout_and_connection_error_without_leaking_token(): void
    {
        config()->set('masterdata.base_url', 'https://gevano.my.id/api/v1');
        config()->set('masterdata.token', 'super-secret-mdm-token');
        config()->set('masterdata.timeout', 15);

        $service = app(MasterDataApiService::class);

        Http::fake([
            'https://gevano.my.id/api/v1/units*' => static function (): void {
                throw new ConnectionException('cURL error 28: Operation timed out using super-secret-mdm-token');
            },
        ]);

        $timeoutResult = $service->testConnection();
        $this->assertFalse($timeoutResult['ok']);
        $this->assertSame('timeout', $timeoutResult['error_type']);
        $this->assertStringNotContainsString('super-secret-mdm-token', $timeoutResult['message']);

        // Reset Http Factory completely before next stub
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();

        Http::fake([
            'https://gevano.my.id/api/v1/units*' => static function (): void {
                throw new ConnectionException('Could not resolve host');
            },
        ]);

        $connResult = $service->testConnection();
        $this->assertFalse($connResult['ok']);
        $this->assertSame('connection_error', $connResult['error_type']);
    }

    public function test_returns_honest_token_missing_error_when_env_token_is_empty(): void
    {
        config()->set('masterdata.base_url', 'https://gevano.my.id/api/v1');
        config()->set('masterdata.token', '');

        $service = app(MasterDataApiService::class);
        $result = $service->testConnection();

        $this->assertFalse($result['ok']);
        $this->assertSame('token_missing', $result['error_type']);
        $this->assertNull($result['http_status']);
    }

    public function test_full_mdm_sync_maps_all_entities_and_purges_conflicting_sample_records(): void
    {
        config()->set('masterdata.base_url', 'https://mdm.putraharapan.my.id/api/v1');
        config()->set('masterdata.token', 'sync-test-token');

        // Seed sample user that should be purged during sync
        User::factory()->withRole(UserRole::SISWA)->create([
            'username' => 'siswa.putraharapan',
            'email' => 'siswa.sample@putraharapan.sch.id',
        ]);
        // Keep local alumni intact
        $alumni = User::factory()->withRole(UserRole::ALUMNI)->create([
            'username' => 'alumni.putraharapan',
        ]);

        Http::fake([
            'https://mdm.putraharapan.my.id/api/v1/units*' => Http::response([
                'data' => [
                    ['id' => 1, 'kode_unit' => 'PG', 'nama_unit' => 'Playgroup Putra Harapan', 'jenjang' => 'PG', 'is_aktif' => true],
                    ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'kepala_sekolah' => 'Drs. Hendro', 'is_aktif' => true],
                    ['id' => 7, 'kode_unit' => 'TPA', 'nama_unit' => 'Taman Penitipan Anak', 'jenjang' => 'TPA', 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 3],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/tahun-ajaran*' => Http::response([
                'data' => [
                    ['id' => 5, 'kode' => 'TA-2026/2027-GANJIL', 'nama' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'tanggal_mulai' => '2026-07-13', 'tanggal_selesai' => '2026-12-18', 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/guru*' => Http::response([
                'data' => [
                    ['id' => 23, 'nip' => '199001012020', 'nama' => 'Andhika Guru', 'jenis_kelamin' => 'L', 'unit_id' => 4, 'role' => 'guru', 'roles' => ['guru'], 'email' => 'andhika@putraharapan.my.id', 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/karyawan*' => Http::response([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/mata-pelajaran*' => Http::response([
                'data' => [
                    ['id' => 10, 'kode_mapel' => 'MTK-SMP', 'nama_mapel' => 'Matematika', 'unit_id' => 4, 'kelompok' => 'wajib'],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/kelas/40/siswa*' => Http::response([
                'data' => [
                    ['id' => 1, 'siswa_id' => 65, 'kelas_id' => 40, 'tahun_ajaran_id' => 5, 'status' => 'aktif'],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/kelas*' => Http::response([
                'data' => [
                    ['id' => 40, 'kode_kelas' => 'KLS-SMP-7A', 'nama_kelas' => 'Kelas 7A SMP', 'tingkat' => 7, 'unit_id' => 4, 'tahun_ajaran_id' => 5, 'wali_kelas_id' => 23],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/guru-mapel*' => Http::response([
                'data' => [
                    ['id' => 99, 'kelas_id' => 40, 'mata_pelajaran_id' => 10, 'guru_id' => 23, 'tahun_ajaran_id' => 5, 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/jadwal-pelajaran*' => Http::response([
                'data' => [
                    [
                        'id' => 501,
                        'kelas_id' => 40,
                        'tahun_ajaran_id' => 5,
                        'mata_pelajaran_id' => 10,
                        'guru_id' => 23,
                        'ruang' => ['nama_ruang' => 'Ruang 7A'],
                        'hari' => 'senin',
                        'jam_mulai' => '07:00',
                        'jam_selesai' => '08:20',
                        'is_aktif' => true,
                    ],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/orang-tua*' => Http::response([
                'data' => [
                    ['id' => 11, 'nama_ayah' => 'Budi', 'telepon' => '0812'],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/siswa*' => Http::response([
                'data' => [
                    ['id' => 65, 'nis' => '260001', 'nisn' => '0000000000', 'nama_lengkap' => 'Daiva Pentol', 'jenis_kelamin' => 'L', 'unit_id' => 4, 'status' => 'aktif', 'orang_tua' => ['nama_ayah' => 'Budi', 'telepon' => '0812']],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/ekstrakurikuler*' => Http::response([
                'data' => [
                    ['id' => 38, 'kode_ekskul' => 'PRAMUKA-SMP', 'nama_ekskul' => 'Pramuka', 'unit_id' => 4, 'kategori' => 'wajib', 'kuota_default' => 40, 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/users*' => Http::response([
                'data' => [
                    ['id' => 1, 'name' => 'Administrator Yayasan', 'username' => null, 'email' => 'admin@yayasan.ac.id', 'role' => 'superadmin', 'roles' => null, 'unit_id' => null, 'is_aktif' => true],
                    ['id' => 108, 'name' => 'Andhika Guru', 'username' => 'andhika.guru', 'email' => 'andhika@putraharapan.my.id', 'role' => 'guru', 'roles' => ['guru'], 'unit_id' => 4, 'karyawan_id' => 23, 'is_aktif' => true],
                    ['id' => 2, 'name' => 'Daiva Pentol', 'username' => '260001', 'email' => 'daiva@siswa.putraharapan.my.id', 'role' => 'siswa', 'roles' => null, 'unit_id' => 4, 'siswa_id' => 65, 'is_aktif' => true],
                    ['id' => 81, 'name' => 'Orang Tua', 'username' => 'ortu1', 'email' => 'ortu@example.com', 'role' => 'orang_tua', 'roles' => null, 'unit_id' => null, 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 4],
            ], 200),
        ]);

        $syncService = app(MasterDataSyncService::class);
        $result = $syncService->syncAll();

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertDatabaseMissing('users', ['username' => 'siswa.putraharapan']);
        $this->assertDatabaseHas('users', ['id' => $alumni->id, 'username' => 'alumni.putraharapan']);
        $this->assertDatabaseHas('users', ['master_data_id' => 1, 'email' => 'admin@yayasan.ac.id']);
        $this->assertDatabaseHas('users', ['master_data_id' => 108, 'username' => 'andhika.guru']);
        $this->assertDatabaseMissing('users', ['master_data_id' => 81]);
        $this->assertDatabaseHas('education_units', ['master_data_id' => 7, 'code' => 'TPA']);
        $this->assertDatabaseHas('academic_years', ['name' => '2026/2027', 'is_active' => true]);
        $this->assertDatabaseHas('semesters', ['master_data_id' => 5, 'type' => 'ganjil']);
        $this->assertDatabaseHas('teachers', ['master_data_id' => 23]);
        $this->assertDatabaseHas('classrooms', ['master_data_id' => 40]);
        $this->assertDatabaseHas('subjects', ['master_data_id' => 10]);
        $this->assertDatabaseHas('class_schedules', ['master_data_id' => 501, 'day_of_week' => 1, 'room' => 'Ruang 7A']);
        $this->assertDatabaseHas('students', ['master_data_id' => 65, 'nisn' => null]);
        $this->assertDatabaseHas('extracurriculars', ['master_data_id' => 38, 'name' => 'Pramuka']);

        $student = Student::query()->where('master_data_id', 65)->firstOrFail();
        $this->assertNotNull($student->classroom_id);
        $this->assertNotNull($student->user_id);

        $teacher = Teacher::query()->where('master_data_id', 23)->firstOrFail();
        $this->assertNotNull($teacher->user_id);
    }

    public function test_mdm_sso_login_and_logout_hydrates_stateless_user_without_db_clone(): void
    {
        config()->set('masterdata.base_url', 'https://mdm.putraharapan.my.id/api/v1');
        config()->set('masterdata.token', 'app-token');
        config()->set('masterdata.sso_login_enabled', true);

        app(\App\Services\MasterData\MdmRepository::class)->clearCache();

        Http::fake([
            'https://mdm.putraharapan.my.id/api/v1/auth/login' => Http::response([
                'status' => 'success',
                'data' => [
                    'token' => 'user-sanctum-token-999',
                    'token_type' => 'Bearer',
                    'user' => [
                        'id' => 501,
                        'name' => 'Kepala SMP Putra Harapan',
                        'username' => 'kepsek.smp',
                        'email' => 'kepsek.smp@putraharapan.sch.id',
                        'role' => 'kepala_sekolah',
                        'roles' => ['kepala_sekolah'],
                        'unit_id' => 4,
                        'is_aktif' => true,
                    ],
                ],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/units*' => Http::response([
                'data' => [
                    ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/tahun-ajaran*' => Http::response([
                'data' => [
                    ['id' => 5, 'kode' => 'TA-2026/2027-GANJIL', 'nama' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'is_aktif' => true],
                ],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/*' => Http::response([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ], 200),
            'https://mdm.putraharapan.my.id/api/v1/auth/logout' => Http::response([
                'status' => 'success',
                'message' => 'Logout berhasil.',
            ], 200),
        ]);

        $response = $this->post('/login', [
            'login' => 'kepsek.smp',
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('admin-sekolah.dashboard', absolute: false));
        $this->assertAuthenticated();
        $response->assertSessionHas('mdm_user_token', 'user-sanctum-token-999');
        $response->assertSessionHas('mdm_auth_is_local', false);
        $this->assertDatabaseMissing('users', ['master_data_id' => 501]);
        $this->assertDatabaseCount('users', 0);

        // Verify token is never leaked in rendered Inertia HTML and pages render in stateless live mode
        $dashboard = $this->get(route('admin-sekolah.dashboard'));
        $dashboard->assertOk()->assertDontSee('user-sanctum-token-999');

        $this->get(route('grades.index'))->assertOk();
        $this->get(route('attendance.index'))->assertOk();
        $this->get(route('report-cards.index'))->assertOk();
        $this->get(route('risk.dashboard'))->assertOk();

        $this->assertDatabaseCount('users', 0);

        $logoutResponse = $this->post('/logout');
        $this->assertGuest();
        $logoutResponse->assertRedirect('/');

        Http::assertSent(function ($request): bool {
            return str_ends_with($request->url(), '/auth/logout')
                && $request->hasHeader('Authorization', 'Bearer user-sanctum-token-999');
        });
    }
}
