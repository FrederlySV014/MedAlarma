<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePersonalMedicationRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:160'],
            'active_ingredient' => ['nullable', 'string', 'max:160'],
            'strength_value' => ['nullable', 'numeric', 'gt:0'],
            'strength_unit' => ['nullable', 'string', 'max:32'],
            'strength_display' => ['nullable', 'string', 'max:120'],
            'pharmaceutical_form' => ['nullable', 'string', 'max:80'],
            'default_inventory_unit' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
