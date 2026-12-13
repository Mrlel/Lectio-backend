<?php

namespace App\Http\Requests\Communautes;

use Illuminate\Foundation\Http\FormRequest;

class DemandeAdhesionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['message' => ['nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['message.max' => 'Votre message compte 500 caractères au plus.'];
    }
}
