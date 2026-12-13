<?php

namespace App\Services\Notifications;

use App\Enums\TypeNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Écrit les notifications internes dans la table native `notifications`.
 *
 * Une clé de regroupement évite le bruit : tant qu'une notification de même
 * clé n'est pas lue, un nouvel évènement la met à jour (« Awa et 2 autres… »)
 * au lieu d'en créer une autre. Personne n'est jamais notifié de ses propres actes.
 */
class Notifieur
{
    /** Noms d'acteurs gardés pour l'affichage regroupé. */
    private const ACTEURS = 3;

    /**
     * @param  array<string, mixed>  $donnees  Charge utile ; `communaute_id` permet la purge au départ d'un membre.
     */
    public function envoyer(
        string $destinataireId,
        TypeNotification $type,
        array $donnees,
        ?string $cle = null,
        ?User $acteur = null,
    ): void {
        if ($acteur !== null && $acteur->id === $destinataireId) {
            return;
        }

        $existante = $cle === null ? null : $this->requete($destinataireId)
            ->where('type', $type->value)
            ->where('data->cle', $cle)
            ->whereNull('read_at')
            ->latest('updated_at')
            ->first();

        if ($existante !== null) {
            /** @var array<string, mixed> $precedentes */
            $precedentes = $existante->data;
            /** @var list<string> $acteurs */
            $acteurs = $precedentes['acteurs'] ?? [];
            if ($acteur !== null) {
                $acteurs = array_values(array_unique([$acteur->name, ...$acteurs]));
            }
            $existante->forceFill([
                'data' => [
                    ...$precedentes,
                    ...$donnees,
                    'acteurs' => array_slice($acteurs, 0, self::ACTEURS),
                    'nombre' => (int) ($precedentes['nombre'] ?? 1) + 1,
                ],
                'updated_at' => now(),
            ])->save();

            return;
        }

        DatabaseNotification::query()->forceCreate([
            'id' => (string) Str::uuid7(),
            'type' => $type->value,
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $destinataireId,
            'data' => [
                ...$donnees,
                'cle' => $cle,
                'acteurs' => $acteur === null ? [] : [$acteur->name],
                'nombre' => 1,
            ],
        ]);
    }

    /** Une notification de cette clé a-t-elle déjà été envoyée (lue ou non) ? */
    public function dejaEnvoyee(string $destinataireId, string $cle): bool
    {
        return $this->requete($destinataireId)->where('data->cle', $cle)->exists();
    }

    /** Marque comme lues les notifications d'une clé (ex. invitation acceptée). */
    public function marquerLues(string $destinataireId, string $cle): void
    {
        $this->requete($destinataireId)->where('data->cle', $cle)->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /** Départ ou exclusion : plus rien de cette communauté dans ses notifications. */
    public function purgerCommunaute(string $destinataireId, string $communauteId): void
    {
        $this->requete($destinataireId)->where('data->communaute_id', $communauteId)->delete();
    }

    /** @return Builder<DatabaseNotification> */
    private function requete(string $destinataireId)
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', (new User)->getMorphClass())
            ->where('notifiable_id', $destinataireId);
    }
}
