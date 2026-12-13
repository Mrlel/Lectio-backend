<?php

namespace App\Http\Requests\Seances;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Création (POST) ou modification (PATCH) d'une séance. Le livre et le carnet
 * doivent appartenir à l'utilisateur (vérifié ici, et par les clés étrangères
 * composites en base).
 */
class SeanceRequest extends FormRequest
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
        $creation = $this->isMethod('POST');
        $requis = $creation ? 'required' : 'sometimes';
        $utilisateur = $this->user()?->getAuthIdentifier();

        return [
            'livre_bibliotheque_id' => [$requis, 'uuid', Rule::exists('livres_bibliotheque', 'id')->where('user_id', $utilisateur)],
            'carnet_lecture_id' => [$creation ? 'prohibited' : 'sometimes', 'uuid',
                Rule::exists('carnets_lecture', 'id')->where('user_id', $utilisateur)->whereNull('deleted_at')->whereNull('archive_le')],
            'date_lecture' => [$requis, 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'heure_debut' => ['sometimes', 'nullable', 'date_format:H:i'],
            'heure_fin' => ['sometimes', 'nullable', 'date_format:H:i'],
            'page_debut' => ['sometimes', 'nullable', 'integer', 'between:0,20000'],
            'page_fin' => ['sometimes', 'nullable', 'integer', 'between:0,20000'],
            'pages_lues' => ['sometimes', 'nullable', 'integer', 'between:0,20000'],
            'duree_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
            'resume' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'ressenti' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'notes_complementaires' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'livre_termine' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'livre_bibliotheque_id' => 'livre',
            'carnet_lecture_id' => 'carnet',
            'date_lecture' => 'date',
            'heure_debut' => 'heure de début',
            'heure_fin' => 'heure de fin',
            'page_debut' => 'page de début',
            'page_fin' => 'page de fin',
            'pages_lues' => 'pages lues',
            'duree_minutes' => 'durée',
            'resume' => 'résumé',
            'notes_complementaires' => 'notes complémentaires',
        ];
    }

    /** Valeurs nulles retirées : « pages lues » ou « durée » vides seront déduites. */
    protected function prepareForValidation(): void
    {
        $vides = array_values(array_filter(
            ['pages_lues', 'duree_minutes'],
            fn (string $champ) => $this->has($champ) && $this->input($champ) === null,
        ));

        if ($vides !== []) {
            $this->replace(Arr::except($this->input(), $vides));
        }
    }
}
