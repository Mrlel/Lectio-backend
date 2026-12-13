<?php

namespace App\Actions\Communautes;

use App\Enums\StatutMembre;
use App\Enums\TypeNotification;
use App\Models\Communaute;
use App\Models\InvitationCommunaute;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Services\CodesInvitation;
use App\Services\Journaliseur;
use App\Services\Notifications\NotificationsInteractions;
use App\Services\Notifications\Notifieur;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Invitations par lien ou code : création, révocation, utilisation.
 */
class GererInvitations
{
    public function __construct(
        private readonly CodesInvitation $codes,
        private readonly Journaliseur $journal,
        private readonly AjouterMembre $ajout,
        private readonly Notifieur $notifieur,
        private readonly NotificationsInteractions $notifications,
    ) {}

    /**
     * @param  array{libelle?: string|null, utilisations_max?: int|null, expire_le?: Carbon|null}  $options
     * @return array{0: InvitationCommunaute, 1: string} l'invitation et son code en clair (montré une fois)
     */
    public function creer(MembreCommunaute $auteur, array $options): array
    {
        $invitation = new InvitationCommunaute([
            'libelle' => $options['libelle'] ?? null,
            'utilisations_max' => $options['utilisations_max'] ?? null,
            'expire_le' => $options['expire_le'] ?? null,
        ]);
        $invitation->forceFill(['cree_par_id' => $auteur->user_id]);
        $code = $this->enregistrer($invitation);

        $this->journal->enregistrer('invitation.creee', $invitation, [
            'utilisations_max' => $invitation->utilisations_max,
            'expire_le' => $invitation->expire_le?->toIso8601String(),
        ], $auteur->communaute_id);

        return [$invitation, $code];
    }

    public function revoquer(MembreCommunaute $acteur, InvitationCommunaute $invitation): InvitationCommunaute
    {
        if ($invitation->revoquee_le === null) {
            $invitation->forceFill(['revoquee_le' => now(), 'revoquee_par_id' => $acteur->user_id])->save();
            $this->journal->enregistrer('invitation.revoquee', $invitation, [], $acteur->communaute_id);
            if ($invitation->destinataire_id !== null) {
                $this->notifieur->marquerLues($invitation->destinataire_id, "invitation:{$invitation->id}");
            }
        }

        return $invitation;
    }

    /**
     * Invitation utilisable correspondant au code, avec sa communauté active.
     * Code inconnu, expiré, épuisé, révoqué ou communauté fermée : 404 unique.
     */
    public function trouver(string $code, bool $verrouiller = false): InvitationCommunaute
    {
        $invitation = InvitationCommunaute::sansCloisonnement()
            ->where('code_hache', $this->codes->hacher($code))
            ->when($verrouiller, fn ($requete) => $requete->lockForUpdate())
            ->first();

        $communaute = $invitation !== null ? Communaute::query()->find($invitation->communaute_id) : null;

        if ($invitation === null || $communaute === null || ! $invitation->estUtilisable() || ! $communaute->estActive()) {
            throw new NotFoundHttpException('Ce lien d’invitation n’est pas valide ou a expiré.');
        }

        $invitation->setRelation('communaute', $communaute);

        return $invitation;
    }

    /**
     * Rejoint la communauté de l'invitation. Déjà membre : sans effet (le
     * code n'est pas consommé).
     */
    public function utiliser(User $utilisateur, string $code): Communaute
    {
        return DB::transaction(function () use ($utilisateur, $code) {
            $invitation = $this->trouver($code, verrouiller: true);
            $communaute = $invitation->communaute;

            [, $nouveau] = $this->ajout->executer($communaute, $utilisateur, $invitation->cree_par_id);

            if ($nouveau) {
                $invitation->increment('nombre_utilisations');
                $this->journal->enregistrer('membre.rejoint', $invitation, ['par' => 'invitation'], $communaute->id, $utilisateur);
            }

            return $communaute->refresh();
        });
    }

