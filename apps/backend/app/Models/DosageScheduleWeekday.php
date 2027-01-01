<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'dosage_schedule_id',
    'day_of_week',
])]
class DosageScheduleWeekday extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DosageSchedule, $this>
     */
    public function dosageSchedule(): BelongsTo
    {
        return $this->belongsTo(DosageSchedule::class, 'dosage_schedule_id');
    }
}
