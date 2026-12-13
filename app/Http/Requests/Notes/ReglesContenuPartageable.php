<?php

namespace App\Http\Requests\Notes;

use App\Enums\StatutCommunaute;
use App\Enums\VisibiliteNote;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Règles communes aux notes et citations : livre de ma bibliothèque, séance
 * à moi, visibilité (communauté active dont je suis membre actif).
 */
trait ReglesContenuPartageable
{
    /**
     * @return array<string, mixed>
     */
    protected function reglesCommunes(): array
    {
        $creation = $this->isMethod('POST');
        $utilisateur = $this->user()?->getAuthIdentifier();

        return [
            'livre_id' => $creation
                ? ['required', 'uuid', Rule::exists('livres_bibliotheque', 'livre_id')->where('user_id', $utilisateur)]
                : ['prohibited'],
            'seance_lecture_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('seances_lecture', 'id')->where('user_id', $utilisateur)],
            'page' => ['sometimes', 'nullable', 'integer', 'between:0,20000'],
            'visibilite' => ['sometimes', 'required_with:communaute_id', Rule::enum(VisibiliteNote::class)],
            'communaute_id' => ['nullable', 'uuid', 'required_if:visibilite,communaute', 'prohibited_unless:visibilite,communaute',
                function (string $attribut, mixed $valeur, Closure $echec) {
                    if ($valeur === null) {
                        return;
                    }
                    /** @var User $utilisateur */
                    $utilisateur = $this->user();
                    $communaute = is_string($valeur) ? $utilisateur->communautes()->whereKey($valeur)->first() : null;

                    if ($communaute === null || $communaute->statut !== StatutCommunaute::Active) {
                        $echec('Vous ne pouvez partager qu’avec une communauté active dont vous êtes membre.');
                    }
                }],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function libellesCommuns(): array
    {
        return [
            'livre_id' => 'livre',
            'seance_lecture_id' => 'séance',
            'visibilite' => 'visibilité',
            'communaute_id' => 'communauté',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messagesCommuns(): array
    {
        return [
            'livre_id.exists' => 'Ce livre ne fait pas partie de votre bibliothèque.',
            'communaute_id.required_if' => 'Choisissez la communauté avec laquelle partager.',
            'communaute_id.prohibited_unless' => 'Une communauté ne s’indique que pour un partage avec elle.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->messagesCommuns();
    }
}
