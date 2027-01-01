<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'dosage_schedule_id',
    'treatment_medication_id',
    'patient_id',
    'scheduled_at',
    'scheduled_timezone',
    'local_date',
    'local_time',
    'grace_period_minutes',
    'status',
    'current_dose_record_id',
    'medication_name_snapshot',
    'medication_strength_snapshot',
    'pharmaceutical_form_snapshot',
    'dosage_quantity_snapshot',
    'dosage_unit_snapshot',
])]
class ScheduledDose extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_MISSED = 'missed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_UNABLE_TO_CONFIRM = 'unable_to_confirm';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'grace_period_minutes' => 60,
        'scheduled_timezone' => 'America/Lima',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'local_date' => 'date',
            'grace_period_minutes' => 'integer',
            'dosage_quantity_snapshot' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<DosageSchedule, $this>
     */
    public function dosageSchedule(): BelongsTo
    {
        return $this->belongsTo(DosageSchedule::class, 'dosage_schedule_id');
    }

    /**
     * @return BelongsTo<TreatmentMedication, $this>
     */
    public function treatmentMedication(): BelongsTo
    {
        return $this->belongsTo(TreatmentMedication::class, 'treatment_medication_id');
    }

    /**
     * @return BelongsTo<PatientProfile, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_id');
    }

    /**
     * @return BelongsTo<DoseRecord, $this>
     */
    public function currentDoseRecord(): BelongsTo
    {
        return $this->belongsTo(DoseRecord::class, 'current_dose_record_id');
    }

    /**
     * @return HasMany<DoseRecord, $this>
     */
    public function doseRecords(): HasMany
    {
        return $this->hasMany(DoseRecord::class, 'scheduled_dose_id')->orderBy('created_at');
    }
}
