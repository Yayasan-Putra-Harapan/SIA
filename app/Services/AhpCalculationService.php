<?php

namespace App\Services;

use InvalidArgumentException;

class AhpCalculationService
{
    public const CRITERIA_COUNT = 4;

    public const RANDOM_INDEX = 0.90;

    public const CONSISTENCY_THRESHOLD = 0.10;

    /**
     * @var list<string>
     */
    public const CRITERIA_CODES = ['C1', 'C2', 'C3', 'C4'];

    /**
     * @var list<array{0: string, 1: string}>
     */
    public const REQUIRED_PAIRS = [
        ['C1', 'C2'],
        ['C1', 'C3'],
        ['C1', 'C4'],
        ['C2', 'C3'],
        ['C2', 'C4'],
        ['C3', 'C4'],
    ];

    /**
     * @return array<int, string>
     */
    public static function saatyScaleDescriptions(): array
    {
        return [
            1 => 'Sama penting',
            2 => 'Nilai antara 1 dan 3',
            3 => 'Sedikit lebih penting',
            4 => 'Nilai antara 3 dan 5',
            5 => 'Lebih penting',
            6 => 'Nilai antara 5 dan 7',
            7 => 'Sangat lebih penting',
            8 => 'Nilai antara 7 dan 9',
            9 => 'Mutlak lebih penting',
        ];
    }

    /**
     * Bentuk matriks perbandingan berpasangan 4x4 dan catatan pasangan dari input 6 pasangan upper-triangle.
     *
     * @param  array<int, array<string, mixed>>  $comparisons
     * @return array{matrix: array<int, list<float>>, pairs: list<array<string, mixed>>}
     */
    public function buildMatrixFromComparisons(array $comparisons): array
    {
        $indexByCode = array_flip(self::CRITERIA_CODES);
        $matrix = [
            [1.0, 0.0, 0.0, 0.0],
            [0.0, 1.0, 0.0, 0.0],
            [0.0, 0.0, 1.0, 0.0],
            [0.0, 0.0, 0.0, 1.0],
        ];

        $pairsByKey = [];
        foreach ($comparisons as $entry) {
            $rowCode = (string) ($entry['row_criterion_code'] ?? '');
            $colCode = (string) ($entry['col_criterion_code'] ?? '');
            $scale = (int) ($entry['saaty_scale'] ?? 0);
            $preferredSide = (string) ($entry['preferred_side'] ?? 'equal');

            if (! isset($indexByCode[$rowCode], $indexByCode[$colCode]) || $rowCode === $colCode) {
                throw new InvalidArgumentException("Pasangan kriteria tidak valid: {$rowCode} vs {$colCode}.");
            }
            if ($scale < 1 || $scale > 9) {
                throw new InvalidArgumentException("Skala Saaty harus berada di antara 1 sampai 9.");
            }

            if ($scale === 1) {
                $preferredSide = 'equal';
                $numeric = 1.0;
                $reciprocal = 1.0;
            } elseif ($preferredSide === 'left') {
                $numeric = (float) $scale;
                $reciprocal = 1.0 / $scale;
            } elseif ($preferredSide === 'right') {
                $numeric = 1.0 / $scale;
                $reciprocal = (float) $scale;
            } else {
                throw new InvalidArgumentException("Arah perbandingan tidak valid untuk skala {$scale}.");
            }

            $i = $indexByCode[$rowCode];
            $j = $indexByCode[$colCode];

            $matrix[$i][$j] = $numeric;
            $matrix[$j][$i] = $reciprocal;

            $pairsByKey["{$rowCode}_{$colCode}"] = [
                'row_criterion_code' => $rowCode,
                'col_criterion_code' => $colCode,
                'preferred_side' => $preferredSide,
                'saaty_scale' => $scale,
                'numeric_value' => $numeric,
                'reciprocal_value' => $reciprocal,
            ];
        }

        $orderedPairs = [];
        foreach (self::REQUIRED_PAIRS as [$rowCode, $colCode]) {
            $key = "{$rowCode}_{$colCode}";
            if (! isset($pairsByKey[$key])) {
                throw new InvalidArgumentException("Pasangan perbandingan {$rowCode} terhadap {$colCode} belum diisi.");
            }
            $orderedPairs[] = $pairsByKey[$key];
        }

        return [
            'matrix' => $matrix,
            'pairs' => $orderedPairs,
        ];
    }

