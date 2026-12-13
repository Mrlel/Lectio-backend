<?php

namespace App\Models;

use App\Enums\StatutPublication;
use App\Enums\TypePublication;
use App\Support\Tenancy\Concerns\AppartientACommunauteOuEspacePublic;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Publication d'une communauté, ou de l'espace public (`communaute_id` NULL).
 *
 * @property string $id
 * @property string|null $communaute_id
 * @property string $user_id
 * @property TypePublication $type
 * @property string $contenu
 * @property string|null $livre_id
 * @property string|null $note_lecture_id
 * @property string|null $citation_id
 * @property int|null $appreciation
 * @property int|null $page_atteinte
 * @property int|null $pages_livre
 * @property StatutPublication $statut
 * @property bool $epinglee
 * @property string|null $moderee_par_id
 * @property Carbon|null $moderee_le
 * @property string|null $motif_moderation
 * @property int $nombre_commentaires
 * @property int $nombre_reactions
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 * @property-read User $auteur
 * @property-read Livre|null $livre
 * @property-read NoteLecture|null $note
 * @property-read Citation|null $citation
 * @property-read Communaute|null $communaute
 */
class Publication extends Model
{
    use AppartientACommunauteOuEspacePublic, HasUuids, SoftDeletes;

    protected $table = 'publications';

    /** @var list<string> */
    protected $fillable = ['type', 'contenu', 'livre_id', 'note_lecture_id', 'citation_id', 'appreciation'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'publiee',
        'epinglee' => false,
        'nombre_commentaires' => 0,
        'nombre_reactions' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => TypePublication::class,
            'statut' => StatutPublication::class,
            'epinglee' => 'boolean',
            'appreciation' => 'integer',
            'page_atteinte' => 'integer',
            'pages_livre' => 'integer',
            'moderee_le' => 'datetime',
            'nombre_commentaires' => 'integer',
            'nombre_reactions' => 'integer',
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
     * La fiche reste lisible même retirée du catalogue.
     *
     * @return BelongsTo<Livre, $this>
     */
    public function livre(): BelongsTo
    {
        return $this->belongsTo(Livre::class)->withTrashed();
    }

    /**
     * @return BelongsTo<NoteLecture, $this>
     */
    public function note(): BelongsTo
    {
        return $this->belongsTo(NoteLecture::class, 'note_lecture_id');
    }

    /**
     * @return BelongsTo<Citation, $this>
     */
    public function citation(): BelongsTo
    {
        return $this->belongsTo(Citation::class);
    }

    /**
     * @return HasMany<Commentaire, $this>
     */
    public function commentaires(): HasMany
    {
        return $this->hasMany(Commentaire::class);
    }

    public function estVisiblePourTous(): bool
    {
        return $this->statut === StatutPublication::Publiee;
    }
}
