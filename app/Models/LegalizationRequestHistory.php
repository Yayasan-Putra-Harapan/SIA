<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegalizationRequestHistory extends Model
{
    use HasFactory, ResolvesMdmRelations;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'legalization_request_id',
        'previous_status',
        'new_status',
        'changed_by',
        'notes',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LegalizationRequest, $this>
     */
    public function legalizationRequest(): BelongsTo
    {
        return $this->belongsTo(LegalizationRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
