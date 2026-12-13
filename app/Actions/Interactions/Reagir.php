<?php

namespace App\Actions\Interactions;

use App\Enums\TypeReaction;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\Reaction;
use App\Models\User;
use App\Services\Notifications\NotificationsInteractions;
use Illuminate\Support\Facades\DB;

/**
 * Une réaction par lecteur et par cible : la choisir de nouveau la remplace.
 * `nombre_reactions` d'une publication compte ses réactions (tous types).
 */
class Reagir
{
    public function __construct(private readonly NotificationsInteractions $notifications) {}

    public function reagir(User $utilisateur, Publication|Commentaire $cible, TypeReaction $type): Reaction
    {
        return DB::transaction(function () use ($utilisateur, $cible, $type) {
            $reaction = $this->trouver($utilisateur, $cible, verrouiller: true);

            if ($reaction === null) {
                $reaction = new Reaction(['type' => $type]);
                $reaction->forceFill([
                    'user_id' => $utilisateur->id,
                    'cible_type' => Reaction::typeDe($cible),
                    'cible_id' => $cible->getKey(),
                ])->save();

                if ($cible instanceof Publication) {
                    $cible->increment('nombre_reactions');
                    $this->notifications->apresReaction($cible, $utilisateur);
                }
            } elseif ($reaction->type !== $type) {
                $reaction->type = $type;
                $reaction->save();
            }

            return $reaction;
        });
    }

    public function retirer(User $utilisateur, Publication|Commentaire $cible): void
    {
        DB::transaction(function () use ($utilisateur, $cible) {
            $reaction = $this->trouver($utilisateur, $cible, verrouiller: true);

            if ($reaction !== null) {
                $reaction->delete();
                if ($cible instanceof Publication && $cible->nombre_reactions > 0) {
                    $cible->decrement('nombre_reactions');
                }
            }
        });
    }

    private function trouver(User $utilisateur, Publication|Commentaire $cible, bool $verrouiller): ?Reaction
    {
        $requete = Reaction::query()
            ->where('user_id', $utilisateur->id)
            ->where('cible_type', Reaction::typeDe($cible))
            ->where('cible_id', $cible->getKey());

        return ($verrouiller ? $requete->lockForUpdate() : $requete)->first();
    }
}
