<?php

namespace App\Http\Controllers\Api\V1\Profil;

use App\Enums\StatutLecture;
use App\Enums\StatutMot;
use App\Enums\TypeNotification;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Http\Resources\ObjectifResource;
use App\Models\ObjectifLecture;
use App\Models\User;
use App\Services\Objectifs\CalculObjectifs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Chiffres de l'écran « Aujourd'hui », calculés sur les seules données de
 * l'utilisateur connecté. Les objectifs s'y ajouteront avec leur module.
 */
class ResumeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $statuts = $utilisateur->bibliotheque()
            ->selectRaw('statut, COUNT(*) AS total')
            ->groupBy('statut')
            ->pluck('total', 'statut');
        $seances = $utilisateur->seances()
            ->selectRaw('COUNT(*) AS nombre, COALESCE(SUM(duree_minutes), 0) AS minutes, COALESCE(SUM(pages_lues), 0) AS pages')
            ->first();
        $parJour = $utilisateur->seances()
            ->where('date_lecture', '>=', now()->subDays(6)->toDateString())
            ->selectRaw('date_lecture, SUM(duree_minutes) AS minutes, SUM(pages_lues) AS pages')
            ->groupBy('date_lecture')
            ->get()
            ->keyBy(fn ($ligne) => substr((string) $ligne->getAttribute('date_lecture'), 0, 10));

        $semaine = [];
        for ($jour = 6; $jour >= 0; $jour--) {
            $date = now()->subDays($jour)->toDateString();
            $ligne = $parJour->get($date);
            $semaine[] = [
                'date' => $date,
                'minutes' => (int) ($ligne?->getAttribute('minutes') ?? 0),
                'pages' => (int) ($ligne?->getAttribute('pages') ?? 0),
            ];
        }

        return response()->json(['data' => [
            'livres' => [
                'termines' => (int) ($statuts[StatutLecture::Termine->value] ?? 0),
                'en_cours' => (int) ($statuts[StatutLecture::EnCours->value] ?? 0),
                'a_lire' => (int) ($statuts[StatutLecture::ALire->value] ?? 0),
            ],
            'seances' => (int) $seances?->getAttribute('nombre'),
            'minutes' => (int) $seances?->getAttribute('minutes'),
            'pages' => (int) $seances?->getAttribute('pages'),
            'notes' => $utilisateur->notes()->count() + $utilisateur->citations()->count(),
            'communautes' => $utilisateur->communautes()->count(),
            'vocabulaire' => [
                'total' => $utilisateur->mots()->count(),
                'maitrises' => $utilisateur->mots()->where('statut', StatutMot::Maitrise)->count(),
                'a_revoir' => $utilisateur->mots()->aRevoir()->count(),
            ],
            'serie' => $this->serie($utilisateur),
            'activite' => $this->activite($utilisateur, $request),
            'objectifs' => ObjectifResource::collection(
                $utilisateur->objectifs()->where('actif', true)
                    ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', today()->toDateString()))
                    ->orderBy('created_at')->limit(4)->get()
                    ->each(fn (ObjectifLecture $objectif) => app(CalculObjectifs::class)->courante($objectif)),
            )->resolve($request),
            'semaine' => $semaine,
        ]]);
    }

    /**
     * Les 5 derniers évènements de mon activité (séances, mots, notes,
     * citations, et ce qui s'est passé dans mes cercles), du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    private function activite(User $utilisateur, Request $request): array
    {
        $evenements = collect();

        $utilisateur->seances()->with('entree.livre')->latest()->limit(5)->get()
            ->each(fn ($seance) => $evenements->push([
                'type' => 'seance',
                'quand' => $seance->created_at,
                'minutes' => $seance->duree_minutes,
                'livre' => $seance->entree->livre->titre,
                'lien' => '/bibliotheque/'.$seance->livre_bibliotheque_id,
            ]));

        // Les mots ajoutés un même jour forment un seul évènement.
        $utilisateur->mots()
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(created_at) AS jour, COUNT(*) AS nombre, MAX(created_at) AS dernier')
            ->groupByRaw('DATE(created_at)')
            ->orderByDesc('dernier')->limit(5)->get()
            ->each(fn ($ligne) => $evenements->push([
                'type' => 'mots',
                'quand' => Carbon::parse((string) $ligne->getAttribute('dernier')),
                'nombre' => (int) $ligne->getAttribute('nombre'),
                'lien' => '/vocabulaire',
            ]));

        foreach (['note' => $utilisateur->notes(), 'citation' => $utilisateur->citations()] as $type => $relation) {
            $relation->with('livre')->latest()->limit(5)->get()
                ->each(fn ($contenu) => $evenements->push([
                    'type' => $type,
                    'quand' => $contenu->created_at,
                    'page' => $contenu->page,
                    'livre' => $contenu->livre->titre,
                    'lien' => '/notes',
                ]));
        }

        $utilisateur->notifications()->reorder()->latest('updated_at')
            ->whereIn('type', [TypeNotification::Commentaire->value, TypeNotification::Reponse->value, TypeNotification::Reaction->value, TypeNotification::DemandeAcceptee->value])
            ->limit(5)->get()
            ->each(fn ($notification) => $evenements->push([
                'type' => 'cercle',
                'quand' => $notification->updated_at,
                'notification' => (new NotificationResource($notification))->resolve($request),
            ]));

        return $evenements
            ->filter(fn (array $evenement) => $evenement['quand'] !== null)
            ->sortByDesc(fn (array $evenement) => $evenement['quand']->getTimestamp())
            ->take(5)
            ->map(fn (array $evenement) => [...$evenement, 'quand' => $evenement['quand']->toIso8601String()])
            ->values()
            ->all();
    }

    /** Jours de lecture consécutifs jusqu'à aujourd'hui (ou hier, si rien encore aujourd'hui). */
    private function serie(User $utilisateur): int
    {
        $jours = $utilisateur->seances()
            ->where('date_lecture', '>=', now()->subDays(400)->toDateString())
            ->distinct()->orderByDesc('date_lecture')
            ->pluck('date_lecture')
            ->map(fn ($date) => substr((string) $date, 0, 10))
            ->flip();

        $jour = now()->startOfDay();
        if (! isset($jours[$jour->toDateString()])) {
            $jour = $jour->subDay();
        }

        $serie = 0;
        while (isset($jours[$jour->toDateString()])) {
            $serie++;
            $jour = $jour->subDay();
        }

        return $serie;
    }
}
