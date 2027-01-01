<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePrnRecordRequest extends FormRequest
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
            'client_event_id' => ['required', 'uuid'],
            'source' => ['required', 'in:mobile,web'],
            'recorded_at_device' => ['required', 'date'],
            'quantity_taken' => ['nullable', 'numeric', 'gt:0'],
            'quantity_unit' => ['nullable', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
