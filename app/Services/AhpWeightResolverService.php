<?php

namespace App\Services;

use App\Models\AhpAssessment;
use App\Models\AhpEvaluator;
use App\Models\AhpFinalConfiguration;

class AhpWeightResolverService
{
    /**
     * Antarmuka resmi persiapan Tahap 11 (Risk Scoring) untuk mengambil bobot kriteria C1-C4.
     * Menjamin hanya bobot yang sah, konsisten (CR <= 0.10), bukan data uji, dan telah ditetapkan
     * berdasarkan metodologi penelitian yang dapat digunakan.
     *
     * @return array<string, mixed>
     */
    public function getStatusForRiskScoring(): array
    {
        $config = AhpFinalConfiguration::query()->latest('id')->first();

        if ($config === null || $config->status !== 'adopted' || empty($config->adopted_weights)) {
            return [
                'ready' => false,
                'status' => 'pending_methodology',
                'message' => 'Bobot final gabungan tiga evaluator belum ditetapkan karena metode penggabungan menunggu ketetapan metodologi penelitian.',
                'weights' => null,
                'configuration' => $config,
            ];
        }

        $sourceIds = (array) ($config->source_assessment_ids ?? []);
        if ($sourceIds === []) {
            return [
                'ready' => false,
                'status' => 'invalid_sources',
                'message' => 'Konfigurasi bobot final tidak memiliki referensi penilaian sumber yang valid.',
                'weights' => null,
                'configuration' => $config,
            ];
        }

        $assessments = AhpAssessment::query()->whereIn('id', $sourceIds)->get();
        $allValidAndConsistent = $assessments->count() === count($sourceIds)
            && $assessments->every(fn (AhpAssessment $a): bool => $a->is_consistent && ! $a->is_test_data);

        if (! $allValidAndConsistent) {
            return [
                'ready' => false,
                'status' => 'inconsistent_or_test_source',
                'message' => 'Sebagian penilaian sumber tidak konsisten (CR > 0,10) atau bertanda data uji sehingga tidak dapat dipakai untuk Risk Scoring.',
                'weights' => null,
                'configuration' => $config,
            ];
        }

        return [
            'ready' => true,
            'status' => 'adopted',
            'message' => 'Bobot AHP telah ditetapkan secara sah dan siap digunakan oleh modul Risk Scoring.',
            'weights' => $config->adopted_weights,
            'combination_method' => $config->combination_method,
            'configuration' => $config,
        ];
    }

    /**
     * Ringkasan kesiapan ketiga evaluator wawancara (Kepala Sekolah SD, SMP, SMA).
     *
     * @return array<string, mixed>
     */
    public function getEvaluatorsReadinessSummary(): array
    {
        $evaluators = AhpEvaluator::query()
            ->with(['currentAssessment', 'educationUnit:id,code,name'])
            ->orderBy('id')
            ->get();

        $totalEvaluators = $evaluators->count();
        $completedCount = $evaluators->filter(fn (AhpEvaluator $e): bool => $e->currentAssessment !== null)->count();
        $consistentRealCount = $evaluators->filter(
            fn (AhpEvaluator $e): bool => $e->currentAssessment !== null
                && $e->currentAssessment->is_consistent
                && ! $e->currentAssessment->is_test_data
        )->count();

        return [
            'total_evaluators' => $totalEvaluators,
            'completed_count' => $completedCount,
            'consistent_real_count' => $consistentRealCount,
            'evaluators' => $evaluators,
        ];
    }
}
