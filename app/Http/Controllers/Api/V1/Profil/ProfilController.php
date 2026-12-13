<?php

namespace App\Http\Controllers\Api\V1\Profil;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profil\MettreAJourProfilRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\User;
use App\Services\Journaliseur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Profil de l'utilisateur connecté. L'identité de l'utilisateur provient
 * exclusivement de la session : aucune route ne prend d'identifiant d'utilisateur.
 */
class ProfilController extends Controller
{
    public function show(Request $request): UtilisateurResource
    {
        return new UtilisateurResource($request->user());
    }

    public function update(MettreAJourProfilRequest $request, Journaliseur $journal): UtilisateurResource
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        $donnees = $request->validated();

        DB::transaction(function () use ($utilisateur, $donnees, $journal) {
            if (array_key_exists('nom', $donnees)) {
                $donnees['name'] = $donnees['nom'];
                unset($donnees['nom']);
            }

            $utilisateur->fill($donnees);
            $emailModifie = $utilisateur->isDirty('email');

            if ($emailModifie) {
                // Une nouvelle adresse doit être vérifiée avant d'être considérée comme fiable.
                $utilisateur->forceFill(['email_verified_at' => null]);
            }

            $utilisateur->save();

            if ($emailModifie) {
                $utilisateur->sendEmailVerificationNotification();
                $journal->enregistrer('compte.email_modifie', $utilisateur);
            }
        });

        return new UtilisateurResource($utilisateur->refresh());
    }
}
