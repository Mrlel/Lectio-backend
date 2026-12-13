<?php

namespace App\Services\Notifications;

use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use App\Enums\StatutMembre;
use App\Enums\TypeNotification;
use App\Models\Commentaire;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\Publication;
use App\Models\Role;
use App\Models\User;
use App\Services\AutorisationsCommunaute;
use Illuminate\Support\Str;

/**
 * Qui prévenir, et avec quelles données, après un évènement de communauté ou
 * du fil. Dans une communauté, seuls ses membres actifs sont prévenus : un
 * ancien membre ne reçoit plus rien d'elle.
 */
class NotificationsInteractions
{
    public function __construct(
        private readonly Notifieur $notifieur,
        private readonly AutorisationsCommunaute $autorisations,
    ) {}

    public function apresCommentaire(Publication $publication, Commentaire $commentaire, ?Commentaire $parent, User $auteur): void
    {
        $donnees = $this->donneesPublication($publication);

        if ($this->peutRecevoir($publication->user_id, $publication->communaute_id)) {
            $this->notifieur->envoyer($publication->user_id, TypeNotification::Commentaire, $donnees, "commentaires:{$publication->id}", $auteur);
        }

        // L'auteur du commentaire d'origine, s'il n'est pas déjà prévenu comme auteur de la publication.
        if ($parent !== null && $parent->user_id !== $publication->user_id && $this->peutRecevoir($parent->user_id, $publication->communaute_id)) {
            $this->notifieur->envoyer($parent->user_id, TypeNotification::Reponse, [
                ...$donnees,
                'commentaire_id' => $parent->id,
            ], "reponses:{$parent->id}", $auteur);
        }
    }

    public function apresReaction(Publication $publication, User $acteur): void
    {
        if ($this->peutRecevoir($publication->user_id, $publication->communaute_id)) {
            $this->notifieur->envoyer($publication->user_id, TypeNotification::Reaction, $this->donneesPublication($publication), "reactions:{$publication->id}", $acteur);
        }
    }

    /** Une nouvelle demande d'adhésion : à ceux qui peuvent la traiter. */
    public function apresDemande(Communaute $communaute, User $demandeur): void
    {
        foreach ($this->membresAvec($communaute, PermissionCommunaute::GererDemandes) as $userId) {
            $this->notifieur->envoyer($userId, TypeNotification::DemandeAdhesion, $this->donneesCommunaute($communaute), "demandes:{$communaute->id}", $demandeur);
        }
    }

    public function apresAcceptation(Communaute $communaute, string $demandeurId, User $acteur): void
    {
        $this->notifieur->envoyer($demandeurId, TypeNotification::DemandeAcceptee, $this->donneesCommunaute($communaute), null, $acteur);
    }

    /** @return array<string, mixed> */
    public function donneesCommunaute(Communaute $communaute): array
    {
        return [
            'communaute_id' => $communaute->id,
            'communaute' => ['slug' => $communaute->slug, 'nom' => $communaute->nom],
        ];
    }

    /** @return array<string, mixed> */
    private function donneesPublication(Publication $publication): array
    {
        $communaute = $publication->communaute_id === null ? null : Communaute::query()->find($publication->communaute_id);

        return [
            ...($communaute === null ? ['communaute_id' => null, 'communaute' => null] : $this->donneesCommunaute($communaute)),
            'publication_id' => $publication->id,
            // Le texte de la publication, pas celui du commentaire : rien de modéré ne reste figé ici.
            'extrait' => Str::limit(trim(strip_tags($publication->contenu)), 90),
        ];
    }

    private function peutRecevoir(string $userId, ?string $communauteId): bool
    {
        return $communauteId === null || MembreCommunaute::sansCloisonnement()
            ->where('communaute_id', $communauteId)
            ->where('user_id', $userId)
            ->where('statut', StatutMembre::Actif)
            ->exists();
    }

    /** @return list<string> Identifiants des membres actifs qui ont cette permission. */
    private function membresAvec(Communaute $communaute, PermissionCommunaute $permission): array
    {
        $matrice = $this->autorisations->matrice($communaute->id);
        $roles = [Role::idPour(RoleCommunaute::Proprietaire)];
        foreach ($matrice as $role => $permissions) {
            if ($permissions[$permission->value] ?? false) {
                $roles[] = Role::idPour(RoleCommunaute::from($role));
            }
        }

        return MembreCommunaute::sansCloisonnement()
            ->where('communaute_id', $communaute->id)
            ->where('statut', StatutMembre::Actif)
            ->whereIn('role_id', $roles)
            ->pluck('user_id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }
}
