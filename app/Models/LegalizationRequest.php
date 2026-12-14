<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use App\Enums\LegalizationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LegalizationRequest extends Model
{
    use HasFactory, SoftDeletes, ResolvesMdmRelations;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'request_number',
        'alumnus_id',
        'education_unit_id',
        'document_type_id',
        'purpose',
        'quantity',
        'supporting_file_path',
        'supporting_file_name',
        'result_file_path',
        'result_file_name',
        'status',
        'admin_notes',
        'rejection_reason',
        'processed_by',
        'submitted_at',
        'last_status_changed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'submitted_at' => 'datetime',
            'last_status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Alumnus, $this>
     */
    public function alumnus(): BelongsTo
    {
        return $this->belongsTo(Alumnus::class);
    }

    /**
     * @return BelongsTo<EducationUnit, $this>
     */
    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class);
    }

    /**
     * @return BelongsTo<LegalizationDocumentType, $this>
     */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(LegalizationDocumentType::class, 'document_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * @return HasMany<LegalizationRequestHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(LegalizationRequestHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function statusLabel(): string
    {
        return LegalizationStatus::tryFrom($this->status)?->label() ?? ucfirst($this->status);
    }
}
