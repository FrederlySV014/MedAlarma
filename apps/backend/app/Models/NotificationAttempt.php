<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'outbox_id',
    'attempt_number',
    'status',
    'error_code',
    'error_message',
    'attempted_at',
])]
class NotificationAttempt extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SUPPRESSED = 'suppressed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'attempted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('NotificationAttempt is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('NotificationAttempt is append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<NotificationOutbox, $this>
     */
    public function outbox(): BelongsTo
    {
        return $this->belongsTo(NotificationOutbox::class, 'outbox_id');
    }
}
