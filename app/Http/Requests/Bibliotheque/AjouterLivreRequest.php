<?php

namespace App\Http\Requests\Bibliotheque;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajout à la bibliothèque : `livre_id` (fiche existante du catalogue) ou
 * `livre` (nouvelle fiche), jamais les deux ; plus le suivi de lecture.
 */
class AjouterLivreRequest extends FormRequest
{
    use ReglesLivre;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $regles = [
            'livre_id' => ['required_without:livre', 'prohibits:livre', 'uuid', Rule::exists('livres', 'id')->whereNull('deleted_at')],
            'livre' => ['required_without:livre_id', 'array'],
            ...$this->reglesSuivi(),
        ];

        return $this->filled('livre_id') ? $regles : [...$regles, ...$this->reglesFiche('livre.')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->libellesLivre('livre.');
    }
}
