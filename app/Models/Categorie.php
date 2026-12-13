<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Grande catégorie littéraire (Roman, Essai, Poésie…), référentiel global.
 *
 * @property int $id
 * @property string $nom
 * @property string $slug
 * @property string|null $description
 * @property bool $active
 * @property int $ordre
 */
class Categorie extends Model
{
    protected $table = 'categories';

    /** @var list<string> */
    protected $fillable = ['nom', 'slug', 'description', 'active', 'ordre'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'ordre' => 'integer'];
    }

    /**
     * @param  Builder<self>  $requete
     */
    public function scopeProposees(Builder $requete): void
    {
        $requete->where('active', true)->orderBy('ordre')->orderBy('nom');
    }
}
