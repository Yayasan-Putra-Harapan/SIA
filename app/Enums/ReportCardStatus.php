<?php

namespace App\Enums;

enum ReportCardStatus: string
{
    case BELUM_LENGKAP = 'belum_lengkap';
    case DRAFT = 'draft';
    case SIAP_DITERBITKAN = 'siap_diterbitkan';
    case DITERBITKAN = 'diterbitkan';

    public function label(): string
    {
        return match ($this) {
            self::BELUM_LENGKAP => 'Belum Lengkap',
            self::DRAFT => 'Draft',
            self::SIAP_DITERBITKAN => 'Siap Diterbitkan',
            self::DITERBITKAN => 'Diterbitkan',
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
