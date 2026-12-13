<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Journaliseur;
use Illuminate\Support\Facades\DB;

/**
 * Changement de mot de passe depuis le profil : les autres sessions du compte
 * sont fermées, la session courante est conservée.
 */
class ModifierMotDePasse
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function executer(User $utilisateur, string $motDePasse, ?string $sessionCourante): void
    {
        $utilisateur->forceFill(['password' => $motDePasse])->save();

        DB::table('sessions')
            ->where('user_id', $utilisateur->id)
            ->when($sessionCourante, fn ($requete) => $requete->where('id', '!=', $sessionCourante))
            ->delete();

        $this->journal->enregistrer('compte.mot_de_passe_modifie', $utilisateur);
    }
}
