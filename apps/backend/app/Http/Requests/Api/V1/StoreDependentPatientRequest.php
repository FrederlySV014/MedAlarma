<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDependentPatientRequest extends FormRequest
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
            'display_name' => ['required', 'string', 'max:160'],
            'birth_date' => ['nullable', 'date'],
            'timezone' => ['nullable', 'timezone:all'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'relationship_label' => ['nullable', 'string', 'max:64'],
        ];
    }
}
