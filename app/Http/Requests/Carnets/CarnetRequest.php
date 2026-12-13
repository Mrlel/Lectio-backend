<?php

namespace App\Http\Requests\Carnets;

use App\Enums\StatutCommunaute;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Création (POST) ou modification (PATCH) d'un carnet. `communaute_id` :
 * communauté active dont l'auteur est membre actif, ou null (carnet privé).
 */
class CarnetRequest extends FormRequest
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
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'titre' => [$requis, 'string', 'min:1', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'couleur' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'communaute_id' => ['sometimes', 'nullable', 'uuid', function (string $attribut, mixed $valeur, Closure $echec) {
                /** @var User $utilisateur */
                $utilisateur = $this->user();
                $communaute = is_string($valeur) ? $utilisateur->communautes()->whereKey($valeur)->first() : null;

                if ($communaute === null || $communaute->statut !== StatutCommunaute::Active) {
                    $echec('Vous ne pouvez partager un carnet qu’avec une communauté active dont vous êtes membre.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['communaute_id' => 'communauté'];
    }
}
