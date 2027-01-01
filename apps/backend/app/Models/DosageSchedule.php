<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'treatment_medication_id',
    'version_group_id',
    'version_number',
    'previous_version_id',
    'is_current',
    'effective_from',
    'effective_to',
    'frequency_type',
    'interval_hours',
    'timezone',
    'grace_period_minutes',
    'starts_at',
    'ends_at',
    'is_active',
])]
class DosageSchedule extends Model
{
    use HasUuids;

    public const FREQ_DAILY_TIMES = 'daily_times';

    public const FREQ_INTERVAL_HOURS = 'interval_hours';

    public const FREQ_SPECIFIC_WEEKDAYS = 'specific_weekdays';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_current' => true,
        'is_active' => true,
        'version_number' => 1,
        'grace_period_minutes' => 60,
        'timezone' => 'America/Lima',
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
            'is_active' => 'boolean',
            'interval_hours' => 'integer',
            'grace_period_minutes' => 'integer',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TreatmentMedication, $this>
     */
    public function treatmentMedication(): BelongsTo
    {
        return $this->belongsTo(TreatmentMedication::class, 'treatment_medication_id');
    }

    /**
     * @return HasMany<DosageScheduleTime, $this>
     */
    public function times(): HasMany
    {
        return $this->hasMany(DosageScheduleTime::class, 'dosage_schedule_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<DosageScheduleWeekday, $this>
     */
    public function weekdays(): HasMany
    {
        return $this->hasMany(DosageScheduleWeekday::class, 'dosage_schedule_id')->orderBy('day_of_week');
    }

    /**
     * @return HasMany<ScheduledDose, $this>
     */
    public function scheduledDoses(): HasMany
    {
        return $this->hasMany(ScheduledDose::class, 'dosage_schedule_id');
    }
}
