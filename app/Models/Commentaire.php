<?php

namespace App\Models;

use App\Enums\StatutCommentaire;
use App\Support\Tenancy\Concerns\AppartientACommunauteOuEspacePublic;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Commentaire d'une publication ; `parent_id` : réponse (un seul niveau).
 *
 * @property string $id
 * @property string $publication_id
 * @property string|null $communaute_id
 * @property string $user_id
 * @property string|null $parent_id
 * @property string $contenu
 * @property StatutCommentaire $statut
 * @property string|null $moderee_par_id
 * @property Carbon|null $moderee_le
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 * @property-read User $auteur
 * @property-read Publication $publication
 * @property-read Commentaire|null $parent
 */
class Commentaire extends Model
{
    use AppartientACommunauteOuEspacePublic, HasUuids, SoftDeletes;

    protected $table = 'commentaires';

    /** @var list<string> */
    protected $fillable = ['contenu'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'publie', 'parent_id' => null];

    protected function casts(): array
    {
        return [
            'statut' => StatutCommentaire::class,
            'moderee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Publication, $this>
     */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /**
     * @return BelongsTo<Commentaire, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Commentaire::class, 'parent_id');
    }

    /**
     * @return HasMany<Commentaire, $this>
     */
    public function reponses(): HasMany
    {
        return $this->hasMany(Commentaire::class, 'parent_id');
    }

    public function estMasque(): bool
    {
        return $this->statut === StatutCommentaire::Masque;
    }
}
