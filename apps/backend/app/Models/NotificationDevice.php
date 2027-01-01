<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'platform',
    'device_token',
    'device_name',
    'token_refreshed_at',
    'revoked_at',
    'last_error_code',
    'last_seen_at',
])]
class NotificationDevice extends Model
{
    use HasUuids;

    public const PLATFORM_ANDROID = 'android';

    public const PLATFORM_IOS = 'ios';

    public const PLATFORM_WEB = 'web';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_refreshed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Active devices have revoked_at IS NULL (single source of truth).
     *
     * @param  Builder<NotificationDevice>  $query
     * @return Builder<NotificationDevice>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
