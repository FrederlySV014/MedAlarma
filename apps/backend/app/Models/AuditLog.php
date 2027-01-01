<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'actor_user_id',
    'patient_id',
    'event_category',
    'action',
    'entity_type',
    'entity_id',
    'metadata',
    'ip_address',
])]
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const CATEGORY_MUTATION = 'mutation';

    public const CATEGORY_SENSITIVE_READ = 'sensitive_read';

    public const CATEGORY_AUTH = 'auth';

    public const CATEGORY_CONSENT = 'consent';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('AuditLog is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('AuditLog is append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<PatientProfile, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_id');
    }
}
