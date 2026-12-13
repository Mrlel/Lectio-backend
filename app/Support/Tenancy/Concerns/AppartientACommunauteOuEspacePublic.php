<?php

namespace App\Support\Tenancy\Concerns;

use App\Models\Communaute;
use App\Support\Tenancy\CommunauteCourante;
use App\Support\Tenancy\Scopes\CloisonnementMixte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modèle dont la table porte un `communaute_id` NULLABLE : la donnée vit soit
 * dans une communauté, soit dans l'espace public (NULL).
 *
 * - Lecture : uniquement l'espace actif (communauté courante, sinon public).
 * - Création : `communaute_id` imposé par le contexte, jamais par le client.
 * - Modification : changer d'espace est interdit.
 *
 * @mixin Model
 */
trait AppartientACommunauteOuEspacePublic
{
    public static function bootAppartientACommunauteOuEspacePublic(): void
    {
        static::addGlobalScope(new CloisonnementMixte);

        static::creating(function (Model $modele): void {
            $modele->setAttribute('communaute_id', app(CommunauteCourante::class)->id());
        });

        static::updating(function (Model $modele): void {
            if ($modele->isDirty('communaute_id')) {
                throw new \LogicException('Une ressource ne peut pas changer d’espace.');
            }
        });
    }

    /**
     * Requête sans cloisonnement : code serveur de confiance seulement
     * (favoris refiltrés, administration). Chaque usage filtre lui-même.
     *
     * @return Builder<static>
     */
    public static function sansCloisonnement(): Builder
    {
        return static::query()->withoutGlobalScope(CloisonnementMixte::class);
    }

    /**
     * @return BelongsTo<Communaute, $this>
     */
    public function communaute(): BelongsTo
    {
        return $this->belongsTo(Communaute::class);
    }

    public function estPublic(): bool
    {
        return $this->getAttribute('communaute_id') === null;
    }
}
