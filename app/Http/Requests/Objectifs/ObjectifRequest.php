<?php

namespace App\Http\Requests\Objectifs;

use App\Enums\PeriodeObjectif;
use App\Enums\TypeObjectif;
use App\Models\ObjectifLecture;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Création (POST) ou modification (PATCH) d'un objectif. Type et période sont figés. */
class ObjectifRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creation = $this->isMethod('POST');

        return [
            'type' => [$creation ? 'required' : 'prohibited', Rule::enum(TypeObjectif::class)],
            'periode' => [$creation ? 'required' : 'prohibited', Rule::enum(PeriodeObjectif::class)],
            'valeur_cible' => [$creation ? 'required' : 'sometimes', 'integer', 'between:1,100000'],
            'date_fin' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'actif' => ['sometimes', 'boolean'],
            'rappel_actif' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['valeur_cible' => 'objectif', 'date_fin' => 'date de fin', 'periode' => 'période'];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var User $utilisateur */
            $utilisateur = $this->user();
            $identifiant = $this->route('objectif');
            /** @var ObjectifLecture|null $existant */
            $existant = is_string($identifiant) ? $utilisateur->objectifs()->find($identifiant) : null;
            $type = $existant?->type->value ?? $this->input('type');
            $periode = $existant?->periode->value ?? $this->input('periode');
            $actif = $this->has('actif') ? $this->boolean('actif') : ($existant === null || $existant->actif);
            if (! $actif) {
                return;
            }

            $doublon = $utilisateur->objectifs()
                ->where('type', $type)->where('periode', $periode)->where('actif', true)
                ->when($existant, fn ($requete) => $requete->whereKeyNot($existant->id))
                ->exists();

            if ($doublon) {
                $validator->errors()->add(
                    $existant ? 'actif' : 'type',
                    'Vous suivez déjà un objectif de ce type sur cette période : modifiez-le, ou mettez-le en pause.',
                );
            }
        }];
    }
}
