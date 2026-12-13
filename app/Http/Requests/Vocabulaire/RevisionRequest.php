<?php

namespace App\Http\Requests\Vocabulaire;

use App\Enums\TypeExercice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Réponse à un exercice : auto-évaluation (carte mémoire) ou réponse corrigée
 * par le serveur (choix multiple, saisie).
 */
class RevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mot_vocabulaire_id' => ['required', 'uuid', Rule::exists('mots_vocabulaire', 'id')
                ->where('user_id', $this->user()?->getAuthIdentifier())->whereNull('deleted_at')],
            'type_exercice' => ['required', Rule::enum(TypeExercice::class)],
            'qualite' => ['required_if:type_exercice,carte_memoire', 'prohibited_unless:type_exercice,carte_memoire', 'integer', 'between:0,5'],
            'reponse' => ['required_unless:type_exercice,carte_memoire', 'prohibited_if:type_exercice,carte_memoire', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mot_vocabulaire_id.exists' => 'Ce mot est introuvable.',
            'reponse.required_unless' => 'Répondez avant de valider.',
        ];
    }
}