    /**
     * Invitation adressée à un lecteur précis (par son pseudo) : à usage
     * unique, valable 30 jours, annoncée par une notification. Son code
     * n'est jamais montré : le destinataire accepte depuis son compte.
     */
    public function inviterLecteur(MembreCommunaute $auteur, User $destinataire): InvitationCommunaute
    {
        if ($destinataire->id === $auteur->user_id) {
            throw ValidationException::withMessages(['pseudo' => 'Vous êtes déjà membre de cette communauté.']);
        }

        $adhesion = MembreCommunaute::sansCloisonnement()
            ->where('communaute_id', $auteur->communaute_id)->where('user_id', $destinataire->id)->first();
        if ($adhesion?->statut === StatutMembre::Exclu) {
            throw ValidationException::withMessages(['pseudo' => 'Ce lecteur a été exclu de la communauté : levez d’abord son exclusion.']);
        }
        if ($adhesion !== null) {
            throw ValidationException::withMessages(['pseudo' => 'Ce lecteur est déjà membre de la communauté.']);
        }

        $enAttente = InvitationCommunaute::query()
            ->where('destinataire_id', $destinataire->id)
            ->whereNull('revoquee_le')
            ->where('expire_le', '>', now())
            ->where('nombre_utilisations', 0)
            ->exists();
        if ($enAttente) {
            throw ValidationException::withMessages(['pseudo' => 'Ce lecteur a déjà une invitation en attente.']);
        }

        $communaute = Communaute::query()->findOrFail($auteur->communaute_id);

        return DB::transaction(function () use ($auteur, $destinataire, $communaute) {
            $invitation = new InvitationCommunaute(['utilisations_max' => 1, 'expire_le' => now()->addDays(30)]);
            $invitation->forceFill(['cree_par_id' => $auteur->user_id, 'destinataire_id' => $destinataire->id]);
            $this->enregistrer($invitation);

            $this->journal->enregistrer('invitation.directe', $invitation, ['utilisateur_id' => $destinataire->id], $communaute->id);
            $this->notifieur->envoyer($destinataire->id, TypeNotification::Invitation, [
                ...$this->notifications->donneesCommunaute($communaute),
                'invitation_id' => $invitation->id,
            ], "invitation:{$invitation->id}", User::query()->find($auteur->user_id));

            return $invitation;
        });
    }

    /**
     * Les invitations directes encore valables d'un lecteur.
     *
     * @return Collection<int, InvitationCommunaute>
     */
    public function recues(User $utilisateur): Collection
    {
        return InvitationCommunaute::sansCloisonnement()
            ->with(['auteur', 'communaute'])
            ->where('destinataire_id', $utilisateur->id)
            ->whereNull('revoquee_le')
            ->where('expire_le', '>', now())
            ->where('nombre_utilisations', 0)
            ->latest()
            ->get()
            ->filter(fn (InvitationCommunaute $invitation) => $invitation->communaute?->estActive() ?? false)
            ->values();
    }

    public function accepterDirecte(User $utilisateur, string $invitationId): Communaute
    {
        return DB::transaction(function () use ($utilisateur, $invitationId) {
            $invitation = $this->directe($utilisateur, $invitationId, verrouiller: true);
            $communaute = $invitation->communaute;

            [, $nouveau] = $this->ajout->executer($communaute, $utilisateur, $invitation->cree_par_id);
            $invitation->increment('nombre_utilisations');
            if ($nouveau) {
                $this->journal->enregistrer('membre.rejoint', $invitation, ['par' => 'invitation'], $communaute->id, $utilisateur);
            }
            $this->notifieur->marquerLues($utilisateur->id, "invitation:{$invitation->id}");

            return $communaute->refresh();
        });
    }

    public function declinerDirecte(User $utilisateur, string $invitationId): void
    {
        $invitation = $this->directe($utilisateur, $invitationId);
        $invitation->forceFill(['revoquee_le' => now(), 'revoquee_par_id' => $utilisateur->id])->save();
        $this->notifieur->marquerLues($utilisateur->id, "invitation:{$invitation->id}");
    }

    /** Introuvable (404) si l'invitation ne m'est pas adressée ou n'est plus valable. */
    private function directe(User $utilisateur, string $invitationId, bool $verrouiller = false): InvitationCommunaute
    {
        $invitation = InvitationCommunaute::sansCloisonnement()
            ->where('destinataire_id', $utilisateur->id)
            ->when($verrouiller, fn ($requete) => $requete->lockForUpdate())
            ->find($invitationId);
        $communaute = $invitation !== null ? Communaute::query()->find($invitation->communaute_id) : null;

        if ($invitation === null || $communaute === null || ! $invitation->estUtilisable() || ! $communaute->estActive()) {
            throw new NotFoundHttpException('Cette invitation n’est plus valable.');
        }
        $invitation->setRelation('communaute', $communaute);

        return $invitation;
    }

    /** Enregistre l'invitation avec un code neuf ; renvoie le code en clair (jamais stocké). */
    private function enregistrer(InvitationCommunaute $invitation): string
    {
        for ($essai = 0; ; $essai++) {
            $code = $this->codes->generer();
            $invitation->forceFill([
                'code_hache' => $this->codes->hacher($code),
                'code_fin' => substr($code, -4),
            ]);

            try {
                $invitation->save();

                return $code;
            } catch (UniqueConstraintViolationException $e) {
                if ($essai >= 2) {
                    throw $e; // Collision répétée : statistiquement impossible.
                }
            }
        }
    }
}
