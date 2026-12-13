<?php

namespace App\Models\Concerns;

use App\Enums\StatutCommunaute;
use App\Enums\StatutMembre;
use App\Enums\VisibiliteNote;
use App\Models\Communaute;
use App\Models\Livre;
use App\Models\SeanceLecture;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notes et citations : donnée personnelle, privée par défaut, éventuellement
 * partagée avec une communauté ou rendue publique (lecteurs connectés).
 *
 * @property VisibiliteNote $visibilite
 * @property string|null $communaute_id
 */
trait EstPartageable
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Communaute, $this>
     */
    public function communaute(): BelongsTo
    {
        return $this->belongsTo(Communaute::class);
    }

    /**
     * La fiche reste lisible même retirée du catalogue.
     *
     * @return BelongsTo<Livre, $this>
     */
    public function livre(): BelongsTo
    {
        return $this->belongsTo(Livre::class)->withTrashed();
    }

    /**
     * @return BelongsTo<SeanceLecture, $this>
     */
    public function seance(): BelongsTo
    {
        return $this->belongsTo(SeanceLecture::class, 'seance_lecture_id');
    }

    /**
     * Change la visibilité (colonnes cohérentes, cf. contraintes CHECK) ;
     * `partagee_le` date le passage de privé à partagé.
     */
    public function partager(VisibiliteNote $visibilite, ?string $communauteId = null): void
    {
        $etaitPrivee = $this->visibilite === VisibiliteNote::Privee;

        $this->forceFill([
            'visibilite' => $visibilite,
            'communaute_id' => $visibilite === VisibiliteNote::Communaute ? $communauteId : null,
            'partagee_le' => match (true) {
                $visibilite === VisibiliteNote::Privee => null,
                $etaitPrivee || $this->getAttribute('partagee_le') === null => now(),
                default => $this->getAttribute('partagee_le'),
            },
        ]);
    }

    /**
     * Contenus partagés avec une communauté dont l'auteur est toujours membre
     * actif (vérifié à chaque lecture).
     *
     * @param  Builder<static>  $requete
     */
    public function scopePartagesAvec(Builder $requete, string $communauteId): void
    {
        $table = $this->getTable();

        $requete->where("{$table}.communaute_id", $communauteId)
            ->where("{$table}.visibilite", VisibiliteNote::Communaute->value)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('membres_communaute')
                ->whereColumn('membres_communaute.user_id', "{$table}.user_id")
                ->whereColumn('membres_communaute.communaute_id', "{$table}.communaute_id")
                ->where('membres_communaute.statut', StatutMembre::Actif->value))
            ->whereHas('communaute', fn ($q) => $q->where('statut', '!=', StatutCommunaute::Suspendue));
    }
}
