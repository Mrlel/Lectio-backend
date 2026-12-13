<?php

namespace App\Support\Tenancy\Concerns;

use App\Models\Communaute;
use App\Support\Tenancy\CommunauteCourante;
use App\Support\Tenancy\Exceptions\ContexteCommunauteAbsent;
use App\Support\Tenancy\Scopes\CloisonnementCommunaute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * À utiliser sur tout modèle dont la table porte un `communaute_id` NOT NULL.
 *
 * - Lecture : filtre automatique sur la communauté active (échec fermé).
 * - Création : `communaute_id` imposé depuis la communauté active ; il n'est
 *   jamais « fillable » et ne provient donc jamais du client.
 * - Modification : changer de communauté est interdit.
 *
 * @mixin Model
 */
trait AppartientACommunaute
{
    public static function bootAppartientACommunaute(): void
    {
        static::addGlobalScope(new CloisonnementCommunaute);

        static::creating(function (Model $modele): void {
            $contexte = app(CommunauteCourante::class);

            if ($contexte->existe()) {
                $modele->setAttribute('communaute_id', $contexte->id());
            } elseif (! $modele->getAttribute('communaute_id')) {
                throw new ContexteCommunauteAbsent;
            }
        });

        static::updating(function (Model $modele): void {
            if ($modele->isDirty('communaute_id')) {
                throw new \LogicException('Une ressource ne peut pas changer de communauté.');
            }
        });
    }

    /**
     * Requête sans cloisonnement : réservée au code serveur de confiance
     * (administration globale, résolution de l'appartenance, listes
     * personnelles « mes communautés »). Chaque usage doit filtrer lui-même.
     *
     * @return Builder<static>
     */
    public static function sansCloisonnement(): Builder
    {
        return static::query()->withoutGlobalScope(CloisonnementCommunaute::class);
    }

    /**
     * @return BelongsTo<Communaute, $this>
     */
    public function communaute(): BelongsTo
    {
        return $this->belongsTo(Communaute::class);
    }
}
