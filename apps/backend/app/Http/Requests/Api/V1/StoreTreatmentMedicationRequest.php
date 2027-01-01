<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreTreatmentMedicationRequest extends FormRequest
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
            'medication_id' => ['required', 'uuid', 'exists:medications,id'],
            'schedule_mode' => ['sometimes', 'in:scheduled,as_needed'],
            'dosage_quantity' => ['required', 'numeric', 'gt:0'],
            'dosage_unit' => ['required', 'string', 'max:32'],
            'route' => ['nullable', 'string', 'max:64'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'prn_indication' => ['nullable', 'string', 'max:1000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
