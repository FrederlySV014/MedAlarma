<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'profile_type',
    'display_name',
    'birth_date',
    'timezone',
    'notes',
    'is_active',
    'anonymized_at',
])]
class PatientProfile extends Model
{
    use HasUuids;

    public const TYPE_AUTONOMOUS = 'autonomous';

    public const TYPE_DEPENDENT = 'dependent';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'America/Lima',
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_active' => 'boolean',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ConsentEvent, $this>
     */
    public function consentEvents(): HasMany
    {
        return $this->hasMany(ConsentEvent::class, 'subject_patient_id');
    }

    /**
     * @return HasMany<PatientCaregiverRelationship, $this>
     */
    public function caregiverRelationships(): HasMany
    {
        return $this->hasMany(PatientCaregiverRelationship::class, 'patient_id');
    }

    /**
     * @return HasMany<Treatment, $this>
     */
    public function treatments(): HasMany
    {
        return $this->hasMany(Treatment::class, 'patient_id');
    }

    /**
     * @return HasMany<Medication, $this>
     */
    public function personalMedications(): HasMany
    {
        return $this->hasMany(Medication::class, 'patient_id');
    }

    /**
     * @return HasOne<ReminderPreference, $this>
     */
    public function reminderPreference(): HasOne
    {
        return $this->hasOne(ReminderPreference::class, 'patient_id');
    }
}
