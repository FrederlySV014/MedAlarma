<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'dosage_schedule_id',
    'time_of_day',
    'sort_order',
])]
class DosageScheduleTime extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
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
