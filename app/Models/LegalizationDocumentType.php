<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalizationDocumentType extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'requires_supporting_file',
        'supporting_file_note',
        'max_copies',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_supporting_file' => 'boolean',
            'max_copies' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LegalizationRequest, $this>
     */
    public function legalizationRequests(): HasMany
    {
        return $this->hasMany(LegalizationRequest::class, 'document_type_id');
    }
}
