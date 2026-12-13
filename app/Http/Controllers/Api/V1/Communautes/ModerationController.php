<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\LeverExclusion;
use App\Enums\StatutMembre;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProfilPublicResource;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Models\InvitationCommunaute;
use App\Models\JournalActivite;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Modération des membres : exclusions et journal d'activité de la communauté.
 * (La modération des publications arrive avec le module 7.)
 */
class ModerationController extends Controller
{
    /** Libellé de chaque action du journal (phrase dont l'acteur est le sujet). */
    private const LIBELLES = [
        'communaute.creee' => 'a créé la communauté',
        'communaute.modifiee' => 'a modifié les informations de la communauté',
        'communaute.parametres_modifies' => 'a modifié les paramètres',
        'communaute.permissions_modifiees' => 'a modifié les permissions des rôles',
        'communaute.fermee' => 'a fermé la communauté',
        'communaute.rouverte' => 'a rouvert la communauté',
        'communaute.propriete_transferee' => 'a transféré la propriété',
        'membre.rejoint' => 'a rejoint la communauté avec une invitation',
        'membre.depart' => 'a quitté la communauté',
        'membre.exclu' => 'a exclu',
        'membre.exclusion_levee' => 'a levé l’exclusion de',
        'membre.role_modifie' => 'a changé le rôle de',
        'invitation.creee' => 'a créé une invitation',
        'invitation.directe' => 'a invité',
        'invitation.revoquee' => 'a révoqué une invitation',
        'demande.envoyee' => 'a demandé à rejoindre la communauté',
        'demande.acceptee' => 'a accepté la demande de',
        'demande.refusee' => 'a refusé la demande de',
        'publication.approuvee' => 'a validé une publication de',
        'publication.masquee' => 'a masqué une publication de',
        'publication.retablie' => 'a rétabli une publication de',
        'publication.supprimee' => 'a supprimé une publication de',
        'publication.epinglee' => 'a épinglé une publication de',
        'publication.desepinglee' => 'a retiré l’épingle d’une publication de',
        'commentaire.masque' => 'a masqué un commentaire de',
        'commentaire.retabli' => 'a rétabli un commentaire de',
        'commentaire.supprime' => 'a supprimé un commentaire de',
        'signalement.traite' => 'a masqué un contenu signalé de',
        'signalement.rejete' => 'a classé sans suite un signalement visant',
    ];

    public function exclus(Communaute $communaute): JsonResponse
    {
        $this->authorize('gererExclusions', $communaute);

        $exclus = MembreCommunaute::query()
            ->with('utilisateur')
            ->where('statut', StatutMembre::Exclu)
            ->orderByDesc('exclu_le')
            ->paginate(30);
        $auteurs = User::query()->whereIn('id', $exclus->pluck('exclu_par_id')->filter())->pluck('name', 'id');

        return response()->json([
            'data' => $exclus->getCollection()->map(fn (MembreCommunaute $membre) => [
                'id' => $membre->id,
                'utilisateur' => new ProfilPublicResource($membre->utilisateur),
                'exclu_le' => $membre->exclu_le?->toIso8601String(),
                'motif' => $membre->motif_exclusion,
                'exclu_par' => $membre->exclu_par_id === null ? null : ['nom' => $auteurs[$membre->exclu_par_id] ?? null],
            ]),
            'meta' => ['current_page' => $exclus->currentPage(), 'last_page' => $exclus->lastPage(), 'total' => $exclus->total()],
        ]);
    }

    public function leverExclusion(Communaute $communaute, MembreCommunaute $membre, LeverExclusion $action): JsonResponse
    {
        $this->authorize('gererExclusions', $communaute);
        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);

        $action->executer($acteur, $membre);

        return response()->json(null, 204);
    }

    /** Journal de la communauté, sans adresse IP ni navigateur. */
    public function journal(Request $request, Communaute $communaute): JsonResponse
    {
        $this->authorize('consulterJournal', $communaute);

        $entrees = JournalActivite::query()
            ->with('acteur')
            ->where('communaute_id', $communaute->id)
            ->whereIn('action', array_keys(self::LIBELLES))
            ->orderByDesc('id')
            ->paginate(40);

        $cibles = $this->nomsDesCibles($entrees->getCollection());

        return response()->json([
            'data' => $entrees->getCollection()->map(fn (JournalActivite $entree) => [
                'id' => $entree->id,
                'action' => $entree->action,
                'libelle' => self::LIBELLES[$entree->action] ?? $entree->action,
                'acteur' => $entree->acteur === null ? null : ['nom' => $entree->acteur->name],
                'cible' => $cibles[$entree->id] ?? null,
                'le' => $entree->created_at->toIso8601String(),
            ]),
            'meta' => ['current_page' => $entrees->currentPage(), 'last_page' => $entrees->lastPage()],
        ]);
    }

    /**
     * Nom de la personne visée par chaque entrée (membre, demandeur), ou
     * description de l'invitation ; résolu en quelques requêtes groupées.
     *
     * @param  Collection<int, JournalActivite>  $entrees
     * @return array<int, string>
     */
    private function nomsDesCibles(Collection $entrees): array
    {
        $membres = MembreCommunaute::query()
            ->whereIn('id', $entrees->where('cible_type', 'MembreCommunaute')->pluck('cible_id')->filter())
            ->pluck('user_id', 'id');
        $demandes = DemandeAdhesion::query()
            ->whereIn('id', $entrees->where('cible_type', 'DemandeAdhesion')->pluck('cible_id')->filter())
            ->pluck('user_id', 'id');
        $invitations = InvitationCommunaute::query()
            ->whereIn('id', $entrees->where('cible_type', 'InvitationCommunaute')->pluck('cible_id')->filter())
            ->pluck('code_fin', 'id');
        $levees = $entrees->map(fn (JournalActivite $e) => $e->proprietes['utilisateur_id'] ?? null)->filter();
        $noms = User::query()->whereIn('id', $membres->values()->merge($demandes->values())->merge($levees)->unique())->pluck('name', 'id');

        $resultat = [];
        foreach ($entrees as $entree) {
            $id = (string) $entree->cible_id;
            $nom = match ($entree->cible_type) {
                'MembreCommunaute' => $noms[$membres[$id] ?? ($entree->proprietes['utilisateur_id'] ?? '')] ?? null,
                'DemandeAdhesion' => $entree->action === 'demande.envoyee' ? null : ($noms[$demandes[$id] ?? ''] ?? null),
                'InvitationCommunaute' => isset($invitations[$id]) ? 'code …'.$invitations[$id] : null,
                // Modération des contenus : la cible nommée est l'auteur du contenu.
                default => $noms[$entree->proprietes['utilisateur_id'] ?? ''] ?? null,
            };
            if ($nom !== null) {
                $resultat[$entree->id] = $nom;
            }
        }

        return $resultat;
    }
}
