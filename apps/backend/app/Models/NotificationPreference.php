<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'notification_type',
    'channel',
    'is_enabled',
    'quiet_hours_start',
    'quiet_hours_end',
])]
class NotificationPreference extends Model
{
    use HasUuids;

    public const TYPE_MISSED_DOSE_ALERT = 'missed_dose_alert';

    public const TYPE_SKIPPED_DOSE_ALERT = 'skipped_dose_alert';

    public const TYPE_CAREGIVER_INVITATION = 'caregiver_invitation';

    public const TYPE_SYSTEM_NOTICE = 'system_notice';

    public const CHANNEL_PUSH = 'push';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_IN_APP = 'in_app';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
