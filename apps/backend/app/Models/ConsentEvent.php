<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'event_type',
    'consent_type',
    'document_version',
    'acted_by_user_id',
    'subject_user_id',
    'subject_patient_id',
    'acting_capacity',
    'related_consent_event_id',
    'ip_address',
    'user_agent',
    'occurred_at',
])]
class ConsentEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const EVENT_GRANTED = 'granted';

    public const EVENT_REVOKED = 'revoked';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('ConsentEvent is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('ConsentEvent is append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * @return BelongsTo<PatientProfile, $this>
     */
    public function subjectPatient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'subject_patient_id');
    }

    /**
     * @return BelongsTo<ConsentEvent, $this>
     */
    public function relatedConsentEvent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_consent_event_id');
    }
}
