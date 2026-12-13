<?php

namespace App\Http\Requests\Communautes;

use App\Enums\VisibiliteCommunaute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** L'autorisation est vérifiée par la policy dans le contrôleur. */
class ModifierCommunauteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nom' => ['sometimes', 'required', 'string', 'min:3', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'visibilite' => ['sometimes', 'required', Rule::enum(VisibiliteCommunaute::class)],
        ];
    }
}
