<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AhpAssessment;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;
use App\Models\EducationUnit;
use App\Models\User;
use App\Services\AhpCalculationService;
use App\Services\AhpWeightResolverService;
use Database\Seeders\AhpSetupSeeder;
use Database\Seeders\EducationUnitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

class AhpManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            EducationUnitSeeder::class,
            AhpSetupSeeder::class,
        ]);
    }

    public function test_ahp_calculation_mathematics_reciprocal_normalization_ci_and_cr(): void
    {
        /** @var AhpCalculationService $service */
        $service = app(AhpCalculationService::class);

        // 1. Uniform importance => weights 0.25 each, lambda_max = 4, CI = 0, CR = 0
        $uniformBuilt = $service->buildMatrixFromComparisons([
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
        ]);
        $uniformResult = $service->calculateFromMatrix($uniformBuilt['matrix']);

        $this->assertEqualsWithDelta(1.0, $uniformResult['weights_sum'], 1e-8);
        $this->assertEqualsWithDelta(4.0, $uniformResult['lambda_max'], 1e-8);
        $this->assertEqualsWithDelta(0.0, $uniformResult['consistency_index'], 1e-8);
        $this->assertSame(0.90, $uniformResult['random_index']);
        $this->assertEqualsWithDelta(0.0, $uniformResult['consistency_ratio'], 1e-8);
        $this->assertTrue($uniformResult['is_consistent']);

        // 2. Consistent non-trivial pairwise judgments
        $consistentBuilt = $service->buildMatrixFromComparisons([
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 3],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 5],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 7],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 3],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 5],
            ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 3],
        ]);

        // Verify reciprocals in built 4x4 matrix
        $matrix = $consistentBuilt['matrix'];
        $this->assertCount(4, $matrix);
        $this->assertEqualsWithDelta(1.0, $matrix[0][0], 1e-9);
        $this->assertEqualsWithDelta(3.0, $matrix[0][1], 1e-9);
        $this->assertEqualsWithDelta(1.0 / 3.0, $matrix[1][0], 1e-9);
        $this->assertEqualsWithDelta(1.0 / 7.0, $matrix[3][0], 1e-9);

        $consistentResult = $service->calculateFromMatrix($matrix);
        $this->assertEqualsWithDelta(1.0, $consistentResult['weights_sum'], 1e-8);
        $this->assertGreaterThan(4.0, $consistentResult['lambda_max']);
        $expectedCi = ($consistentResult['lambda_max'] - 4.0) / 3.0;
        $expectedCr = $expectedCi / 0.90;
        $this->assertEqualsWithDelta($expectedCi, $consistentResult['consistency_index'], 1e-9);
        $this->assertEqualsWithDelta($expectedCr, $consistentResult['consistency_ratio'], 1e-9);
        $this->assertLessThanOrEqual(0.10, $consistentResult['consistency_ratio']);
        $this->assertTrue($consistentResult['is_consistent']);

        // Strict ordering C1 > C2 > C3 > C4
        $w = $consistentResult['priority_weights'];
        $this->assertGreaterThan($w[1], $w[0]);
        $this->assertGreaterThan($w[2], $w[1]);
        $this->assertGreaterThan($w[3], $w[2]);

        // 3. Matrix integrity checks reject invalid dimensions, diagonal != 1, and non-reciprocal entries
        $this->expectException(InvalidArgumentException::class);
        $service->calculateFromMatrix([
            [1, 3, 5, 7],
            [1, 1, 3, 5], // invalid reciprocal: (0,1)=3 but (1,0)=1
            [1 / 5, 1 / 3, 1, 3],
            [1 / 7, 1 / 5, 1 / 3, 1],
        ]);
    }

    public function test_inconsistent_matrix_is_flagged_not_auto_modified_and_version_history_is_preserved(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $evalSd = AhpEvaluator::query()->where('code', 'KEPSEK_SD')->firstOrFail();

        // Incomplete matrix (< 6 pairs) is rejected
        $this->actingAs($adminYayasan)
            ->post(route('ahp.store', $evalSd->id), [
                'assessment_date' => '2026-12-03',
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 3],
                ],
            ])
            ->assertSessionHasErrors('comparisons');
        $this->assertDatabaseCount('ahp_assessments', 0);

        // Deliberately contradictory cyclic matrix: C1 >> C2 (9), C2 >> C3 (9), C3 >> C1 (9) => CR > 0.10
        $this->actingAs($adminYayasan)
            ->post(route('ahp.store', $evalSd->id), [
                'evaluator_name' => 'Kepala SD Uji',
                'assessment_date' => '2026-12-03',
                'notes' => 'Data uji ketidakkonsistenan',
                'is_test_data' => true,
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 9],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'right', 'saaty_scale' => 9],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 9],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                    ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $v1 = AhpAssessment::query()->where('ahp_evaluator_id', $evalSd->id)->where('version_number', 1)->firstOrFail();
        $this->assertFalse($v1->is_consistent);
        $this->assertGreaterThan(0.10, $v1->consistency_ratio);
        $this->assertTrue($v1->is_current);
        $this->assertTrue($v1->is_test_data);

        // Save consistent version 2 => version 1 MUST be retained for audit trail
        $this->actingAs($adminYayasan)
            ->post(route('ahp.store', $evalSd->id), [
                'evaluator_name' => 'Kepala SD Uji',
                'assessment_date' => '2026-12-04',
                'notes' => 'Perbaikan konsistensi',
                'is_test_data' => false,
                'comparisons' => [
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 3],
                    ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 4],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 2],
                    ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 3],
                    ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 2],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, AhpAssessment::query()->where('ahp_evaluator_id', $evalSd->id)->count());
        $this->assertFalse($v1->fresh()->is_current);
        $v2 = AhpAssessment::query()->where('ahp_evaluator_id', $evalSd->id)->where('version_number', 2)->firstOrFail();
        $this->assertTrue($v2->is_current);
        $this->assertTrue($v2->is_consistent);
    }

    public function test_evaluators_stored_separately_pending_methodology_and_five_role_rbac(): void
    {
        $sd = EducationUnit::query()->where('code', 'SD')->firstOrFail();
        $smp = EducationUnit::query()->where('code', 'SMP')->firstOrFail();
        $sma = EducationUnit::query()->where('code', 'SMA')->firstOrFail();

        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $adminSd = User::factory()->withRole(UserRole::ADMIN_SEKOLAH, $sd)->create();
        $guru = User::factory()->withRole(UserRole::GURU, $smp)->create();
        $siswa = User::factory()->withRole(UserRole::SISWA, $sma)->create();
        $alumni = User::factory()->withRole(UserRole::ALUMNI, $sma)->create();

        $evalSd = AhpEvaluator::query()->where('code', 'KEPSEK_SD')->firstOrFail();
        $evalSmp = AhpEvaluator::query()->where('code', 'KEPSEK_SMP')->firstOrFail();

        $validComparisons = [
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 3],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 5],
            ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 7],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 3],
            ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 5],
            ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 3],
        ];

        $this->actingAs($adminYayasan)->post(route('ahp.store', $evalSd->id), [
            'assessment_date' => '2026-12-03',
            'comparisons' => $validComparisons,
        ])->assertRedirect();

        $this->actingAs($adminYayasan)->post(route('ahp.store', $evalSmp->id), [
            'assessment_date' => '2026-12-03',
            'comparisons' => [
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
                ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'equal', 'saaty_scale' => 1],
            ],
        ])->assertRedirect();

        // Separate evaluator assessments & combined weights remain pending until methodology is chosen
        /** @var AhpWeightResolverService $resolver */
        $resolver = app(AhpWeightResolverService::class);
        $status = $resolver->getStatusForRiskScoring();
        $this->assertFalse($status['ready']);
        $this->assertSame('pending_methodology', $status['status']);
        $this->assertNull($status['weights']);

        // Admin Yayasan sees all 3 evaluators on recap page
        $this->actingAs($adminYayasan)
            ->get(route('ahp.recap'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ahp/recap')
                ->has('evaluators', 3)
                ->where('riskScoringStatus.ready', false)
            );

        // Admin Sekolah SD can read SD evaluator only, forbidden on SMP evaluator and forbidden from editing
        $this->actingAs($adminSd)->get(route('ahp.index'))->assertOk();
        $this->actingAs($adminSd)->get(route('ahp.results', $evalSd->id))->assertOk();
        $this->actingAs($adminSd)->get(route('ahp.results', $evalSmp->id))->assertForbidden();
        $this->actingAs($adminSd)->get(route('ahp.input', $evalSd->id))->assertForbidden();
        $this->actingAs($adminSd)->post(route('ahp.store', $evalSd->id), [
            'assessment_date' => '2026-12-03',
            'comparisons' => $validComparisons,
        ])->assertForbidden();

        // Guru, Siswa, and Alumni are blocked from AHP endpoints
        foreach ([$guru, $siswa, $alumni] as $blockedUser) {
            $this->actingAs($blockedUser)->get(route('ahp.index'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('ahp.recap'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('ahp.input', $evalSd->id))->assertForbidden();
            $this->actingAs($blockedUser)->post(route('ahp.store', $evalSd->id), [
                'assessment_date' => '2026-12-03',
                'comparisons' => $validComparisons,
            ])->assertForbidden();
        }

        // Verify WeightResolver rejects adopted config if source is inconsistent or test data
        $sdAssess = AhpAssessment::query()->where('ahp_evaluator_id', $evalSd->id)->firstOrFail();
        $sdAssess->update(['is_test_data' => true]);

        AhpFinalConfiguration::create([
            'status' => 'adopted',
            'combination_method' => 'test_check',
            'source_assessment_ids' => [$sdAssess->id],
            'adopted_weights' => ['C1' => 0.4, 'C2' => 0.3, 'C3' => 0.2, 'C4' => 0.1],
        ]);
        $this->assertFalse($resolver->getStatusForRiskScoring()['ready']);
    }

    public function test_ahp_index_exposes_local_db_records_and_semester_decline_recap(): void
    {
        $adminYayasan = User::factory()->withRole(UserRole::ADMIN_YAYASAN)->create();
        $sd = EducationUnit::query()->where('code', 'SD')->firstOrFail();
        $evalSd = AhpEvaluator::query()->where('code', 'KEPSEK_SD')->firstOrFail();

        $this->actingAs($adminYayasan)->post(route('ahp.store', $evalSd->id), [
            'assessment_date' => '2026-12-03',
            'comparisons' => [
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C2', 'preferred_side' => 'left', 'saaty_scale' => 3],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 5],
                ['row_criterion_code' => 'C1', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 7],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C3', 'preferred_side' => 'left', 'saaty_scale' => 3],
                ['row_criterion_code' => 'C2', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 5],
                ['row_criterion_code' => 'C3', 'col_criterion_code' => 'C4', 'preferred_side' => 'left', 'saaty_scale' => 3],
            ],
        ])->assertRedirect();

        $assess = AhpAssessment::query()->where('ahp_evaluator_id', $evalSd->id)->where('is_current', true)->firstOrFail();
        $finalConfig = AhpFinalConfiguration::create([
            'status' => 'adopted',
            'combination_method' => 'single_evaluator',
            'source_assessment_ids' => [$assess->id],
            'adopted_weights' => ['C1' => 0.55, 'C2' => 0.25, 'C3' => 0.12, 'C4' => 0.08],
            'configured_by' => $adminYayasan->id,
            'configured_at' => now(),
        ]);
        $normConfig = app(\App\Services\RiskScoringService::class)->resolveActiveNormalizationConfig();

        $year = \App\Models\AcademicYear::create([
            'name' => '2026/2027',
            'is_active' => true,
        ]);
        $sem = \App\Models\Semester::create([
            'academic_year_id' => $year->id,
            'type' => 'ganjil',
            'name' => 'Ganjil 2026/2027',
            'is_active' => true,
        ]);
        $classroom = \App\Models\Classroom::create([
            'education_unit_id' => $sd->id,
            'academic_year_id' => $year->id,
            'academic_year' => $year->name,
            'name' => 'Kelas 6A',
        ]);
        $student = \App\Models\Student::create([
            'education_unit_id' => $sd->id,
            'classroom_id' => $classroom->id,
            'entry_academic_year_id' => $year->id,
            'nis' => '260099',
            'full_name' => 'Siswa Uji Penurunan',
            'status' => 'aktif',
        ]);
        $run = \App\Models\RiskAnalysisRun::create([
            'scope_type' => 'foundation',
            'academic_year_id' => $year->id,
            'semester_id' => $sem->id,
            'ahp_final_configuration_id' => $finalConfig->id,
            'risk_normalization_config_id' => $normConfig->id,
            'ahp_weights_snapshot' => ['C1' => 0.55, 'C2' => 0.25, 'C3' => 0.12, 'C4' => 0.08],
            'normalization_snapshot' => [],
            'total_targeted' => 1,
            'completed_count' => 1,
            'incomplete_count' => 0,
            'analyzed_by' => $adminYayasan->id,
            'analyzed_at' => now(),
        ]);
        \App\Models\StudentRiskAssessment::create([
            'risk_analysis_run_id' => $run->id,
            'student_id' => $student->id,
            'education_unit_id' => $sd->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'semester_id' => $sem->id,
            'version_number' => 1,
            'is_current' => true,
            'analysis_status' => 'completed',
            'c1_value' => 62.0,
            'c2_value' => 11.5,
            'c3_value' => 50.0,
            'c4_value' => 80.0,
            'w1_value' => 0.55,
            'w2_value' => 0.25,
            'w3_value' => 0.12,
            'w4_value' => 0.08,
            'risk_score' => 0.72,
            'risk_category' => 'tinggi',
            'analyzed_by' => $adminYayasan->id,
            'analyzed_at' => now(),
        ]);

        $this->actingAs($adminYayasan)
            ->get(route('ahp.index', ['tab' => 'recap', 'academic_year_id' => $year->id, 'semester_id' => $sem->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ahp/index')
                ->has('criteria', 4)
                ->has('evaluators', 3)
                ->has('finalConfigurations', 1)
                ->has('semesterSummaries', 1)
                ->has('semesterDeclineRecords', 1)
                ->where('semesterSummaries.0.declined_count', 1)
                ->where('semesterDeclineRecords.0.c2_value', 11.5)
            );
    }
}
