<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ReinitialiserMotDePasse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DemandeReinitialisationRequest;
use App\Http\Requests\Auth\ReinitialisationMotDePasseRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Mot de passe oublié : envoi du lien (qui pointe vers la SPA, voir
 * AppServiceProvider) puis réinitialisation avec le jeton reçu.
 */
class MotDePasseOublieController extends Controller
{
    /**
     * Réponse identique que l'adresse soit inscrite ou non : la demande ne
     * permet pas de savoir si un compte existe (anti-énumération).
     */
    public function envoyerLien(DemandeReinitialisationRequest $request): JsonResponse
    {
        Password::broker()->sendResetLink(['email' => $request->validated('email')]);

        return response()->json([
            'message' => 'Si un compte correspond à cette adresse, un lien de réinitialisation vient de lui être envoyé.',
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function reinitialiser(ReinitialisationMotDePasseRequest $request, ReinitialiserMotDePasse $action): JsonResponse
    {
        $statut = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $utilisateur, string $motDePasse) use ($action): void {
                $action->executer($utilisateur, $motDePasse);
            },
        );

        if ($statut !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($statut)]);
        }

        return response()->json(['message' => __($statut)]);
    }
}
