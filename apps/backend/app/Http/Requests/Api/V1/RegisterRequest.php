<?php

namespace App\Http\Requests\Api\V1;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class RegisterRequest extends FormRequest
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
            'email' => [
                'required',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $exists = DB::table('users')
                        ->whereRaw('lower(email) = ?', [mb_strtolower(trim($value))])
                        ->exists();

                    if ($exists) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:32'],
            'device_name' => ['required', 'string', 'max:120'],
            'timezone' => ['nullable', 'timezone:all'],
            'create_patient_profile' => ['sometimes', 'boolean'],
            'accepted_privacy_version' => ['required', 'string', 'max:32'],
            'accepted_terms_version' => ['required', 'string', 'max:32'],
        ];
    }
}
