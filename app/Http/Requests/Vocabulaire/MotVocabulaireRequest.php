<?php

namespace App\Http\Requests\Vocabulaire;

use App\Enums\NatureGrammaticale;
use App\Models\MotVocabulaire;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mot du vocabulaire : un mot par entrée (pas de doublon, à l'accent et à la
 * majuscule près), livre de ma bibliothèque, séances à moi.
 */
class MotVocabulaireRequest extends FormRequest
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
        $utilisateur = $this->user()?->getAuthIdentifier();
        $exige = $creation ? 'required' : 'sometimes';
        $actuel = $this->route('mot');
        $livreActuel = is_string($actuel)
            ? MotVocabulaire::query()->where('user_id', $utilisateur)->whereKey($actuel)->value('livre_id')
            : null;

        return [
            'mot' => [$exige, 'string', 'min:1', 'max:100', 'regex:/^[\p{L}\p{M}][\p{L}\p{M}\'’\- .]*$/u',
                function (string $attribut, mixed $valeur, Closure $echec) use ($utilisateur, $actuel) {
                    if (! is_string($valeur)) {
                        return;
                    }
                    $existe = MotVocabulaire::query()
                        ->where('user_id', $utilisateur)
                        ->where('mot_normalise', MotVocabulaire::normaliser($valeur))
                        ->when(is_string($actuel), fn ($requete) => $requete->whereKeyNot($actuel))
                        ->exists();
                    if ($existe) {
                        $echec('Ce mot figure déjà dans votre vocabulaire.');
                    }
                }],
            'definition' => [$exige, 'string', 'min:1', 'max:2000'],
            'nature_grammaticale' => [$exige, Rule::enum(NatureGrammaticale::class)],
            'exemple' => ['sometimes', 'nullable', 'string', 'max:500'],
            'synonymes' => ['sometimes', 'nullable', 'array', 'max:10'],
            'synonymes.*' => ['string', 'min:1', 'max:100', 'distinct:ignore_case'],
            'antonymes' => ['sometimes', 'nullable', 'array', 'max:10'],
            'antonymes.*' => ['string', 'min:1', 'max:100', 'distinct:ignore_case'],
            // Le livre d'origine actuel reste accepté même s'il a quitté la bibliothèque.
            'livre_id' => ['sometimes', 'nullable', 'uuid', $livreActuel !== null && $this->input('livre_id') === $livreActuel
                ? 'present'
                : Rule::exists('livres_bibliotheque', 'livre_id')->where('user_id', $utilisateur)],
            'page' => ['sometimes', 'nullable', 'integer', 'between:0,20000'],
            'seance_ids' => ['sometimes', 'array', 'max:20'],
            'seance_ids.*' => ['uuid', 'distinct', Rule::exists('seances_lecture', 'id')->where('user_id', $utilisateur)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'definition' => 'définition',
            'nature_grammaticale' => 'nature grammaticale',
            'livre_id' => 'livre',
            'seance_ids' => 'séances',
            'seance_ids.*' => 'séance',
            'synonymes.*' => 'synonyme',
            'antonymes.*' => 'antonyme',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mot.regex' => 'Un mot ne contient que des lettres, des espaces, des traits d’union ou des apostrophes.',
            'livre_id.exists' => 'Ce livre ne fait pas partie de votre bibliothèque.',
            'seance_ids.*.exists' => 'Cette séance est introuvable.',
            'exemple.max' => 'Gardez un exemple court (500 caractères au plus).',
        ];
    }

    protected function prepareForValidation(): void
    {
        $nettoyes = [];

        if (is_string($this->input('mot'))) {
            $nettoyes['mot'] = trim((string) preg_replace('/\s+/u', ' ', $this->input('mot')));
        }

        foreach (['definition', 'exemple'] as $champ) {
            if (is_string($this->input($champ))) {
                $valeur = trim($this->input($champ));
                $nettoyes[$champ] = $valeur === '' && $champ === 'exemple' ? null : $valeur;
            }
        }

        foreach (['synonymes', 'antonymes'] as $champ) {
            $liste = $this->input($champ);
            if (is_array($liste)) {
                $nettoyes[$champ] = array_values(array_filter(
                    array_map(fn ($terme) => is_string($terme) ? trim($terme) : $terme, $liste),
                    fn ($terme) => $terme !== '' && $terme !== null,
                ));
            }
        }

        $this->merge($nettoyes);
    }
}
