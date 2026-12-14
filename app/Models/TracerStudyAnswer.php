<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TracerStudyAnswer extends Model
{
    use HasFactory, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tracer_study_response_id',
        'tracer_study_question_id',
        'answer_text',
        'answer_json',
        'answer_number',
        'answer_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answer_json' => 'array',
            'answer_number' => 'integer',
            'answer_date' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<TracerStudyResponse, $this>
     */
    public function response(): BelongsTo
    {
        return $this->belongsTo(TracerStudyResponse::class, 'tracer_study_response_id');
    }

    /**
     * @return BelongsTo<TracerStudyQuestion, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(TracerStudyQuestion::class, 'tracer_study_question_id');
    }
}
