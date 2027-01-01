<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'treatment_id',
    'medication_id',
    'version_group_id',
    'version_number',
    'previous_version_id',
    'is_current',
    'effective_from',
    'effective_to',
    'schedule_mode',
    'dosage_quantity',
    'dosage_unit',
    'route',
    'instructions',
    'prn_indication',
    'start_date',
    'end_date',
    'status',
    'created_by_user_id',
])]
class TreatmentMedication extends Model
{
    use HasUuids;

    public const MODE_SCHEDULED = 'scheduled';

    public const MODE_AS_NEEDED = 'as_needed';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_SUPERSEDED = 'superseded';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version_number' => 1,
        'is_current' => true,
        'schedule_mode' => self::MODE_SCHEDULED,
        'status' => self::STATUS_ACTIVE,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->version_group_id)) {
                $model->version_group_id = (string) Str::uuid7();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_current' => 'boolean',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'dosage_quantity' => 'decimal:3',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Treatment, $this>
     */
    public function treatment(): BelongsTo
    {
        return $this->belongsTo(Treatment::class, 'treatment_id');
    }

    /**
     * @return BelongsTo<Medication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'medication_id');
    }

    /**
     * @return BelongsTo<TreatmentMedication, $this>
     */
    public function previousVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<DosageSchedule, $this>
     */
    public function dosageSchedules(): HasMany
    {
        return $this->hasMany(DosageSchedule::class, 'treatment_medication_id');
    }

    /**
     * @return HasMany<ScheduledDose, $this>
     */
    public function scheduledDoses(): HasMany
    {
        return $this->hasMany(ScheduledDose::class, 'treatment_medication_id');
    }

    /**
     * @return HasMany<DoseRecord, $this>
     */
    public function doseRecords(): HasMany
    {
        return $this->hasMany(DoseRecord::class, 'treatment_medication_id');
    }
}
