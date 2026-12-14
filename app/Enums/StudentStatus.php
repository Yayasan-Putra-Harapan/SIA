<?php

namespace App\Enums;

enum StudentStatus: string
{
    case AKTIF = 'aktif';
    case TIDAK_AKTIF = 'tidak_aktif';
    case LULUS = 'lulus';
    case PINDAH = 'pindah';
    case KELUAR = 'keluar';

    public function label(): string
    {
        return match ($this) {
            self::AKTIF => 'Aktif',
            self::TIDAK_AKTIF => 'Tidak Aktif',
            self::LULUS => 'Lulus',
            self::PINDAH => 'Pindah',
            self::KELUAR => 'Keluar',
        };
    }

    public function isHistoricalProtected(): bool
    {
        return in_array($this, [self::LULUS, self::PINDAH], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
