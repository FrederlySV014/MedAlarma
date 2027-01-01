<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'administration_type',
    'scheduled_dose_id',
    'treatment_medication_id',
    'patient_id',
    'recorded_by_user_id',
    'record_type',
    'outcome',
    'supersedes_record_id',
    'correction_reason',
    'quantity_taken',
    'quantity_unit',
    'note',
    'source',
    'client_event_id',
    'recorded_at_device',
    'synced_at',
])]
class DoseRecord extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const ADMIN_SCHEDULED = 'scheduled';

    public const ADMIN_PRN = 'prn';

    public const TYPE_DECLARATION = 'declaration';

    public const TYPE_CORRECTION = 'correction';

    public const TYPE_SYSTEM_MISSED = 'system_missed';

    public const OUTCOME_CONFIRMED = 'confirmed';

    public const OUTCOME_SKIPPED = 'skipped';

    public const OUTCOME_UNABLE_TO_CONFIRM = 'unable_to_confirm';

    public const OUTCOME_MISSED = 'missed';

    public const SOURCE_MOBILE = 'mobile';

    public const SOURCE_WEB = 'web';

    public const SOURCE_SYSTEM = 'system';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_taken' => 'decimal:3',
            'recorded_at_device' => 'datetime',
            'synced_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('DoseRecord is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('DoseRecord is append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<ScheduledDose, $this>
     */
    public function scheduledDose(): BelongsTo
    {
        return $this->belongsTo(ScheduledDose::class, 'scheduled_dose_id');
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
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * @return BelongsTo<DoseRecord, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_record_id');
    }
}
