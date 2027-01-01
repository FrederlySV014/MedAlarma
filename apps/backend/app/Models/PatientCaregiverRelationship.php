<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'patient_id',
    'caregiver_id',
    'is_primary',
    'status',
    'relationship_label',
    'initiated_by_user_id',
    'invited_at',
    'accepted_at',
    'revoked_at',
    'revoked_by_user_id',
    'revocation_reason',
])]
class PatientCaregiverRelationship extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVOKED = 'revoked';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_primary' => false,
        'status' => self::STATUS_PENDING,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientProfile, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_id');
    }

    /**
     * @return BelongsTo<CaregiverProfile, $this>
     */
    public function caregiver(): BelongsTo
    {
        return $this->belongsTo(CaregiverProfile::class, 'caregiver_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    /**
     * @return HasMany<RelationshipPermission, $this>
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(RelationshipPermission::class, 'relationship_id');
    }

    /**
     * @return HasMany<AlertRule, $this>
     */
    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class, 'relationship_id');
    }

    /**
     * Only an active relationship can grant effective permissions.
     */
    public function hasPermission(string $permissionKey): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        return $this->permissions()
            ->where('permission_key', $permissionKey)
            ->where('granted', true)
            ->exists();
    }
}
