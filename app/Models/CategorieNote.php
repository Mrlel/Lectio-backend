<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie personnelle de notes (libre, propre à chaque utilisateur).
 *
 * @property string $id
 * @property string $user_id
 * @property string $nom
 * @property string|null $couleur
 */
class CategorieNote extends Model
{
    use HasUuids;

    protected $table = 'categories_notes';

    /** @var list<string> */
    protected $fillable = ['nom', 'couleur'];

    /** @var array<string, mixed> */
    protected $attributes = ['couleur' => null];

    /**
     * @return HasMany<NoteLecture, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(NoteLecture::class, 'categorie_note_id');
    }
}
