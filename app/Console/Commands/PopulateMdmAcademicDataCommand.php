<?php

namespace App\Console\Commands;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\Semester;
use App\Models\Student;
use App\Services\AcademicGradeService;
use App\Services\AhpWeightResolverService;
use App\Services\MasterData\MdmRepository;
use App\Services\ReportCardService;
use App\Services\RiskScoringService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PopulateMdmAcademicDataCommand extends Command
{
    protected $signature = 'mdm:populate-academic
        {--refresh : Timpa data nilai & absensi MDM sebelumnya untuk seluruh siswa aktif}
        {--skip-risk : Lewati eksekusi ulang Risk Scoring setelah pengisian}';

    protected $description = 'Isi data nilai akademik, presensi awal, rapor terbit, dan risk scoring untuk seluruh siswa/user MDM.';

    public function handle(
        MdmRepository $mdm,
        AcademicGradeService $gradeService,
        ReportCardService $reportCardService,
        RiskScoringService $riskService,
        AhpWeightResolverService $weightResolver
    ): int {
        if (! $mdm->isLiveMode()) {
            $this->error('Mode MDM live tidak aktif. Pastikan MASTER_DATA_API_BASE_URL dan MASTER_DATA_API_TOKEN terisi.');

            return self::FAILURE;
        }

        $mdm->clearCache();

        $academicYears = $mdm->academicYears();
        /** @var AcademicYear|null $currentYear */
        $currentYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->sortByDesc('name')->first();
        if ($currentYear === null) {
            $this->error('Tahun ajaran di MDM belum tersedia.');

            return self::FAILURE;
        }

        /** @var Semester|null $currentSem */
        $currentSem = $currentYear->semesters->firstWhere('is_active', true) ?? $currentYear->semesters->first();
        if ($currentSem === null) {
            $this->error('Semester aktif di MDM belum tersedia.');

            return self::FAILURE;
        }

        $prevSem = $riskService->resolvePreviousSemester((int) $currentYear->id, (int) $currentSem->id);
        $prevYearId = $prevSem ? (int) $prevSem->academic_year_id : null;

        $actor = $mdm->users()->first(fn ($u) => $u->role?->name === 'admin_yayasan')
            ?? $mdm->users()->first();
        if ($actor === null) {
            $this->error('Tidak ada pengguna admin dari MDM untuk pencatat data.');

            return self::FAILURE;
        }

        $students = $mdm->students()
            ->where('status', StudentStatus::AKTIF->value)
            ->sortBy('id')
            ->values();

        if ($students->isEmpty()) {
            $this->warn('Tidak ada siswa aktif di MDM.');

            return self::SUCCESS;
        }

        $subjectsByUnit = $mdm->subjects()->where('is_active', true)->groupBy('education_unit_id');
        $assignmentsByClass = $mdm->teacherAssignments()->groupBy('classroom_id');
        $teachersByUnit = $mdm->teachers()->groupBy('education_unit_id');

        $refresh = (bool) $this->option('refresh');
        $gradesCreated = 0;
        $attendanceCreated = 0;
        $reportsSynced = 0;

        $dates = [];
        $cursor = Carbon::parse('2026-09-07');
        while (count($dates) < 20) {
            if ($cursor->dayOfWeek !== Carbon::SUNDAY) {
                $dates[] = $cursor->toDateString();
            }
            $cursor->addDay();
        }

        DB::transaction(function () use (
            $students,
            $subjectsByUnit,
            $assignmentsByClass,
            $teachersByUnit,
            $currentYear,
            $currentSem,
            $prevYearId,
            $prevSem,
            $actor,
            $gradeService,
            $reportCardService,
            $dates,
            $refresh,
            &$gradesCreated,
            &$attendanceCreated,
            &$reportsSynced
        ): void {
            if ($refresh) {
                $activeIds = $students->pluck('id')->all();
                Grade::query()->whereIn('student_id', $activeIds)->delete();
                Attendance::query()->whereIn('student_id', $activeIds)->delete();
            }

            foreach ($students as $index => $student) {
                /** @var Student $student */
                $unit = $student->educationUnit;
                if ($unit === null) {
                    continue;
                }

                // Tentukan profil siswa secara deterministik agar tiap kelas memiliki variasi Aman, Warning, Bahaya
                $mod = $index % 6;
                $profile = match ($mod) {
                    0 => 'bahaya',
                    1, 2 => 'warning',
                    default => 'aman',
                };

                $unitSubjects = $subjectsByUnit->get((int) $unit->id, collect());
                $classAssignments = $student->classroom_id
                    ? $assignmentsByClass->get((int) $student->classroom_id, collect())
                    : collect();

                $assignedSubIds = $classAssignments->pluck('subject_id')->unique()->all();
                $targetSubjects = $assignedSubIds !== []
                    ? $unitSubjects->whereIn('id', $assignedSubIds)->values()
                    : $unitSubjects->values();

                if ($targetSubjects->isEmpty()) {
                    $targetSubjects = $unitSubjects->values();
                }
                if ($targetSubjects->isEmpty()) {
                    continue;
                }

                $unitTeacherId = $teachersByUnit->get((int) $unit->id, collect())->first()?->id;
                $classroomId = $student->classroom_id;

                foreach ($targetSubjects as $subIdx => $subject) {
                    $kkm = $gradeService->resolveKkm($subject, (int) $currentYear->id);

                    // Semester sebelumnya (jika ada) -> memberi baseline perbandingan C2
                    if ($prevSem !== null && $prevYearId !== null) {
                        $prevScore = match ($profile) {
                            'bahaya' => (float) max(65, min(95, $kkm + 4 + (($index + $subIdx) % 5))),
                            'warning' => (float) max(68, min(95, $kkm + 3 + (($index + $subIdx) % 4))),
                            default => (float) max(75, min(96, $kkm + 8 + (($index + $subIdx) % 7))),
                        };

                        $prevExists = Grade::query()
                            ->where('student_id', $student->id)
                            ->where('subject_id', $subject->id)
                            ->where('academic_year_id', $prevYearId)
                            ->where('semester_id', (int) $prevSem->id)
                            ->exists();

                        if (! $prevExists) {
                            Grade::create([
                                'student_id' => $student->id,
                                'education_unit_id' => (int) $unit->id,
                                'classroom_id' => $classroomId,
                                'subject_id' => $subject->id,
                                'teacher_id' => $classAssignments->firstWhere('subject_id', $subject->id)?->teacher_id ?? $unitTeacherId,
                                'academic_year_id' => $prevYearId,
                                'semester_id' => (int) $prevSem->id,
                                'final_score' => $prevScore,
                                'kkm_snapshot' => $kkm,
                                'is_passed' => $prevScore >= $kkm,
                                'notes' => 'Nilai semester sebelumnya (sinkronisasi data MDM).',
                                'created_by' => $actor->id,
                                'updated_by' => $actor->id,
                            ]);
                            $gradesCreated++;
                        }
                    }

                    // Semester berjalan -> nilai bervariasi untuk rapor & analisis risiko
                    $currentScore = match ($profile) {
                        'bahaya' => (float) max(50, $kkm - 15 + (($index + $subIdx) % 7)),
                        'warning' => $subIdx < 2
                            ? (float) max(58, $kkm - 5 + ($subIdx * 2))
                            : (float) max($kkm, min(92, $kkm + 2 + (($index + $subIdx) % 4))),
                        default => (float) min(97, max($kkm + 6, $kkm + 9 + (($index + $subIdx) % 8))),
                    };

                    $currExists = Grade::query()
                        ->where('student_id', $student->id)
                        ->where('subject_id', $subject->id)
                        ->where('academic_year_id', (int) $currentYear->id)
                        ->where('semester_id', (int) $currentSem->id)
                        ->exists();

                    if (! $currExists) {
                        $notes = $currentScore >= $kkm + 10
                            ? 'Sangat baik dalam memahami dan menerapkan kompetensi mata pelajaran.'
                            : ($currentScore >= $kkm
                                ? 'Memenuhi ketuntasan belajar minimal dengan cukup baik.'
                                : 'Memerlukan pendampingan dan penguatan pada kompetensi dasar.');

                        Grade::create([
                            'student_id' => $student->id,
                            'education_unit_id' => (int) $unit->id,
                            'classroom_id' => $classroomId,
                            'subject_id' => $subject->id,
                            'teacher_id' => $classAssignments->firstWhere('subject_id', $subject->id)?->teacher_id ?? $unitTeacherId,
                            'academic_year_id' => (int) $currentYear->id,
                            'semester_id' => (int) $currentSem->id,
                            'final_score' => $currentScore,
                            'kkm_snapshot' => $kkm,
                            'is_passed' => $currentScore >= $kkm,
                            'notes' => $notes,
                            'created_by' => $actor->id,
                            'updated_by' => $actor->id,
                        ]);
                        $gradesCreated++;
                    }
                }

                // Pastikan ada presensi valid untuk semester berjalan (hingga API SIA aktif penuh)
                $existingAttCount = Attendance::query()
                    ->where('student_id', $student->id)
                    ->where('academic_year_id', (int) $currentYear->id)
                    ->where('semester_id', (int) $currentSem->id)
                    ->count();

                if ($existingAttCount === 0 && $classroomId !== null) {
                    $absentDays = match ($profile) {
                        'bahaya' => 5, // 75% hadir
                        'warning' => 3, // 85% hadir
                        default => 1,   // 95% hadir
                    };

                    foreach ($dates as $dayIdx => $dateStr) {
                        $session = AttendanceSession::firstOrCreate(
                            [
                                'classroom_id' => $classroomId,
                                'attendance_date' => $dateStr,
                                'session_type' => 'harian',
                            ],
                            [
                                'education_unit_id' => (int) $unit->id,
                                'academic_year_id' => (int) $currentYear->id,
                                'semester_id' => (int) $currentSem->id,
                                'teacher_id' => $unitTeacherId,
                                'created_by' => $actor->id,
                            ]
                        );

                        $status = AttendanceStatus::HADIR->value;
                        if ($dayIdx < $absentDays) {
                            $status = match ($dayIdx % 3) {
                                0 => AttendanceStatus::ALPA->value,
                                1 => AttendanceStatus::SAKIT->value,
                                default => AttendanceStatus::IZIN->value,
                            };
                        }

                        Attendance::create([
                            'attendance_session_id' => $session->id,
                            'student_id' => $student->id,
                            'education_unit_id' => (int) $unit->id,
                            'classroom_id' => $classroomId,
                            'academic_year_id' => (int) $currentYear->id,
                            'semester_id' => (int) $currentSem->id,
                            'teacher_id' => $unitTeacherId,
                            'attendance_date' => $dateStr,
                            'status' => $status,
                            'notes' => $status === AttendanceStatus::HADIR->value ? null : 'Catatan presensi semester berjalan',
                            'recorded_by' => $actor->id,
                        ]);
                        $attendanceCreated++;
                    }
                }

                // Render otomatis rapor resmi siswa agar langsung siap dibuka oleh Admin/Guru/Siswa
                if ($reportCardService->syncAfterGradeChange(
                    (int) $student->id,
                    (int) $currentYear->id,
                    (int) $currentSem->id,
                    $actor,
                    autoPublishWhenReady: true
                ) !== null) {
                    $reportsSynced++;
                }
            }
        });

        $this->info("Selesai sinkronisasi data MDM: {$gradesCreated} nilai ditambahkan, {$attendanceCreated} presensi ditambahkan, {$reportsSynced} rapor dirender/diterbitkan.");

        if (! $this->option('skip-risk')) {
            $ahpStatus = $weightResolver->getStatusForRiskScoring();
            if ($ahpStatus['ready']) {
                $eligible = $students->filter(fn (Student $s): bool => $s->educationUnit !== null && EducationUnit::levelSupportsRiskAnalysis($s->educationUnit->level))->values();
                if ($eligible->isNotEmpty()) {
                    $run = $riskService->executeAnalysis(
                        $eligible,
                        (int) $currentYear->id,
                        (int) $currentSem->id,
                        $actor,
                        ['scope_type' => 'yayasan']
                    );
                    $this->info("Analisis risiko selesai: {$run->completed_count} selesai, {$run->incomplete_count} data belum lengkap.");
                }
            } else {
                $this->warn('Analisis risiko belum dijalankan karena bobot AHP belum siap: ' . $ahpStatus['message']);
            }
        }

        return self::SUCCESS;
    }
}
