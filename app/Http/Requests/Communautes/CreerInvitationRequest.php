<?php

namespace App\Http\Requests\Communautes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class CreerInvitationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'libelle' => ['nullable', 'string', 'max:80'],
            'utilisations_max' => ['nullable', 'integer', 'min:1', 'max:1000'],
            // Durée de validité en jours ; absente : sans date d'expiration.
            'duree_jours' => ['nullable', 'integer', 'in:1,7,30,90'],
        ];
    }

    /**
     * @return array{libelle: string|null, utilisations_max: int|null, expire_le: Carbon|null}
     */
    public function options(): array
    {
        $jours = $this->validated('duree_jours');

        return [
            'libelle' => $this->validated('libelle'),
            'utilisations_max' => $this->validated('utilisations_max') === null ? null : (int) $this->validated('utilisations_max'),
            'expire_le' => $jours === null ? null : now()->addDays((int) $jours),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'duree_jours.in' => 'Choisissez une durée de 1, 7, 30 ou 90 jours.',
            'utilisations_max.max' => 'Une invitation sert 1 000 fois au plus.',
        ];
    }
}
