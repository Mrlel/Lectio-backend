<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ModifierMotDePasse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ModifierMotDePasseRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changement de mot de passe par l'utilisateur connecté.
 */
class MotDePasseController extends Controller
{
    public function update(ModifierMotDePasseRequest $request, ModifierMotDePasse $action): JsonResponse
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $action->executer(
            $utilisateur,
            (string) $request->validated('password'),
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return response()->json(['message' => 'Votre mot de passe a été modifié.']);
    }
}
