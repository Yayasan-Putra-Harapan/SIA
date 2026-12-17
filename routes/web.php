<?php

use App\Http\Controllers\AdminSekolah\DashboardController as AdminSekolahDashboardController;
use App\Http\Controllers\AdminYayasan\DashboardController as AdminYayasanDashboardController;
use App\Http\Controllers\AdminYayasan\FoundationOverviewController;
use App\Http\Controllers\AdminYayasan\MasterDataIntegrationController;
use App\Http\Controllers\Ahp\AhpController;
use App\Http\Controllers\Alumni\DashboardController as AlumniDashboardController;
use App\Http\Controllers\Alumni\LegalizationController as AlumniLegalizationController;
use App\Http\Controllers\Alumni\TracerStudyController as AlumniTracerStudyController;
use App\Http\Controllers\AlumniAdmin\AlumniAccountController;
use App\Http\Controllers\AlumniAdmin\AlumniManagementController;
use App\Http\Controllers\AlumniAdmin\LegalizationAdminController;
use App\Http\Controllers\AlumniAdmin\TracerStudyAdminController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceRecapController;
use App\Http\Controllers\Attendance\SchoolHolidayController;
use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\Guru\DashboardController as GuruDashboardController;
use App\Http\Controllers\Grades\GradeConfigController;
use App\Http\Controllers\Grades\GradeController;
use App\Http\Controllers\Grades\GradeRecapController;
use App\Http\Controllers\MasterData\AcademicYearController;
use App\Http\Controllers\MasterData\ClassroomController;
use App\Http\Controllers\MasterData\EducationUnitController;
use App\Http\Controllers\MasterData\SubjectController;
use App\Http\Controllers\MasterData\TeacherController;
use App\Http\Controllers\ReportCards\ExtracurricularController;
use App\Http\Controllers\ReportCards\ReportCardController;
use App\Http\Controllers\ReportCards\ReportCardTemplateController;
use App\Http\Controllers\RiskScoring\RiskConfigurationController;
use App\Http\Controllers\RiskScoring\RiskScoringController;
use App\Http\Controllers\Schedules\ScheduleController;
use App\Http\Controllers\Siswa\DashboardController as SiswaDashboardController;
use App\Http\Controllers\Students\StudentAccountController;
use App\Http\Controllers\Students\StudentController;
use App\Http\Controllers\Students\StudentImportExportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if ($user !== null) {
        return redirect()->route($user->loadMissing('role')->dashboardRoute());
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardRedirectController::class)->name('dashboard');

    Route::middleware(['role:admin_yayasan'])
        ->prefix('admin-yayasan')
        ->name('admin-yayasan.')
        ->group(function () {
            Route::get('dashboard', AdminYayasanDashboardController::class)->name('dashboard');
            Route::get('unit-pendidikan', [EducationUnitController::class, 'index'])->name('units');
            Route::get('pengguna', [FoundationOverviewController::class, 'users'])->name('users');
            Route::get('analisis-risiko', [RiskScoringController::class, 'dashboard'])->name('risk-analysis');
            Route::get('integrasi-master-data', [MasterDataIntegrationController::class, 'index'])->name('master-data-integration.index');
            Route::post('integrasi-master-data/tes-koneksi', [MasterDataIntegrationController::class, 'testConnection'])->name('master-data-integration.test');
            Route::post('integrasi-master-data/ambil-unit', [MasterDataIntegrationController::class, 'fetchUnits'])->name('master-data-integration.fetch-units');
            Route::post('integrasi-master-data/sinkronisasi', [MasterDataIntegrationController::class, 'syncAll'])->name('master-data-integration.sync');
            Route::post('integrasi-master-data/kualitas-data', [MasterDataIntegrationController::class, 'dataQuality'])->name('master-data-integration.data-quality');
        });

    Route::middleware(['role:admin_sekolah'])
        ->prefix('admin-sekolah')
        ->name('admin-sekolah.')
        ->group(function () {
            Route::get('dashboard', [AdminSekolahDashboardController::class, 'index'])->name('dashboard');
            Route::get('unit/{educationUnit}', [AdminSekolahDashboardController::class, 'showUnit'])->name('unit.show');
            Route::get('akademik', [AdminSekolahDashboardController::class, 'academic'])->name('academic');
            Route::get('analisis-risiko', [AdminSekolahDashboardController::class, 'riskAnalysis'])->name('risk-analysis');
        });

    Route::middleware(['role:admin_yayasan,admin_sekolah'])
        ->prefix('master-data')
        ->name('master-data.')
        ->group(function () {
            // Unit Pendidikan
            Route::get('unit-pendidikan', [EducationUnitController::class, 'index'])->name('education-units.index');
            Route::get('unit-pendidikan/tambah', [EducationUnitController::class, 'create'])->name('education-units.create');
            Route::post('unit-pendidikan', [EducationUnitController::class, 'store'])->name('education-units.store');
            Route::get('unit-pendidikan/{educationUnit}', [EducationUnitController::class, 'show'])->name('education-units.show');
            Route::get('unit-pendidikan/{educationUnit}/edit', [EducationUnitController::class, 'edit'])->name('education-units.edit');
            Route::put('unit-pendidikan/{educationUnit}', [EducationUnitController::class, 'update'])->name('education-units.update');
            Route::patch('unit-pendidikan/{educationUnit}/toggle-active', [EducationUnitController::class, 'toggleActive'])->name('education-units.toggle-active');

            // Tahun Ajaran & Semester
            Route::get('tahun-ajaran', [AcademicYearController::class, 'index'])->name('academic-years.index');
            Route::post('tahun-ajaran', [AcademicYearController::class, 'store'])->name('academic-years.store');
            Route::put('tahun-ajaran/{academicYear}', [AcademicYearController::class, 'update'])->name('academic-years.update');
            Route::patch('tahun-ajaran/{academicYear}/activate', [AcademicYearController::class, 'activate'])->name('academic-years.activate');
            Route::delete('tahun-ajaran/{academicYear}', [AcademicYearController::class, 'destroy'])->name('academic-years.destroy');
            Route::post('tahun-ajaran/{academicYear}/semester', [AcademicYearController::class, 'storeSemester'])->name('academic-years.semesters.store');
            Route::patch('semester/{semester}/activate', [AcademicYearController::class, 'activateSemester'])->name('semesters.activate');

            // Kelas
            Route::get('kelas', [ClassroomController::class, 'index'])->name('classrooms.index');
            Route::get('kelas/tambah', [ClassroomController::class, 'create'])->name('classrooms.create');
            Route::post('kelas', [ClassroomController::class, 'store'])->name('classrooms.store');
            Route::get('kelas/{classroom}', [ClassroomController::class, 'show'])->name('classrooms.show');
            Route::get('kelas/{classroom}/edit', [ClassroomController::class, 'edit'])->name('classrooms.edit');
            Route::put('kelas/{classroom}', [ClassroomController::class, 'update'])->name('classrooms.update');
            Route::patch('kelas/{classroom}/toggle-active', [ClassroomController::class, 'toggleActive'])->name('classrooms.toggle-active');
            Route::delete('kelas/{classroom}', [ClassroomController::class, 'destroy'])->name('classrooms.destroy');

            // Guru
            Route::get('guru', [TeacherController::class, 'index'])->name('teachers.index');
            Route::get('guru/tambah', [TeacherController::class, 'create'])->name('teachers.create');
            Route::post('guru', [TeacherController::class, 'store'])->name('teachers.store');
            Route::get('guru/{teacher}', [TeacherController::class, 'show'])->name('teachers.show');
            Route::get('guru/{teacher}/edit', [TeacherController::class, 'edit'])->name('teachers.edit');
            Route::put('guru/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');
            Route::patch('guru/{teacher}/toggle-active', [TeacherController::class, 'toggleActive'])->name('teachers.toggle-active');
            Route::delete('guru/{teacher}', [TeacherController::class, 'destroy'])->name('teachers.destroy');

            // Mata Pelajaran & KKM
            Route::get('mata-pelajaran', [SubjectController::class, 'index'])->name('subjects.index');
            Route::get('mata-pelajaran/tambah', [SubjectController::class, 'create'])->name('subjects.create');
            Route::post('mata-pelajaran', [SubjectController::class, 'store'])->name('subjects.store');
            Route::get('mata-pelajaran/{subject}', [SubjectController::class, 'show'])->name('subjects.show');
            Route::get('mata-pelajaran/{subject}/edit', [SubjectController::class, 'edit'])->name('subjects.edit');
            Route::put('mata-pelajaran/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
            Route::post('mata-pelajaran/{subject}/kkm', [SubjectController::class, 'upsertKkm'])->name('subjects.kkm.upsert');
            Route::patch('mata-pelajaran/{subject}/toggle-active', [SubjectController::class, 'toggleActive'])->name('subjects.toggle-active');
            Route::delete('mata-pelajaran/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');
        });

    // Modul Data Siswa (Tahap 6)
    Route::prefix('data-siswa')
        ->name('students.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('tambah', [StudentController::class, 'create'])->name('create');
                Route::post('/', [StudentController::class, 'store'])->name('store');
                Route::get('import', [StudentImportExportController::class, 'index'])->name('import.index');
                Route::get('import/template', [StudentImportExportController::class, 'template'])->name('import.template');
                Route::post('import/preview', [StudentImportExportController::class, 'preview'])->name('import.preview');
                Route::post('import/confirm', [StudentImportExportController::class, 'confirm'])->name('import.confirm');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [StudentController::class, 'index'])->name('index');
                Route::get('export', [StudentImportExportController::class, 'export'])->name('export');
                Route::get('{student}', [StudentController::class, 'show'])->name('show');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('{student}/edit', [StudentController::class, 'edit'])->name('edit');
                Route::put('{student}', [StudentController::class, 'update'])->name('update');
                Route::patch('{student}/status', [StudentController::class, 'updateStatus'])->name('status.update');
                Route::delete('{student}', [StudentController::class, 'destroy'])->name('destroy');

                Route::post('{student}/akun', [StudentAccountController::class, 'store'])->name('account.store');
                Route::patch('{student}/akun/toggle-active', [StudentAccountController::class, 'toggleActive'])->name('account.toggle-active');
                Route::post('{student}/akun/reset-password', [StudentAccountController::class, 'resetPassword'])->name('account.reset-password');
            });
        });

    // Modul Nilai Akademik (Tahap 7)
    Route::prefix('nilai')
        ->name('grades.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [GradeController::class, 'index'])->name('index');
                Route::get('input', [GradeController::class, 'input'])->name('input');
                Route::post('simpan', [GradeController::class, 'saveBulk'])->name('save-bulk');
                Route::get('rekap', GradeRecapController::class)->name('recap');
                Route::get('export', [GradeController::class, 'export'])->name('export');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('konfigurasi', [GradeConfigController::class, 'index'])->name('config.index');
                Route::post('konfigurasi/skala', [GradeConfigController::class, 'saveScale'])->name('config.scale.save');
                Route::post('konfigurasi/komponen', [GradeConfigController::class, 'storeComponent'])->name('config.component.store');
                Route::delete('konfigurasi/komponen/{assessmentComponent}', [GradeConfigController::class, 'destroyComponent'])->name('config.component.destroy');
                Route::post('konfigurasi/penugasan', [GradeConfigController::class, 'storeAssignment'])->name('config.assignment.store');
                Route::delete('konfigurasi/penugasan/{teacherAssignment}', [GradeConfigController::class, 'destroyAssignment'])->name('config.assignment.destroy');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('{grade}', [GradeController::class, 'show'])->name('show');
                Route::put('{grade}', [GradeController::class, 'update'])->name('update');
            });
        });

    // Modul Absensi Siswa (Tahap 8)
    Route::prefix('absensi')
        ->name('attendance.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [AttendanceController::class, 'index'])->name('index');
                Route::get('input', [AttendanceController::class, 'input'])->name('input');
                Route::post('simpan', [AttendanceController::class, 'saveBulk'])->name('save-bulk');
                Route::get('rekap', AttendanceRecapController::class)->name('recap');
                Route::get('export', [AttendanceController::class, 'export'])->name('export');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('kalender', [SchoolHolidayController::class, 'index'])->name('holidays.index');
                Route::post('kalender', [SchoolHolidayController::class, 'store'])->name('holidays.store');
                Route::delete('kalender/{holiday}', [SchoolHolidayController::class, 'destroy'])->name('holidays.destroy');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('{attendance}', [AttendanceController::class, 'show'])->name('show');
                Route::put('{attendance}', [AttendanceController::class, 'update'])->name('update');
            });
        });

    Route::middleware(['role:guru'])
        ->prefix('guru')
        ->name('guru.')
        ->group(function () {
            Route::get('dashboard', [GuruDashboardController::class, 'index'])->name('dashboard');
            Route::get('jadwal', [ScheduleController::class, 'guruSchedule'])->name('schedule');
            Route::get('jadwal/pdf', [ScheduleController::class, 'downloadGuruPdf'])->name('schedule.pdf');
            Route::get('kelas/{classroom}', [GuruDashboardController::class, 'showClassroom'])->name('classroom.show');
            Route::get('nilai-absensi', [GuruDashboardController::class, 'gradeAttendance'])->name('grade-attendance');
            Route::get('analisis-risiko', [GuruDashboardController::class, 'riskAnalysis'])->name('risk-analysis');
        });

    Route::middleware(['role:siswa'])
        ->prefix('siswa')
        ->name('siswa.')
        ->group(function () {
            Route::get('dashboard', [SiswaDashboardController::class, 'index'])->name('dashboard');
            Route::get('profil/{student?}', [SiswaDashboardController::class, 'showProfile'])->name('profile');
            Route::patch('profil', [SiswaDashboardController::class, 'updateOwnProfile'])->name('profile.update');
            Route::post('profil/perbaiki', [SiswaDashboardController::class, 'requestProfileFix'])->name('profile.fix');
            Route::get('foto/{student}', [SiswaDashboardController::class, 'photo'])->name('photo');
            Route::get('nilai', [SiswaDashboardController::class, 'grades'])->name('grades');
            Route::get('absensi', [SiswaDashboardController::class, 'attendance'])->name('attendance');
            Route::get('rapor', [SiswaDashboardController::class, 'reportCard'])->name('report-card');
            Route::get('jadwal', [ScheduleController::class, 'siswaSchedule'])->name('schedule');
            Route::get('jadwal/pdf', [ScheduleController::class, 'downloadSiswaPdf'])->name('schedule.pdf');
            Route::get('ekstrakurikuler', [SiswaDashboardController::class, 'extracurriculars'])->name('extracurriculars');
            Route::post('ekstrakurikuler', [SiswaDashboardController::class, 'applyExtracurricular'])->name('extracurriculars.apply');
            Route::delete('ekstrakurikuler/{studentExtracurricular}', [SiswaDashboardController::class, 'cancelExtracurricular'])->name('extracurriculars.cancel');
        });

    // Modul Jadwal Pelajaran (Senin - Sabtu)
    Route::middleware(['role:admin_yayasan,admin_sekolah'])
        ->prefix('jadwal')
        ->name('schedules.')
        ->group(function () {
            Route::get('/', [ScheduleController::class, 'index'])->name('index');
            Route::get('pdf', [ScheduleController::class, 'downloadAdminPdf'])->name('pdf');
            Route::post('/', [ScheduleController::class, 'store'])->name('store');
            Route::put('{schedule}', [ScheduleController::class, 'update'])->name('update');
            Route::delete('{schedule}', [ScheduleController::class, 'destroy'])->name('destroy');
        });

    // Modul Rapor & Ekstrakurikuler
    Route::prefix('rapor')
        ->name('report-cards.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [ReportCardController::class, 'index'])->name('index');
                Route::get('pratinjau', [ReportCardController::class, 'preview'])->name('preview');
                Route::get('siswa/{student}', [ReportCardController::class, 'preview'])->name('show');
                Route::post('siswa/{student}/simpan', [ReportCardController::class, 'save'])->name('save');
                Route::get('kelas/{classroom}/zip', [ReportCardController::class, 'downloadClassZip'])->name('class.zip');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('template', [ReportCardTemplateController::class, 'index'])->name('template.index');
                Route::put('template/{educationUnit}', [ReportCardTemplateController::class, 'update'])->name('template.update');
                Route::post('siswa/{student}/terbitkan', [ReportCardController::class, 'publish'])->name('publish');
                Route::post('kelas/{classroom}/terbitkan', [ReportCardController::class, 'publishClassroom'])->name('class.publish');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah,guru,siswa,alumni'])
                ->get('siswa/{student}/pdf', [ReportCardController::class, 'downloadPdf'])
                ->name('pdf');
        });

    Route::prefix('ekstrakurikuler')
        ->name('extracurriculars.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [ExtracurricularController::class, 'index'])->name('index');
                Route::post('peserta', [ExtracurricularController::class, 'storeStudentRecord'])->name('records.store');
                Route::patch('peserta/{studentExtracurricular}/review', [ExtracurricularController::class, 'reviewStudentRecord'])->name('records.review');
                Route::delete('peserta/{studentExtracurricular}', [ExtracurricularController::class, 'destroyStudentRecord'])->name('records.destroy');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::post('katalog', [ExtracurricularController::class, 'storeCatalog'])->name('catalog.store');
                Route::patch('katalog/{extracurricular}/toggle', [ExtracurricularController::class, 'toggleCatalog'])->name('catalog.toggle');
            });
        });

    // Modul AHP — Analytical Hierarchy Process (Tahap 10)
    Route::prefix('ahp')
        ->name('ahp.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('/', [AhpController::class, 'index'])->name('index');
                Route::get('rekap', [AhpController::class, 'recap'])->name('recap');
                Route::get('evaluator/{evaluator}/matriks', [AhpController::class, 'matrix'])->name('matrix');
                Route::get('evaluator/{evaluator}/hasil', [AhpController::class, 'results'])->name('results');
                Route::get('evaluator/{evaluator}/riwayat', [AhpController::class, 'history'])->name('history');
            });

            Route::middleware(['role:admin_yayasan'])->group(function () {
                Route::get('evaluator/{evaluator}/input', [AhpController::class, 'input'])->name('input');
                Route::post('evaluator/{evaluator}/simpan', [AhpController::class, 'store'])->name('store');
                Route::put('kriteria/{criterion}', [AhpController::class, 'updateCriterion'])->name('criteria.update');
                Route::post('sinkronkan-semester', [AhpController::class, 'syncSemesterRisk'])->name('sync-semester');
            });
        });

    // Modul Risk Scoring (Tahap 11)
    Route::prefix('risiko')
        ->name('risk.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah,guru'])->group(function () {
                Route::get('/', [RiskScoringController::class, 'dashboard'])->name('dashboard');
                Route::get('siswa', [RiskScoringController::class, 'students'])->name('students');
                Route::get('riwayat', [RiskScoringController::class, 'history'])->name('history');
                Route::get('penilaian/{assessment}', [RiskScoringController::class, 'show'])->name('show');
                Route::get('penilaian/{assessment}/perhitungan', [RiskScoringController::class, 'calculation'])->name('calculation');
                Route::get('jalankan', [RiskScoringController::class, 'analyzeForm'])->name('analyze.form');
                Route::post('jalankan', [RiskScoringController::class, 'execute'])->name('analyze.execute');
            });

            Route::middleware(['role:admin_yayasan'])->group(function () {
                Route::get('konfigurasi', [RiskConfigurationController::class, 'index'])->name('config.index');
                Route::post('konfigurasi/normalisasi', [RiskConfigurationController::class, 'updateNormalization'])->name('config.normalization');
                Route::post('konfigurasi/adopsi-ahp', [RiskConfigurationController::class, 'adoptAhpWeights'])->name('config.adopt-ahp');
            });
        });

    // Modul Alumni Admin & Sekolah (Tahap 9)
    Route::prefix('kelola-alumni')
        ->name('alumni-admin.')
        ->group(function () {
            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('/', [AlumniManagementController::class, 'index'])->name('index');
                Route::post('sinkronkan-mdm', [AlumniManagementController::class, 'syncMdm'])->name('sync-mdm');
                Route::get('tambah', [AlumniManagementController::class, 'create'])->name('create');
                Route::post('/', [AlumniManagementController::class, 'store'])->name('store');
                Route::post('konversi-siswa/{student}', [AlumniManagementController::class, 'convertStudent'])->name('convert-student');
                Route::get('export', [AlumniManagementController::class, 'export'])->name('export');
                Route::post('pengajuan-perubahan/{changeRequest}', [AlumniManagementController::class, 'reviewProfileChange'])->name('profile-changes.review');

                Route::get('legalisasi', [LegalizationAdminController::class, 'index'])->name('legalization.index');
                Route::get('legalisasi/{legalizationRequest}', [LegalizationAdminController::class, 'show'])->name('legalization.show');
                Route::post('legalisasi/{legalizationRequest}/proses', [LegalizationAdminController::class, 'process'])->name('legalization.process');

                Route::get('tracer-study', [TracerStudyAdminController::class, 'index'])->name('tracer.index');
            });

            Route::middleware(['role:admin_yayasan'])->group(function () {
                Route::get('jenis-dokumen', [LegalizationAdminController::class, 'documentTypes'])->name('document-types.index');
                Route::post('jenis-dokumen', [LegalizationAdminController::class, 'storeDocumentType'])->name('document-types.store');
                Route::patch('jenis-dokumen/{documentType}/toggle', [LegalizationAdminController::class, 'toggleDocumentType'])->name('document-types.toggle');

                Route::get('tracer-study/buat', [TracerStudyAdminController::class, 'create'])->name('tracer.create');
                Route::post('tracer-study', [TracerStudyAdminController::class, 'store'])->name('tracer.store');
                Route::patch('tracer-study/{period}/toggle', [TracerStudyAdminController::class, 'toggleActive'])->name('tracer.toggle');
                Route::patch('tracer-study/{period}/responden/{response}/revisi', [TracerStudyAdminController::class, 'grantRevision'])->name('tracer.grant-revision');
            });

            Route::middleware(['role:admin_yayasan,admin_sekolah'])->group(function () {
                Route::get('tracer-study/{period}', [TracerStudyAdminController::class, 'show'])->name('tracer.show');

                Route::get('{alumnus}', [AlumniManagementController::class, 'show'])->name('show');
                Route::get('{alumnus}/edit', [AlumniManagementController::class, 'edit'])->name('edit');
                Route::put('{alumnus}', [AlumniManagementController::class, 'update'])->name('update');

                Route::post('{alumnus}/akun', [AlumniAccountController::class, 'store'])->name('account.store');
                Route::patch('{alumnus}/akun/toggle', [AlumniAccountController::class, 'toggleActive'])->name('account.toggle');
                Route::post('{alumnus}/akun/reset-password', [AlumniAccountController::class, 'resetPassword'])->name('account.reset-password');
            });
        });

    // Unduhan dokumen legalisasi privat (otorisasi per policy)
    Route::middleware(['role:admin_yayasan,admin_sekolah,alumni'])
        ->get('legalisasi-file/{legalizationRequest}/{kind}', [AlumniLegalizationController::class, 'downloadFile'])
        ->whereIn('kind', ['supporting', 'result'])
        ->name('legalization.file');

    Route::middleware(['role:alumni'])
        ->prefix('alumni')
        ->name('alumni.')
        ->group(function () {
            Route::get('dashboard', [AlumniDashboardController::class, 'index'])->name('dashboard');
            Route::get('data/{alumnus}', [AlumniDashboardController::class, 'showAlumnus'])->name('show');
            Route::get('profil', [AlumniDashboardController::class, 'editProfile'])->name('profile.edit');
            Route::patch('profil', [AlumniDashboardController::class, 'updateProfile'])->name('profile.update');
            Route::post('profil/ajukan-perubahan', [AlumniDashboardController::class, 'requestProfileChange'])->name('profile.request-change');
            Route::get('legalisasi', [AlumniLegalizationController::class, 'index'])->name('legalization');
            Route::post('legalisasi', [AlumniLegalizationController::class, 'store'])->name('legalization.store');
            Route::get('legalisasi/{legalizationRequest}', [AlumniLegalizationController::class, 'show'])->name('legalization.show');
            Route::get('tracer-study', [AlumniTracerStudyController::class, 'index'])->name('tracer-study');
            Route::get('tracer-study/{period}', [AlumniTracerStudyController::class, 'show'])->name('tracer-study.show');
            Route::post('tracer-study/{period}/kirim', [AlumniTracerStudyController::class, 'submit'])->name('tracer-study.submit');
        });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
