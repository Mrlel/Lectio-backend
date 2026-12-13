<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\GererInvitations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\CreerInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Models\Communaute;
use App\Models\InvitationCommunaute;
use App\Models\User;
use App\Services\CodesInvitation;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Invitations de la communauté active (« Gestion des invitations »).
 * {invitation} est résolue dans la communauté (cloisonnement) : 404 sinon.
 */
class InvitationController extends Controller
{
    public function index(Request $request, Communaute $communaute): AnonymousResourceCollection
    {
        $this->authorize('inviter', $communaute);
        $validees = $request->validate(['etat' => ['nullable', 'in:actives,toutes']]);

        $invitations = InvitationCommunaute::query()
            ->with(['auteur', 'destinataire'])
            ->when(($validees['etat'] ?? 'actives') === 'actives', fn ($requete) => $requete
                ->whereNull('revoquee_le')
                ->where(fn ($sous) => $sous->whereNull('expire_le')->orWhere('expire_le', '>', now()))
                ->where(fn ($sous) => $sous->whereNull('utilisations_max')->orWhereColumn('nombre_utilisations', '<', 'utilisations_max')))
            ->latest()
            ->paginate(30);

        return InvitationResource::collection($invitations);
    }

    public function store(CreerInvitationRequest $request, Communaute $communaute, GererInvitations $invitations, CodesInvitation $codes): JsonResponse
    {
        $this->authorize('inviter', $communaute);
        $auteur = app(CommunauteCourante::class)->membre() ?? abort(403);

        [$invitation, $code] = $invitations->creer($auteur, $request->options());
        $formate = $codes->formater($code);

        return (new InvitationResource($invitation->load('auteur')))
            ->additional(['code' => $formate, 'lien' => rtrim((string) config('app.frontend_url'), '/').'/rejoindre#'.$formate])
            ->response()
            ->setStatusCode(201);
    }

    /** Inviter un lecteur précis, par son pseudo : il reçoit une notification. */
    public function inviterLecteur(Request $request, Communaute $communaute, GererInvitations $invitations): InvitationResource
    {
        $this->authorize('inviter', $communaute);
        $donnees = $request->validate(['pseudo' => ['required', 'string', 'max:40']], [], ['pseudo' => 'pseudo']);
        $auteur = app(CommunauteCourante::class)->membre() ?? abort(403);
        $destinataire = User::query()->where('pseudo', ltrim(trim($donnees['pseudo']), '@'))->first()
            ?? throw ValidationException::withMessages(['pseudo' => 'Aucun lecteur ne porte ce pseudo.']);

        return new InvitationResource($invitations->inviterLecteur($auteur, $destinataire)->load(['auteur', 'destinataire']));
    }

    public function destroy(Communaute $communaute, InvitationCommunaute $invitation, GererInvitations $invitations): InvitationResource
    {
        $this->authorize('inviter', $communaute);
        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);

        return new InvitationResource($invitations->revoquer($acteur, $invitation)->load('auteur'));
    }
}