    /**
     * Hitung seluruh tahapan Analytical Hierarchy Process (AHP) untuk matriks 4x4.
     * Tidak melakukan pembulatan dini di tengah proses perhitungan.
     *
     * @param  array<int, array<int, float|int>>  $matrix
     * @return array<string, mixed>
     */
    public function calculateFromMatrix(array $matrix): array
    {
        $n = self::CRITERIA_COUNT;

        if (count($matrix) !== $n) {
            throw new InvalidArgumentException('Matriks perbandingan harus berukuran 4 x 4.');
        }

        $floatMatrix = [];
        for ($i = 0; $i < $n; $i++) {
            if (! isset($matrix[$i]) || ! is_array($matrix[$i]) || count($matrix[$i]) !== $n) {
                throw new InvalidArgumentException('Setiap baris matriks perbandingan harus berisi 4 nilai.');
            }
            $floatMatrix[$i] = [];
            for ($j = 0; $j < $n; $j++) {
                $val = $matrix[$i][$j] ?? null;
                if (! is_numeric($val) || (float) $val <= 0.0) {
                    throw new InvalidArgumentException("Nilai matriks pada posisi ({$i}, {$j}) harus berupa angka positif.");
                }
                $floatMatrix[$i][$j] = (float) $val;
            }
        }

        for ($i = 0; $i < $n; $i++) {
            if (abs($floatMatrix[$i][$i] - 1.0) > 1e-6) {
                throw new InvalidArgumentException("Nilai diagonal utama matriks pada baris {$i} harus sama dengan 1.");
            }
            for ($j = $i + 1; $j < $n; $j++) {
                $product = $floatMatrix[$i][$j] * $floatMatrix[$j][$i];
                if (abs($product - 1.0) > 1e-4) {
                    throw new InvalidArgumentException("Nilai matriks pada posisi ({$i}, {$j}) dan ({$j}, {$i}) tidak bersifat resiprokal.");
                }
            }
        }

        // 1. Jumlah tiap kolom
        $columnSums = [];
        for ($j = 0; $j < $n; $j++) {
            $sum = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $sum += $floatMatrix[$i][$j];
            }
            $columnSums[$j] = $sum;
        }

        // 2. Matriks normalisasi
        $normalizedMatrix = [];
        for ($i = 0; $i < $n; $i++) {
            $normalizedMatrix[$i] = [];
            for ($j = 0; $j < $n; $j++) {
                $normalizedMatrix[$i][$j] = $floatMatrix[$i][$j] / $columnSums[$j];
            }
        }

        // 3. Priority vector (rata-rata baris matriks normalisasi)
        $weights = [];
        for ($i = 0; $i < $n; $i++) {
            $rowSum = 0.0;
            for ($j = 0; $j < $n; $j++) {
                $rowSum += $normalizedMatrix[$i][$j];
            }
            $weights[$i] = $rowSum / $n;
        }

        // 4. Vektor jumlah tertimbang (A * w) dan Lambda maksimum
        $weightedSums = [];
        $lambdaVector = [];
        $lambdaSum = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $aw = 0.0;
            for ($j = 0; $j < $n; $j++) {
                $aw += $floatMatrix[$i][$j] * $weights[$j];
            }
            $weightedSums[$i] = $aw;
            $ratio = $aw / $weights[$i];
            $lambdaVector[$i] = $ratio;
            $lambdaSum += $ratio;
        }

        $lambdaMax = $lambdaSum / $n;

        // 5. Consistency Index & Consistency Ratio (RI = 0.90 untuk n = 4)
        $ci = ($lambdaMax - $n) / ($n - 1);
        $cr = $ci / self::RANDOM_INDEX;
        $isConsistent = round($cr, 10) <= self::CONSISTENCY_THRESHOLD;

        $weightsByCode = [];
        foreach (self::CRITERIA_CODES as $idx => $code) {
            $weightsByCode[$code] = [
                'code' => $code,
                'weight' => $weights[$idx],
                'percentage' => $weights[$idx] * 100.0,
            ];
        }

        return [
            'n' => $n,
            'random_index' => self::RANDOM_INDEX,
            'consistency_threshold' => self::CONSISTENCY_THRESHOLD,
            'matrix' => $floatMatrix,
            'column_sums' => $columnSums,
            'normalized_matrix' => $normalizedMatrix,
            'weighted_sums' => $weightedSums,
            'lambda_vector' => $lambdaVector,
            'priority_weights' => $weights,
            'weights_by_code' => $weightsByCode,
            'weights_sum' => array_sum($weights),
            'lambda_max' => $lambdaMax,
            'consistency_index' => $ci,
            'consistency_ratio' => $cr,
            'is_consistent' => $isConsistent,
        ];
    }
}
