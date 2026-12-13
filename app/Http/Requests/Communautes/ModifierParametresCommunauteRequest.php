<?php

namespace App\Http\Requests\Communautes;

use App\Enums\ModeAdhesion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** L'autorisation est vérifiée par la policy dans le contrôleur. */
class ModifierParametresCommunauteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mode_adhesion' => ['sometimes', 'required', Rule::enum(ModeAdhesion::class)],
            'membres_peuvent_inviter' => ['sometimes', 'required', 'boolean'],
            'moderation_prealable' => ['sometimes', 'required', 'boolean'],
            'regles' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'langue' => ['sometimes', 'required', Rule::in(['fr', 'en'])],
        ];
    }
}
