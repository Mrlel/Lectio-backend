<?php

namespace App\Http\Controllers\Api\V1\Profil;

use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\ConfirmerParMotDePasseRequest;
use App\Http\Resources\SessionResource;
use App\Services\Journaliseur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gestion des sessions (appareils connectés) de l'utilisateur.
 */
class SessionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $sessionCourante = $request->hasSession() ? $request->session()->getId() : null;

        $sessions = DB::table('sessions')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        return SessionResource::collection(
            $sessions->map(fn (object $session) => new SessionResource($session, $sessionCourante))
        );
    }

    /** Ferme une autre session de l'utilisateur, désignée par son empreinte. */
    public function destroy(Request $request, string $empreinte, Journaliseur $journal): JsonResponse
    {
        $sessionCourante = $request->hasSession() ? $request->session()->getId() : null;

        $cible = DB::table('sessions')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->pluck('id')
            ->first(fn (string $id) => hash_equals(SessionResource::empreinte($id), $empreinte));

        if ($cible === null || $cible === $sessionCourante) {
            throw new NotFoundHttpException;
        }

        DB::table('sessions')->where('id', $cible)->delete();
        $journal->enregistrer('compte.session_fermee');

        return response()->json(null, 204);
    }

    /** Ferme toutes les autres sessions (confirmation par mot de passe). */
    public function destroyAutres(ConfirmerParMotDePasseRequest $request, Journaliseur $journal): JsonResponse
    {
        DB::table('sessions')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->when($request->hasSession(), fn ($requete) => $requete->where('id', '!=', $request->session()->getId()))
            ->delete();

        $journal->enregistrer('compte.autres_sessions_fermees');

        return response()->json(null, 204);
    }
}
