<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;

/**
 * Inscription d'un nouvel utilisateur (gratuite, sans aucune information de paiement).
 *
 * Seuls les champs listés ici sont repris : un client ne peut jamais
 * s'attribuer un rôle de plateforme ou une adresse déjà vérifiée.
 */
class CreerCompte
{
    /**
     * @param  array{name: string, pseudo: string, email: string, password: string}  $donnees
     */
    public function executer(array $donnees): User
    {
        $utilisateur = User::create([
            'name' => trim($donnees['name']),
            'pseudo' => trim($donnees['pseudo']),
            'email' => $donnees['email'],
            'password' => $donnees['password'],
        ]);

        // Déclenche l'envoi de l'e-mail de vérification (MustVerifyEmail).
        event(new Registered($utilisateur));

        return $utilisateur;
    }
}
