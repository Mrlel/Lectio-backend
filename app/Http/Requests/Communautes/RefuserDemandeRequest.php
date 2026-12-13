<?php

namespace App\Http\Requests\Communautes;

use Illuminate\Foundation\Http\FormRequest;

class RefuserDemandeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['motif' => ['nullable', 'string', 'max:300']];
    }
}
