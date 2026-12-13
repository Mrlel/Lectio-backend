<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\CreerCompte;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InscriptionRequest;
use App\Http\Resources\UtilisateurResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Inscription : crée le compte, envoie l'e-mail de vérification et ouvre
 * directement une session (l'adresse reste à confirmer pour écrire).
 */
class InscriptionController extends Controller
{
    public function __invoke(InscriptionRequest $request, CreerCompte $creerCompte): JsonResponse
    {
        /** @var array{name: string, pseudo: string, email: string, password: string} $donnees */
        $donnees = $request->validated();

        $utilisateur = $creerCompte->executer($donnees);

        Auth::guard('web')->login($utilisateur);
        $request->session()->regenerate();

        return (new UtilisateurResource($utilisateur->refresh()))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
