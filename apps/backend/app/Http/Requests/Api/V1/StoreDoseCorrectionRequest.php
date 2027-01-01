<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDoseCorrectionRequest extends FormRequest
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
            'supersedes_record_id' => ['required', 'uuid', 'exists:dose_records,id'],
            'outcome' => ['required', 'in:confirmed,skipped,unable_to_confirm'],
            'correction_reason' => ['required', 'string', 'max:1000'],
            'client_event_id' => ['required', 'uuid'],
            'source' => ['required', 'in:mobile,web'],
            'recorded_at_device' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
