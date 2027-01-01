<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'relationship_id',
    'trigger_type',
    'delay_minutes',
    'is_active',
    'created_by_user_id',
])]
class AlertRule extends Model
{
    use HasUuids;

    public const TRIGGER_DOSE_MISSED = 'dose_missed';

    public const TRIGGER_DOSE_SKIPPED = 'dose_skipped';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'delay_minutes' => 30,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delay_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PatientCaregiverRelationship, $this>
     */
    public function relationship(): BelongsTo
    {
        return $this->belongsTo(PatientCaregiverRelationship::class, 'relationship_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
