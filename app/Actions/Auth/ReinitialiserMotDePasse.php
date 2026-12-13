<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Journaliseur;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Réinitialisation du mot de passe oublié : toutes les sessions existantes
 * du compte sont fermées et le jeton « se souvenir de moi » est renouvelé,
 * au cas où le compte aurait été compromis.
 */
class ReinitialiserMotDePasse
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function executer(User $utilisateur, string $motDePasse): void
    {
        $utilisateur->forceFill([
            'password' => $motDePasse,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')->where('user_id', $utilisateur->id)->delete();

        $this->journal->enregistrer('compte.mot_de_passe_reinitialise', $utilisateur, [], null, $utilisateur);

        event(new PasswordReset($utilisateur));
    }
}
