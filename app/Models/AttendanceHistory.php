<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMdmRelations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceHistory extends Model
{
    use HasFactory, ResolvesMdmRelations;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attendance_id',
        'student_id',
        'previous_status',
        'new_status',
        'previous_notes',
        'new_notes',
        'changed_by',
        'reason',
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
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
