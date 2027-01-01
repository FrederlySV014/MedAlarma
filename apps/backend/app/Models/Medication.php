<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'scope',
    'patient_id',
    'name',
    'active_ingredient',
    'strength_value',
    'strength_unit',
    'strength_display',
    'pharmaceutical_form',
    'default_inventory_unit',
    'description',
    'is_active',
    'created_by_user_id',
])]
class Medication extends Model
{
    use HasUuids;

    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_PERSONAL = 'personal';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strength_value' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to active platform catalog medications only (never leaks personal items).
     *
     * @param  Builder<Medication>  $query
     * @return Builder<Medication>
     */
    public function scopePlatformCatalog(Builder $query): Builder
    {
        return $query
            ->where('scope', self::SCOPE_PLATFORM)
            ->where('is_active', true);
    }

    /**
     * Scope to medications selectable for a given patient (active platform + patient's active personal).
     *
     * @param  Builder<Medication>  $query
     * @return Builder<Medication>
     */
    public function scopeAvailableForPatient(Builder $query, string $patientId): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(function (Builder $sub) use ($patientId): void {
                $sub->where('scope', self::SCOPE_PLATFORM)
                    ->orWhere(function (Builder $personal) use ($patientId): void {
                        $personal->where('scope', self::SCOPE_PERSONAL)
                            ->where('patient_id', $patientId);
                    });
            });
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
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<TreatmentMedication, $this>
     */
    public function treatmentMedications(): HasMany
    {
        return $this->hasMany(TreatmentMedication::class, 'medication_id');
    }
}
