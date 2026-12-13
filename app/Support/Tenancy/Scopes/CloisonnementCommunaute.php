<?php

namespace App\Support\Tenancy\Scopes;

use App\Support\Tenancy\CommunauteCourante;
use App\Support\Tenancy\Exceptions\ContexteCommunauteAbsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restreint toute requête d'un modèle communautaire à la communauté active.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class CloisonnementCommunaute implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $contexte = app(CommunauteCourante::class);

        if (! $contexte->existe()) {
            throw new ContexteCommunauteAbsent;
        }

        $builder->where($model->qualifyColumn('communaute_id'), $contexte->id());
    }
}
