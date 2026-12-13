<?php

namespace App\Models;

use App\Enums\VisibiliteNote;
use App\Models\Concerns\EstPartageable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Citation courte (600 caractères au plus) et toujours attribuée : on ne
 * reproduit pas un livre, on en garde un extrait.
 *
 * @property string $id
 * @property string $user_id
 * @property string $livre_id
 * @property string|null $seance_lecture_id
 * @property string $texte
 * @property string $attribution
 * @property int|null $page
 * @property string|null $commentaire
 * @property Carbon|null $partagee_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $auteur
 * @property-read Communaute|null $communaute
 * @property-read Livre $livre
 * @property-read SeanceLecture|null $seance
 */
class Citation extends Model
{
    use EstPartageable, HasUuids, SoftDeletes;

    protected $table = 'citations';

    public const LONGUEUR_MAX = 600;

    /** @var list<string> */
    protected $fillable = ['texte', 'attribution', 'page', 'commentaire'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'page' => null,
        'commentaire' => null,
        'seance_lecture_id' => null,
        'visibilite' => 'privee',
        'communaute_id' => null,
        'partagee_le' => null,
    ];

    protected function casts(): array
    {
        return [
            'visibilite' => VisibiliteNote::class,
            'page' => 'integer',
            'partagee_le' => 'datetime',
        ];
    }
}
