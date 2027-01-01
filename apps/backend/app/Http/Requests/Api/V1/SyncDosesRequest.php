<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncDosesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.event_kind' => ['required', 'in:scheduled_declaration,scheduled_correction,prn_administration'],
            'events.*.client_event_id' => ['required', 'uuid'],
            'events.*.source' => ['required', 'in:mobile,web'],
            'events.*.recorded_at_device' => ['required', 'date'],
            'events.*.scheduled_dose_id' => ['nullable', 'uuid'],
            'events.*.treatment_medication_id' => ['nullable', 'uuid'],
            'events.*.supersedes_record_id' => ['nullable', 'uuid'],
            'events.*.outcome' => ['nullable', 'in:confirmed,skipped,unable_to_confirm'],
            'events.*.correction_reason' => ['nullable', 'string', 'max:1000'],
            'events.*.quantity_taken' => ['nullable', 'numeric', 'gt:0'],
            'events.*.quantity_unit' => ['nullable', 'string', 'max:32'],
            'events.*.note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
