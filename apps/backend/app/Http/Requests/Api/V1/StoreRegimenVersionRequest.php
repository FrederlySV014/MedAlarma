<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreRegimenVersionRequest extends FormRequest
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
            'dosage_quantity' => ['sometimes', 'numeric', 'gt:0'],
            'dosage_unit' => ['sometimes', 'string', 'max:32'],
            'schedule_mode' => ['sometimes', 'in:scheduled,as_needed'],
            'route' => ['nullable', 'string', 'max:64'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'prn_indication' => ['nullable', 'string', 'max:1000'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['nullable', 'date'],
        ];
    }
}
