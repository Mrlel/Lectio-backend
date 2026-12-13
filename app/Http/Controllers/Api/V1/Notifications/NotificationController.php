<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Mes notifications internes : personne d'autre ne les voit (404 sinon). */
class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtres = $request->validate(['etat' => ['sometimes', 'in:toutes,non_lues']]);
        $utilisateur = $this->utilisateur($request);

        $notifications = $utilisateur->notifications()
            ->reorder()->orderByDesc('updated_at')
            ->when(($filtres['etat'] ?? 'toutes') === 'non_lues', fn ($requete) => $requete->whereNull('read_at'))
            ->paginate(20);

        return NotificationResource::collection($notifications)
            ->additional(['meta' => ['non_lues' => $utilisateur->unreadNotifications()->count()]]);
    }

    /** Petit appel, répété régulièrement par l'interface (pastille de la cloche). */
    public function compteur(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'non_lues' => $this->utilisateur($request)->unreadNotifications()->count(),
        ]]);
    }

    public function lire(Request $request, string $notification): NotificationResource
    {
        $modele = $this->utilisateur($request)->notifications()->findOrFail($notification);
        $modele->markAsRead();

        return new NotificationResource($modele);
    }

    public function toutLire(Request $request): JsonResponse
    {
        $this->utilisateur($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['non_lues' => 0]]);
    }

    public function destroy(Request $request, string $notification): Response
    {
        $this->utilisateur($request)->notifications()->findOrFail($notification)->delete();

        return response()->noContent();
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
