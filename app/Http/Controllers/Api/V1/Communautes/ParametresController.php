<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\ModifierParametresCommunauteRequest;
use App\Models\Communaute;
use App\Models\ParametresCommunaute;
use App\Services\Journaliseur;
use Illuminate\Http\JsonResponse;

/**
 * Paramètres de la communauté active (lecture et modification réservées aux
 * membres disposant de la permission « communaute.modifier »).
 */
class ParametresController extends Controller
{
    public function show(Communaute $communaute): JsonResponse
    {
        $this->authorize('modifier', $communaute);

        return response()->json(['data' => $this->presenter(ParametresCommunaute::query()->firstOrFail())]);
    }

    public function update(ModifierParametresCommunauteRequest $request, Communaute $communaute, Journaliseur $journal): JsonResponse
    {
        $this->authorize('modifier', $communaute);

        $parametres = ParametresCommunaute::query()->firstOrFail();
        $parametres->fill($request->validated());
        $champs = array_keys($parametres->getDirty());
        $parametres->save();

        $journal->enregistrer('communaute.parametres_modifies', $communaute, ['champs' => implode(',', $champs)], $communaute->id);

        return response()->json(['data' => $this->presenter($parametres)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presenter(ParametresCommunaute $parametres): array
    {
        return [
            'mode_adhesion' => $parametres->mode_adhesion->value,
            'membres_peuvent_inviter' => $parametres->membres_peuvent_inviter,
            'moderation_prealable' => $parametres->moderation_prealable,
            'regles' => $parametres->regles,
            'langue' => $parametres->langue,
        ];
    }
}
