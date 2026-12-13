<?php

namespace App\Http\Resources;

use App\Models\ObjectifLecture;
use App\Models\ProgressionObjectif;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin ObjectifLecture
 */
class ObjectifResource extends JsonResource
{
    /** @var Collection<int, ProgressionObjectif>|null Historique, sur la page d'un objectif. */
    public ?Collection $historique = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'periode' => $this->periode->value,
            'valeur_cible' => $this->valeur_cible,
            'date_debut' => $this->date_debut->toDateString(),
            'date_fin' => $this->date_fin?->toDateString(),
            'actif' => $this->actif,
            'rappel_actif' => $this->rappel_actif,
            'termine' => $this->estTermine(),
            'courante' => $this->whenLoaded('courante', fn () => $this->courante === null ? null : [
                ...self::periode($this->courante),
                ...$this->rythme($this->courante),
            ]),
            'historique' => $this->when(
                $this->historique !== null,
                fn () => $this->historique?->map(fn (ProgressionObjectif $p) => self::periode($p))->values(),
            ),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function periode(ProgressionObjectif $progression): array
    {
        $cible = max(1, $progression->valeur_cible);

        return [
            'debut' => $progression->debut_periode->toDateString(),
            'fin' => $progression->fin_periode->toDateString(),
            'valeur' => $progression->valeur_atteinte,
            'cible' => $progression->valeur_cible,
            'pourcentage' => min(100, (int) floor($progression->valeur_atteinte * 100 / $cible)),
            'atteint' => $progression->estAtteinte(),
            'atteint_le' => $progression->atteint_le?->toIso8601String(),
        ];
    }

    /**
     * Où l'on devrait en être aujourd'hui pour finir à temps (au prorata des jours).
     *
     * @return array<string, int>
     */
    private function rythme(ProgressionObjectif $progression): array
    {
        $aujourdhui = CarbonImmutable::today();
        $debut = CarbonImmutable::parse($progression->debut_periode);
        $fin = CarbonImmutable::parse($progression->fin_periode);
        $total = (int) $debut->diffInDays($fin) + 1;
        $ecoules = $aujourdhui->gt($fin) ? $total : max(0, (int) $debut->diffInDays($aujourdhui) + 1);

        return [
            'reste' => max(0, $progression->valeur_cible - $progression->valeur_atteinte),
            'jours_restants' => max(0, $total - $ecoules),
            'attendu' => (int) ceil($progression->valeur_cible * $ecoules / $total),
        ];
    }
}
