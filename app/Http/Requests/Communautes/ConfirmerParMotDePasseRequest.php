<?php

namespace App\Http\Requests\Communautes;

use Illuminate\Foundation\Http\FormRequest;

/** Confirmation d'une opération irréversible par le mot de passe du compte. */
class ConfirmerParMotDePasseRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password:web'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['password.current_password' => 'Le mot de passe est incorrect.'];
    }
}
