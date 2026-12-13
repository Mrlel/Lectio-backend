<?php

namespace App\Http\Controllers\Api\V1\Statistiques;

use App\Enums\PeriodeObjectif;
use App\Enums\StatutLecture;
use App\Http\Controllers\Controller;
use App\Models\Auteur;
use App\Models\LivreBibliotheque;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Statistiques personnelles d'une semaine, d'un mois ou d'une année,
 * calculées uniquement sur les données du compte connecté.
 */
class StatistiqueController extends Controller
{
    private const PERIODES = [
        'weekly' => PeriodeObjectif::Semaine,
        'monthly' => PeriodeObjectif::Mois,
        'yearly' => PeriodeObjectif::Annee,
    ];

    public function __invoke(Request $request, string $periode): JsonResponse
    {
        $donnees = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:+2 days'],
        ]);
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        $type = self::PERIODES[$periode];
        $jour = isset($donnees['date']) ? CarbonImmutable::parse($donnees['date']) : CarbonImmutable::today();
        [$debut, $fin] = $type->bornes($jour);
        $suivante = $fin->addDay();
        $premiere = $utilisateur->seances()->min('date_lecture');

        return response()->json(['data' => [
            'periode' => $type->value,
            'debut' => $debut->toDateString(),
            'fin' => $fin->toDateString(),
            'precedente' => $type->precedente($jour)->toDateString(),
            'suivante' => $suivante->lte(CarbonImmutable::today()) ? $suivante->toDateString() : null,
            'premiere_lecture' => $premiere === null ? null : substr((string) $premiere, 0, 10),
            'totaux' => $this->totaux($utilisateur, $debut, $fin),
            'precedents' => $this->totaux($utilisateur, ...$type->bornes($type->precedente($jour))),
            'serie' => $this->serie($utilisateur, $type, $debut, $fin),
            'livres' => $this->livres($utilisateur, $debut, $fin),
            'termines' => $this->termines($utilisateur, $debut, $fin),
        ]]);
    }

    /** @return array<string, int> */
    private function totaux(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $jours = [$debut->toDateString(), $fin->toDateString()];
        $instants = [$debut->startOfDay(), $fin->endOfDay()];
        $seances = $utilisateur->seances()
            ->whereBetween('date_lecture', $jours)
            ->selectRaw('COUNT(*) AS nombre, COALESCE(SUM(duree_minutes), 0) AS minutes, COALESCE(SUM(pages_lues), 0) AS pages, COUNT(DISTINCT date_lecture) AS jours')
            ->first();

        return [
            'minutes' => (int) $seances?->getAttribute('minutes'),
            'pages' => (int) $seances?->getAttribute('pages'),
            'seances' => (int) $seances?->getAttribute('nombre'),
            'jours_lecture' => (int) $seances?->getAttribute('jours'),
            'livres_termines' => $utilisateur->bibliotheque()
                ->where('statut', StatutLecture::Termine)->whereBetween('termine_le', $jours)->count(),
            'mots' => $utilisateur->mots()->whereBetween('created_at', $instants)->count(),
            'notes' => $utilisateur->notes()->whereBetween('created_at', $instants)->count()
                + $utilisateur->citations()->whereBetween('created_at', $instants)->count(),
        ];
    }

    /**
     * Un point par jour (semaine, mois) ou par mois (année), sans trou.
     *
     * @return list<array{cle: string, minutes: int, pages: int, seances: int}>
     */
    private function serie(User $utilisateur, PeriodeObjectif $type, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $parMois = $type === PeriodeObjectif::Annee;
        $cle = $parMois ? "DATE_FORMAT(date_lecture, '%Y-%m')" : 'date_lecture';
        $lignes = $utilisateur->seances()
            ->whereBetween('date_lecture', [$debut->toDateString(), $fin->toDateString()])
            ->selectRaw("{$cle} AS cle, SUM(duree_minutes) AS minutes, SUM(pages_lues) AS pages, COUNT(*) AS seances")
            ->groupByRaw($cle)
            ->get()
            ->keyBy(fn ($ligne) => substr((string) $ligne->getAttribute('cle'), 0, $parMois ? 7 : 10));

        $serie = [];
        for ($point = $debut; $point->lte($fin); $point = $parMois ? $point->addMonth() : $point->addDay()) {
            $cleePoint = $parMois ? $point->format('Y-m') : $point->toDateString();
            $ligne = $lignes->get($cleePoint);
            $serie[] = [
                'cle' => $cleePoint,
                'minutes' => (int) ($ligne?->getAttribute('minutes') ?? 0),
                'pages' => (int) ($ligne?->getAttribute('pages') ?? 0),
                'seances' => (int) ($ligne?->getAttribute('seances') ?? 0),
            ];
        }

        return $serie;
    }

    /**
     * Les cinq livres les plus lus (en temps) sur la période.
     *
     * @return list<array<string, mixed>>
     */
    private function livres(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $temps = $utilisateur->seances()
            ->whereBetween('date_lecture', [$debut->toDateString(), $fin->toDateString()])
            ->selectRaw('livre_bibliotheque_id, SUM(duree_minutes) AS minutes, SUM(pages_lues) AS pages, COUNT(*) AS seances')
            ->groupBy('livre_bibliotheque_id')
            ->orderByDesc('minutes')
            ->limit(5)
            ->get();
        $entrees = $utilisateur->bibliotheque()
            ->with('livre.auteurs')
            ->whereIn('id', $temps->pluck('livre_bibliotheque_id'))
            ->get()->keyBy('id');

        return $temps->map(function ($ligne) use ($entrees) {
            $entree = $entrees->get($ligne->getAttribute('livre_bibliotheque_id'));

            return $entree === null ? null : [
                ...$this->livre($entree),
                'minutes' => (int) $ligne->getAttribute('minutes'),
                'pages' => (int) $ligne->getAttribute('pages'),
                'seances' => (int) $ligne->getAttribute('seances'),
            ];
        })->filter()->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function termines(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        return $utilisateur->bibliotheque()
            ->with('livre.auteurs')
            ->where('statut', StatutLecture::Termine)
            ->whereBetween('termine_le', [$debut->toDateString(), $fin->toDateString()])
            ->orderBy('termine_le')
            ->limit(50)
            ->get()
            ->map(fn (LivreBibliotheque $entree) => [
                ...$this->livre($entree),
                'termine_le' => $entree->termine_le?->toDateString(),
                'appreciation' => $entree->appreciation,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function livre(LivreBibliotheque $entree): array
    {
        return [
            'id' => $entree->id,
            'livre_id' => $entree->livre->id,
            'titre' => $entree->livre->titre,
            'auteurs' => $entree->livre->auteurs->map(fn (Auteur $auteur) => $auteur->nom_complet)->values()->all(),
            'couverture_url' => $entree->livre->couvertureUrl(),
        ];
    }
}
