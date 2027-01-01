<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'patient_id',
    'advance_minutes',
    'snooze_minutes',
    'max_snoozes',
    'quiet_hours_start',
    'quiet_hours_end',
    'sound_enabled',
    'vibration_enabled',
])]
class ReminderPreference extends Model
{
    use HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'advance_minutes' => 0,
        'snooze_minutes' => 10,
        'max_snoozes' => 3,
        'sound_enabled' => true,
        'vibration_enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'advance_minutes' => 'integer',
            'snooze_minutes' => 'integer',
            'max_snoozes' => 'integer',
            'sound_enabled' => 'boolean',
            'vibration_enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PatientProfile, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_id');
    }
}
