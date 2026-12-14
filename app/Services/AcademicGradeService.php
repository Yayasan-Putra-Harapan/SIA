<?php

namespace App\Services;

use App\Models\EducationUnit;
use App\Models\Grade;
use App\Models\GradeScale;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectKkm;
use App\Models\TeacherAssignment;
use App\Services\MasterData\MdmRepository;

class AcademicGradeService
{
    public function __construct(private readonly MdmRepository $mdmRepository) {}
    /**
     * @return array{min: float, max: float, description: string|null}
     */
    public function resolveScaleForUnit(int $educationUnitId): array
    {
        $scale = GradeScale::query()
            ->where('education_unit_id', $educationUnitId)
            ->first()
            ?? GradeScale::query()->whereNull('education_unit_id')->first();

        return [
            'min' => $scale ? (float) $scale->min_score : 0.0,
            'max' => $scale ? (float) $scale->max_score : 100.0,
            'description' => $scale?->description,
        ];
    }

    public function resolveKkm(Subject $subject, int $academicYearId): float
    {
        $periodKkm = SubjectKkm::query()
            ->where('subject_id', $subject->id)
            ->where('academic_year_id', $academicYearId)
            ->value('kkm');

        return $periodKkm !== null ? (float) $periodKkm : (float) $subject->default_kkm;
    }

    public function isPassed(float $finalScore, float $kkm): bool
    {
        return $finalScore >= $kkm;
    }

    /**
     * Hitung ringkasan nilai satu semester untuk Kriteria 1 (Rata-rata nilai akademik).
     * Nilai yang belum diinput TIDAK pernah dianggap 0.
     *
     * @return array<string, mixed>
     */
    public function calculateStudentSemesterSummary(Student $student, int $academicYearId, int $semesterId): array
    {
        $grades = Grade::query()
            ->with(['subject:id,code,name', 'classroom:id,name,academic_year'])
            ->where('student_id', $student->id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester_id', $semesterId)
            ->orderBy('subject_id')
            ->get();

        // Tentukan jumlah mata pelajaran yang diharapkan berdasarkan penugasan kelas atau mapel aktif unit
        $expectedSubjectsCount = 0;
        if ($this->mdmRepository->isLiveMode()) {
            if ($student->classroom_id !== null) {
                $expectedSubjectsCount = $this->mdmRepository->teacherAssignments()
                    ->where('classroom_id', (int) $student->classroom_id)
                    ->pluck('subject_id')
                    ->unique()
                    ->count();
            }

            if ($expectedSubjectsCount === 0) {
                $expectedSubjectsCount = $this->mdmRepository->subjects()
                    ->where('education_unit_id', (int) $student->education_unit_id)
                    ->where('is_active', true)
                    ->count();
            }
        } else {
            if ($student->classroom_id !== null) {
                $expectedSubjectsCount = TeacherAssignment::query()
                    ->where('classroom_id', $student->classroom_id)
                    ->distinct('subject_id')
                    ->count('subject_id');
            }

            if ($expectedSubjectsCount === 0) {
                $expectedSubjectsCount = Subject::query()
                    ->where('education_unit_id', $student->education_unit_id)
                    ->where('is_active', true)
                    ->count();
            }
        }

        $gradedCount = $grades->count();
        $passedCount = $grades->where('is_passed', true)->count();
        $failedCount = $gradedCount - $passedCount;

        // Jangan membulatkan terlalu awal; hitung presisi penuh lalu bulatkan 2 desimal pada hasil akhir
        $averageScore = $gradedCount > 0
            ? round((float) $grades->sum('final_score') / $gradedCount, 2)
            : null;

        $isComplete = $gradedCount > 0 && ($expectedSubjectsCount === 0 || $gradedCount >= $expectedSubjectsCount);

        return [
            'grades' => $grades,
            'graded_count' => $gradedCount,
            'expected_subjects_count' => max($expectedSubjectsCount, $gradedCount),
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
            'average_score' => $averageScore,
            'is_complete' => $isComplete,
            'completeness_status' => $gradedCount === 0
                ? 'empty'
                : ($isComplete ? 'complete' : 'incomplete'),
        ];
    }

    /**
     * Persiapan data Kriteria 2 (Penurunan rata-rata nilai antarsemester).
     * Bila salah satu semester belum lengkap/tidak ada, tandai 'incomplete' dan JANGAN isi 0.
     *
     * @return array<string, mixed>
     */
    public function compareStudentSemesters(
        Student $student,
        int $currentAcademicYearId,
        int $currentSemesterId,
        ?int $previousAcademicYearId,
        ?int $previousSemesterId
    ): array {
        $currentSummary = $this->calculateStudentSemesterSummary($student, $currentAcademicYearId, $currentSemesterId);

        $student->loadMissing('educationUnit');
        $riskEligible = $student->status === 'aktif'
            && $student->educationUnit !== null
            && EducationUnit::levelSupportsRiskAnalysis($student->educationUnit->level);

        if ($previousAcademicYearId === null || $previousSemesterId === null) {
            return [
                'current' => $currentSummary,
                'previous' => null,
                'is_comparable' => false,
                'data_status' => 'previous_not_selected',
                'decline_amount' => null,
                'delta' => null,
                'risk_analysis_eligible' => $riskEligible,
            ];
        }

        $previousSummary = $this->calculateStudentSemesterSummary($student, $previousAcademicYearId, $previousSemesterId);

        if (
            $currentSummary['average_score'] === null
            || $previousSummary['average_score'] === null
            || ! $currentSummary['is_complete']
            || ! $previousSummary['is_complete']
        ) {
            return [
                'current' => $currentSummary,
                'previous' => $previousSummary,
                'is_comparable' => false,
                'data_status' => 'incomplete',
                'decline_amount' => null,
                'delta' => null,
                'risk_analysis_eligible' => $riskEligible,
            ];
        }

        $currentAvg = (float) $currentSummary['average_score'];
        $previousAvg = (float) $previousSummary['average_score'];
        $delta = round($currentAvg - $previousAvg, 2);
        $declineAmount = $currentAvg < $previousAvg ? round($previousAvg - $currentAvg, 2) : 0.0;

        return [
            'current' => $currentSummary,
            'previous' => $previousSummary,
            'is_comparable' => true,
            'data_status' => 'complete',
            'decline_amount' => $declineAmount,
            'delta' => $delta,
            'risk_analysis_eligible' => $riskEligible,
        ];
    }
}
