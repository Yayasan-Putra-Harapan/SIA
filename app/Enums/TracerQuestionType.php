<?php

namespace App\Enums;

enum TracerQuestionType: string
{
    case SINGLE_CHOICE = 'single_choice';
    case MULTIPLE_CHOICE = 'multiple_choice';
    case SHORT_TEXT = 'short_text';
    case LONG_TEXT = 'long_text';
    case DATE = 'date';
    case RATING_SCALE = 'rating_scale';

    public function label(): string
    {
        return match ($this) {
            self::SINGLE_CHOICE => 'Pilihan Tunggal',
            self::MULTIPLE_CHOICE => 'Pilihan Ganda',
            self::SHORT_TEXT => 'Jawaban Singkat',
            self::LONG_TEXT => 'Jawaban Panjang',
            self::DATE => 'Tanggal',
            self::RATING_SCALE => 'Skala Penilaian (1-5)',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
