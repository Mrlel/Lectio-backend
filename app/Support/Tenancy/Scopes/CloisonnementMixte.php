<?php

namespace App\Support\Tenancy\Scopes;

use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Données « mixtes » (publications, commentaires, réactions, signalements) :
 * dans une communauté active, uniquement les siennes ; hors communauté,
 * uniquement l'espace public (`communaute_id` NULL). Une requête ne voit
 * jamais à la fois deux espaces : c'est l'équivalent, pour ces tables, de
 * l'échec fermé du cloisonnement communautaire.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class CloisonnementMixte implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $contexte = app(CommunauteCourante::class);
        $colonne = $model->qualifyColumn('communaute_id');

        $contexte->existe()
            ? $builder->where($colonne, $contexte->id())
            : $builder->whereNull($colonne);
    }
}
