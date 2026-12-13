<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\GererInvitations;
use App\Http\Controllers\Controller;
use App\Models\InvitationCommunaute;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invitations adressées personnellement au lecteur connecté. */
class InvitationRecueController extends Controller
{
    public function __construct(private readonly GererInvitations $invitations) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->invitations->recues($this->utilisateur($request))
                ->map(fn (InvitationCommunaute $invitation) => [
                    'id' => $invitation->id,
                    'communaute' => [
                        'slug' => $invitation->communaute->slug,
                        'nom' => $invitation->communaute->nom,
                        'description' => $invitation->communaute->description,
                        'nombre_membres' => $invitation->communaute->nombre_membres,
                    ],
                    'invite_par' => $invitation->auteur?->name,
                    'expire_le' => $invitation->expire_le?->toIso8601String(),
                    'cree_le' => $invitation->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function accepter(Request $request, string $invitation): JsonResponse
    {
        $communaute = $this->invitations->accepterDirecte($this->utilisateur($request), $invitation);

        return response()->json(['data' => ['slug' => $communaute->slug, 'nom' => $communaute->nom]]);
    }

    public function decliner(Request $request, string $invitation): Response
    {
        $this->invitations->declinerDirecte($this->utilisateur($request), $invitation);

        return response()->noContent();
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
