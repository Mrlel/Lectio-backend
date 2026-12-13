<?php

namespace App\Models;

use App\Enums\TypeNote;
use App\Enums\VisibiliteNote;
use App\Models\Concerns\EstPartageable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Note de lecture (Markdown restreint, rendu sans HTML côté client).
 *
 * @property string $id
 * @property string $user_id
 * @property string $livre_id
 * @property string|null $seance_lecture_id
 * @property string|null $categorie_note_id
 * @property TypeNote $type
 * @property string|null $titre
 * @property string $contenu
 * @property int|null $page
 * @property Carbon|null $partagee_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $auteur
 * @property-read Communaute|null $communaute
 * @property-read Livre $livre
 * @property-read SeanceLecture|null $seance
 * @property-read CategorieNote|null $categorie
 */
class NoteLecture extends Model
{
    use EstPartageable, HasUuids, SoftDeletes;

    protected $table = 'notes_lecture';

    /** @var list<string> */
    protected $fillable = ['type', 'titre', 'contenu', 'page'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'titre' => null,
        'page' => null,
        'seance_lecture_id' => null,
        'categorie_note_id' => null,
        'visibilite' => 'privee',
        'communaute_id' => null,
        'partagee_le' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeNote::class,
            'visibilite' => VisibiliteNote::class,
            'page' => 'integer',
            'partagee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CategorieNote, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieNote::class, 'categorie_note_id');
    }
}
