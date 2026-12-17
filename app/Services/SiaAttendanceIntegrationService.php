<?php

namespace App\Services;

use App\Models\EducationUnit;
use App\Models\Student;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adapter integrasi data presensi siswa dari REST API SIA menggunakan API Key.
 * Apabila konfigurasi API Key SIA belum diisi atau layanan tidak terjangkau,
 * sistem secara otomatis memakai data presensi di database lokal sebagai fallback.
 */
class SiaAttendanceIntegrationService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.sia_attendance.enabled', false)
            && filled(config('services.sia_attendance.base_url'))
            && filled(config('services.sia_attendance.api_key'));
    }

    /**
     * @return array{configured: bool, base_url: string|null}
     */
    public function status(): array
    {
        return [
            'configured' => $this->isConfigured(),
            'base_url' => config('services.sia_attendance.base_url'),
        ];
    }

    /**
     * Ambil ringkasan kehadiran siswa dari API Key SIA untuk periode tertentu.
     * Mengembalikan null jika belum terkonfigurasi atau API tidak tersedia agar fallback ke DB lokal.
     *
     * @param  array<string, mixed>  $periodParams
     * @return array<string, mixed>|null
     */
    public function fetchStudentSummary(Student $student, string $periodType, array $periodParams = []): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $baseUrl = rtrim((string) config('services.sia_attendance.base_url'), '/');
        $apiKey = (string) config('services.sia_attendance.api_key');
        $timeout = max(2, (int) config('services.sia_attendance.timeout', 15));

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'X-API-Key' => $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->get($baseUrl . '/attendance/summary', [
                    'student_id' => $student->id,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn,
                    'period_type' => $periodType,
                    'academic_year_id' => $periodParams['academic_year_id'] ?? null,
                    'semester_id' => $periodParams['semester_id'] ?? null,
                    'date' => $periodParams['date'] ?? null,
                    'month' => $periodParams['month'] ?? null,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $payload = $response->json('data') ?? $response->json();
            if (! is_array($payload) || ! array_key_exists('valid_days_count', $payload)) {
                return null;
            }

            $hadirCount = (int) ($payload['hadir_count'] ?? 0);
            $sakitCount = (int) ($payload['sakit_count'] ?? 0);
            $izinCount = (int) ($payload['izin_count'] ?? 0);
            $alpaCount = (int) ($payload['alpa_count'] ?? 0);
            $validDaysCount = (int) ($payload['valid_days_count'] ?? ($hadirCount + $sakitCount + $izinCount + $alpaCount));

            if ($validDaysCount <= 0) {
                return null;
            }

            $student->loadMissing('educationUnit');
            $riskEligible = $student->status === 'aktif'
                && $student->educationUnit !== null
                && EducationUnit::levelSupportsRiskAnalysis($student->educationUnit->level);

            return [
                'hadir_count' => $hadirCount,
                'sakit_count' => $sakitCount,
                'izin_count' => $izinCount,
                'alpa_count' => $alpaCount,
                'absent_count' => $sakitCount + $izinCount + $alpaCount,
                'valid_days_count' => $validDaysCount,
                'attendance_percentage' => round(($hadirCount / $validDaysCount) * 100, 2),
                'has_data' => true,
                'data_status' => 'available',
                'source' => 'sia_api',
                'period_type' => $periodType,
                'period_params' => $periodParams,
                'risk_analysis_eligible' => $riskEligible,
            ];
        } catch (Throwable $e) {
            Log::warning('SIA Attendance API fetch failed, falling back to local records', [
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
