<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'relationship_id',
    'permission_key',
    'granted',
    'granted_by_user_id',
])]
class RelationshipPermission extends Model
{
    use HasUuids;

    public const VIEW_TREATMENTS = 'view_treatments';

    public const VIEW_DOSE_HISTORY = 'view_dose_history';

    public const MANAGE_TREATMENTS = 'manage_treatments';

    public const MANAGE_REMINDERS = 'manage_reminders';

    public const RECEIVE_MISSED_DOSE_ALERTS = 'receive_missed_dose_alerts';

    public const RECEIVE_SKIPPED_DOSE_ALERTS = 'receive_skipped_dose_alerts';

    public const MANAGE_DEPENDENT_PROFILE = 'manage_dependent_profile';

    public const INVITE_CAREGIVERS = 'invite_caregivers';

    public const DELEGATE_PERMISSIONS = 'delegate_permissions';

    /**
     * @var list<string>
     */
    public const ALL = [
        self::VIEW_TREATMENTS,
        self::VIEW_DOSE_HISTORY,
        self::MANAGE_TREATMENTS,
        self::MANAGE_REMINDERS,
        self::RECEIVE_MISSED_DOSE_ALERTS,
        self::RECEIVE_SKIPPED_DOSE_ALERTS,
        self::MANAGE_DEPENDENT_PROFILE,
        self::INVITE_CAREGIVERS,
        self::DELEGATE_PERMISSIONS,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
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
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }
}
