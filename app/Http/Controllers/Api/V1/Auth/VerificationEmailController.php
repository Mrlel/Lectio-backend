<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerificationEmailRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Vérification de l'adresse e-mail. Le lien reçu ouvre la SPA, qui appelle
 * ensuite l'URL signée de l'API (voir AppServiceProvider).
 */
class VerificationEmailController extends Controller
{
    public function verifier(VerificationEmailRequest $request): Response
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        if (! $utilisateur->hasVerifiedEmail() && $utilisateur->markEmailAsVerified()) {
            event(new Verified($utilisateur));
        }

        return response()->noContent();
    }

    public function renvoyer(Request $request): JsonResponse|Response
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        if ($utilisateur->hasVerifiedEmail()) {
            return response()->noContent();
        }

        $utilisateur->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Un nouveau lien de vérification vient de vous être envoyé.',
        ], JsonResponse::HTTP_ACCEPTED);
    }
}
