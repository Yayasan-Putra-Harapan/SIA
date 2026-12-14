<?php

namespace App\Enums;

enum PromotionDecision: string
{
    case BELUM_DITETAPKAN = 'belum_ditetapkan';
    case NAIK_KELAS = 'naik_kelas';
    case TINGGAL_KELAS = 'tinggal_kelas';
    case LULUS = 'lulus';
    case TIDAK_LULUS = 'tidak_lulus';
    case LANJUT_SEMESTER = 'lanjut_semester';

    public function label(): string
    {
        return match ($this) {
            self::BELUM_DITETAPKAN => 'Belum Ditetapkan',
            self::NAIK_KELAS => 'Naik Kelas',
            self::TINGGAL_KELAS => 'Tinggal Kelas',
            self::LULUS => 'Lulus',
            self::TIDAK_LULUS => 'Tidak Lulus',
            self::LANJUT_SEMESTER => 'Melanjutkan ke Semester Berikutnya',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases()
        );
    }
}
