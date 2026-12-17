<?php

namespace Tests\Feature;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\SubjectKkm;
use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MdmStatelessCrudTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as traitBeginDatabaseTransaction;
    }

    public function beginDatabaseTransaction(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');
        }

        $this->traitBeginDatabaseTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed([
            RoleSeeder::class,
        ]);

        config()->set('masterdata.base_url', 'https://mdm.putraharapan.my.id/api/v1');
        config()->set('masterdata.token', 'test-mdm-bearer-token');
        config()->set('masterdata.timeout', 15);
    }

    private function actingAsMdmFoundationAdmin(): User
    {
        $role = Role::query()->where('name', UserRole::ADMIN_YAYASAN->value)->firstOrFail();

        $user = new User([
            'name' => 'Admin Yayasan MDM',
            'username' => 'admin.yayasan',
            'email' => 'admin.yayasan@putraharapan.sch.id',
            'role_id' => $role->id,
            'education_unit_id' => null,
            'is_active' => true,
        ]);
        $user->id = 900;
        $user->setAttribute('master_data_id', 900);
        $user->setAttribute('is_mdm_transient', true);
        $user->setRelation('role', $role);
        $user->exists = true;

        $this->actingAs($user);

        return $user;
    }

    private function fakeMdmSnapshotEndpoints(array $overrides = []): void
    {
        $units = $overrides['units'] ?? [
            ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'alamat' => 'Purwokerto', 'telepon' => '0281-111', 'is_aktif' => true],
        ];
        $tahunAjaran = $overrides['tahun_ajaran'] ?? [
            ['id' => 5, 'kode' => 'TA-2026/2027-GANJIL', 'nama' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'tanggal_mulai' => '2026-07-13', 'tanggal_selesai' => '2026-12-18', 'is_aktif' => true],
            ['id' => 6, 'kode' => 'TA-2026/2027-GENAP', 'nama' => 'Tahun Ajaran 2026/2027 Semester Genap', 'semester' => 'genap', 'tanggal_mulai' => '2027-01-04', 'tanggal_selesai' => '2027-06-18', 'is_aktif' => false],
        ];
        $guru = $overrides['guru'] ?? [
            ['id' => 11, 'nip' => '198801001', 'nuptk' => '7788990011', 'nik' => '33020001', 'nama' => 'Budi Santoso, S.Pd.', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1988-03-10', 'unit_id' => 4, 'role' => 'guru', 'roles' => ['guru'], 'status_kepegawaian' => 'tetap', 'telepon' => '081234567801', 'email' => 'budi.guru@putraharapan.my.id', 'tanggal_masuk' => '2020-07-01', 'is_aktif' => true],
            ['id' => 12, 'nip' => '198902002', 'nuptk' => '7788990022', 'nik' => '33020002', 'nama' => 'Siti Aminah, S.Pd.', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1989-04-12', 'unit_id' => 4, 'role' => 'guru', 'roles' => ['guru'], 'status_kepegawaian' => 'tetap', 'telepon' => '081234567802', 'email' => 'siti.guru@putraharapan.my.id', 'tanggal_masuk' => '2021-07-01', 'is_aktif' => true],
        ];
        $kelas = $overrides['kelas'] ?? [
            ['id' => 101, 'kode_kelas' => 'KLS-SMP-7A-2026', 'nama_kelas' => 'VII-A', 'tingkat' => 7, 'unit_id' => 4, 'tahun_ajaran_id' => 5, 'wali_kelas_id' => 11, 'kapasitas' => 30],
            ['id' => 102, 'kode_kelas' => 'KLS-SMP-7B-2026', 'nama_kelas' => 'VII-B', 'tingkat' => 7, 'unit_id' => 4, 'tahun_ajaran_id' => 5, 'wali_kelas_id' => 12, 'kapasitas' => 30],
        ];
        $mapel = $overrides['mapel'] ?? [
            ['id' => 201, 'kode_mapel' => 'MTK-SMP', 'nama_mapel' => 'Matematika', 'unit_id' => 4, 'kelompok' => 'wajib', 'beban_jam' => 4, 'keterangan' => null],
            ['id' => 202, 'kode_mapel' => 'BIN-SMP', 'nama_mapel' => 'Bahasa Indonesia', 'unit_id' => 4, 'kelompok' => 'wajib', 'beban_jam' => 4, 'keterangan' => null],
        ];
        $siswa = $overrides['siswa'] ?? [
            ['id' => 70, 'nisn' => '1234567890', 'nis' => null, 'nik' => null, 'nama_lengkap' => 'Niam Agus', 'jenis_kelamin' => 'P', 'tempat_lahir' => 'Purwokerto', 'tanggal_lahir' => '2011-01-10', 'agama' => 'Islam', 'unit_id' => 4, 'orang_tua_id' => null, 'no_hp' => '081211112222', 'alamat' => 'Brebes', 'angkatan' => 2026, 'status' => 'aktif'],
            ['id' => 71, 'nisn' => '9876543210', 'nis' => '202607071', 'nik' => null, 'nama_lengkap' => 'Andi Wijaya', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Banyumas', 'tanggal_lahir' => '2011-05-15', 'agama' => 'Islam', 'unit_id' => 4, 'orang_tua_id' => null, 'no_hp' => '081233334444', 'alamat' => 'Purwokerto', 'angkatan' => 2026, 'status' => 'aktif'],
        ];
        $members101 = $overrides['members_101'] ?? [
            ['siswa_id' => 70, 'status' => 'aktif'],
        ];
        $users = $overrides['users'] ?? [
            ['id' => 900, 'name' => 'Admin Yayasan MDM', 'username' => 'admin.yayasan', 'email' => 'admin.yayasan@putraharapan.sch.id', 'role' => 'ketua_yayasan', 'roles' => ['ketua_yayasan'], 'unit_id' => null, 'is_aktif' => true],
        ];
        $jadwal = $overrides['jadwal'] ?? [
            ['id' => 501, 'kelas_id' => 101, 'tahun_ajaran_id' => 5, 'mata_pelajaran_id' => 201, 'guru_id' => 11, 'hari' => 'senin', 'jam_mulai' => '07:00', 'jam_selesai' => '08:20', 'is_aktif' => true, 'keterangan' => 'Ruang 7A'],
        ];

        $meta = ['current_page' => 1, 'last_page' => 1, 'total' => 1];

        Http::fake([
            'https://mdm.putraharapan.my.id/api/v1/units*' => function ($request) use ($units, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 4]], 200);
                }

                return Http::response(['data' => $units, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/tahun-ajaran*' => function ($request) use ($tahunAjaran, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 7]], 200);
                }

                return Http::response(['data' => $tahunAjaran, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/guru-mapel*' => function ($request) use ($meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 301]], 200);
                }

                return Http::response(['data' => [], 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/guru*' => function ($request) use ($guru, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 11]], 200);
                }

                return Http::response(['data' => $guru, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/karyawan*' => Http::response(['data' => $guru, 'meta' => $meta], 200),
            'https://mdm.putraharapan.my.id/api/v1/kelas/101/siswa*' => function ($request) use ($members101, $meta) {
                if (in_array($request->method(), ['POST', 'DELETE'], true)) {
                    return Http::response(['status' => 'success'], 200);
                }

                return Http::response(['data' => $members101, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/kelas/*/siswa*' => function ($request) use ($meta) {
                if (in_array($request->method(), ['POST', 'DELETE'], true)) {
                    return Http::response(['status' => 'success'], 200);
                }

                return Http::response(['data' => [], 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/kelas*' => function ($request) use ($kelas, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 101]], 200);
                }

                return Http::response(['data' => $kelas, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/mata-pelajaran*' => function ($request) use ($mapel, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 205]], 201);
                }

                return Http::response(['data' => $mapel, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/siswa*' => function ($request) use ($siswa, $meta) {
                if ($request->method() === 'POST') {
                    return Http::response(['status' => 'success', 'data' => ['id' => 79]], 201);
                }
                if (in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 70]], 200);
                }

                return Http::response(['data' => $siswa, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/jadwal-pelajaran*' => function ($request) use ($jadwal, $meta) {
                if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return Http::response(['status' => 'success', 'data' => ['id' => 502]], 200);
                }

                return Http::response(['data' => $jadwal, 'meta' => $meta], 200);
            },
            'https://mdm.putraharapan.my.id/api/v1/users*' => Http::response(['data' => $users, 'meta' => $meta], 200),
            'https://mdm.putraharapan.my.id/api/v1/*' => Http::response(['data' => [], 'meta' => $meta], 200),
        ]);

        app(MdmRepository::class)->clearCache();
    }

    public function test_student_update_does_not_fail_with_self_duplicate_nisn_and_pushes_to_mdm(): void
    {
        $this->actingAsMdmFoundationAdmin();
        $this->fakeMdmSnapshotEndpoints();

        // Edit page loads classrooms & student properly in live mode
        $this->get(route('students.edit', 70))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('students/form')
                ->where('mdmLiveMode', true)
                ->has('classrooms', 2)
                ->where('student.nisn', '1234567890')
            );

        // Updating student 70 keeping unchanged NISN ("1234567890") and null NIS must succeed!
        $this->put(route('students.update', 70), [
            'education_unit_id' => 4,
            'entry_academic_year_id' => 2026,
            'classroom_id' => 102,
            'nis' => '',
            'nisn' => '1234567890',
            'full_name' => 'Niam Agus Diperbarui',
            'gender' => 'P',
            'birth_place' => 'Purwokerto',
            'birth_date' => '2011-01-10',
            'address' => 'Brebes Kota',
            'status' => StudentStatus::AKTIF->value,
        ])->assertRedirect(route('students.show', 70));

        // Verify PUT /siswa/70 + class move DELETE 101 + POST 102 were sent
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/siswa/70') && $req['nama_lengkap'] === 'Niam Agus Diperbarui');
        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/kelas/101/siswa/70'));
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/kelas/102/siswa'));

        // Still zero cloned rows in local MDM tables
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('users', 0);

        // Updating student 70 with student 71's NISN MUST still reject with nisn unique error
        app(MdmRepository::class)->clearCache();
        $this->put(route('students.update', 70), [
            'education_unit_id' => 4,
            'entry_academic_year_id' => 2026,
            'classroom_id' => 101,
            'nis' => '',
            'nisn' => '9876543210',
            'full_name' => 'Niam Agus',
            'gender' => 'P',
            'birth_place' => 'Purwokerto',
            'birth_date' => '2011-01-10',
            'address' => 'Brebes',
            'status' => StudentStatus::AKTIF->value,
        ])->assertSessionHasErrors(['nisn']);
    }

    public function test_student_create_status_update_and_delete_work_in_stateless_mdm_mode(): void
    {
        $this->actingAsMdmFoundationAdmin();
        $this->fakeMdmSnapshotEndpoints();

        // Store student with classroom placement
        $this->post(route('students.store'), [
            'education_unit_id' => 4,
            'entry_academic_year_id' => 2026,
            'classroom_id' => 101,
            'nis' => '',
            'nisn' => '5556667778',
            'full_name' => 'Siswa Baru MDM',
            'gender' => 'L',
            'birth_place' => 'Purwokerto',
            'birth_date' => '2012-03-04',
            'address' => 'Jl. Gerilya No. 12',
            'status' => StudentStatus::AKTIF->value,
        ])->assertRedirect(route('students.index'));

        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v1/siswa') && ($req['nisn'] ?? null) === '5556667778');
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/kelas/101/siswa') && ($req['siswa_ids'] ?? null) === [79]);

        // Status history persisted locally as dynamic data for student 79
        $this->assertDatabaseHas('student_status_histories', ['student_id' => 79, 'new_status' => 'aktif']);
        $this->assertDatabaseCount('students', 0);

        // Update status
        $this->patch(route('students.status.update', 70), [
            'status' => StudentStatus::PINDAH->value,
            'reason' => 'Mutasi orang tua',
            'effective_date' => '2026-10-01',
        ])->assertRedirect();

        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/siswa/70') && $req['status'] === 'mutasi');
        $this->assertDatabaseHas('student_status_histories', ['student_id' => 70, 'new_status' => 'pindah']);

        // Delete active student 71 with no local academics
        $this->delete(route('students.destroy', 71))->assertRedirect(route('students.index'));
        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/siswa/71'));
    }

    public function test_master_data_updates_do_not_trigger_self_duplicate_errors_and_forward_to_mdm(): void
    {
        $this->actingAsMdmFoundationAdmin();
        $this->fakeMdmSnapshotEndpoints();

        // 1. Update Education Unit keeping exact same code & name
        $this->put(route('master-data.education-units.update', 4), [
            'code' => 'SMP',
            'name' => 'SMP Putra Harapan',
            'level' => 'smp',
            'address' => 'Jl. Baru No. 88',
            'phone' => '0281-999999',
            'is_active' => true,
        ])->assertRedirect(route('master-data.education-units.index'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/units/4') && $req['alamat'] === 'Jl. Baru No. 88');

        // 2. Update Academic Year keeping same name
        $this->put(route('master-data.academic-years.update', 2026), [
            'education_unit_id' => null,
            'name' => '2026/2027',
            'start_date' => '2026-07-13',
            'end_date' => '2027-06-25',
        ])->assertRedirect();
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/tahun-ajaran/5'));

        // 3. Update Classroom keeping same name & unit homeroom teacher
        $this->put(route('master-data.classrooms.update', 101), [
            'education_unit_id' => 4,
            'academic_year_id' => 2026,
            'name' => 'VII-A',
            'grade_level' => '7',
            'homeroom_teacher_id' => 11,
            'is_active' => true,
        ])->assertRedirect(route('master-data.classrooms.index'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/kelas/101') && $req['nama_kelas'] === 'VII-A');

        // Reject classroom name colliding with OTHER classroom (VII-B)
        $this->put(route('master-data.classrooms.update', 101), [
            'education_unit_id' => 4,
            'academic_year_id' => 2026,
            'name' => 'VII-B',
            'grade_level' => '7',
            'homeroom_teacher_id' => 11,
        ])->assertSessionHasErrors(['name']);

        // 4. Update Teacher keeping exact same NIP, NUPTK, Email
        $this->put(route('master-data.teachers.update', 11), [
            'education_unit_id' => 4,
            'user_id' => null,
            'full_name' => 'Budi Santoso, M.Pd.',
            'nip' => '198801001',
            'nuptk' => '7788990011',
            'gender' => 'L',
            'birth_place' => 'Purwokerto',
            'birth_date' => '1988-03-10',
            'address' => 'Purwokerto',
            'phone' => '081234567801',
            'email' => 'budi.guru@putraharapan.my.id',
            'is_active' => true,
        ])->assertRedirect(route('master-data.teachers.index'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/guru/11') && $req['nama'] === 'Budi Santoso, M.Pd.');

        // Reject teacher NIP/Email belonging to OTHER teacher (id 12)
        $this->put(route('master-data.teachers.update', 11), [
            'education_unit_id' => 4,
            'full_name' => 'Budi Santoso',
            'nip' => '198902002',
            'email' => 'siti.guru@putraharapan.my.id',
        ])->assertSessionHasErrors(['nip', 'email']);

        // 5. Update Subject keeping same code & persisting dynamic KKM locally
        $this->put(route('master-data.subjects.update', 201), [
            'education_unit_id' => 4,
            'code' => 'MTK-SMP',
            'name' => 'Matematika Wajib',
            'default_kkm' => 78,
            'is_active' => true,
        ])->assertRedirect(route('master-data.subjects.index'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/mata-pelajaran/201') && $req['nama_mapel'] === 'Matematika Wajib');
        $this->assertTrue(SubjectKkm::query()->where('subject_id', 201)->where('kkm', 78)->exists());

        // Reject subject code colliding with OTHER subject (BIN-SMP)
        $this->put(route('master-data.subjects.update', 201), [
            'education_unit_id' => 4,
            'code' => 'BIN-SMP',
            'name' => 'Matematika',
            'default_kkm' => 75,
        ])->assertSessionHasErrors(['code']);

        // 6. Store Schedule in live mode
        $this->post(route('schedules.store'), [
            'education_unit_id' => 4,
            'academic_year_id' => 2026,
            'classroom_id' => 101,
            'subject_id' => 202,
            'teacher_id' => 12,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '10:20',
            'notes' => 'Sesi Selasa',
            'is_active' => true,
        ])->assertRedirect();
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/jadwal-pelajaran') && $req['hari'] === 'selasa');

        // Still 0 cloned rows in local MDM tables
        $this->assertDatabaseCount('education_units', 0);
        $this->assertDatabaseCount('academic_years', 0);
        $this->assertDatabaseCount('classrooms', 0);
        $this->assertDatabaseCount('teachers', 0);
        $this->assertDatabaseCount('subjects', 0);
        $this->assertDatabaseCount('students', 0);
    }
}
