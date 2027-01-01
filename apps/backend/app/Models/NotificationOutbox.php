<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'deduplication_key',
    'event_type',
    'user_id',
    'scheduled_dose_id',
    'dose_record_id',
    'alert_rule_id',
    'channel',
    'status',
    'payload',
    'sent_at',
])]
class NotificationOutbox extends Model
{
    use HasUuids;

    protected $table = 'notification_outbox';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SUPPRESSED = 'suppressed';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_QUEUED,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<ScheduledDose, $this>
     */
    public function scheduledDose(): BelongsTo
    {
        return $this->belongsTo(ScheduledDose::class, 'scheduled_dose_id');
    }

    /**
     * @return BelongsTo<DoseRecord, $this>
     */
    public function doseRecord(): BelongsTo
    {
        return $this->belongsTo(DoseRecord::class, 'dose_record_id');
    }

    /**
     * @return BelongsTo<AlertRule, $this>
     */
    public function alertRule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    /**
     * @return HasMany<NotificationAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationAttempt::class, 'outbox_id')->orderBy('attempt_number');
    }
}
