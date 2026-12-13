<?php

namespace App\Models;

use App\Enums\StatutCommunaute;
use App\Enums\StatutMembre;
use App\Enums\VisibiliteCarnet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Carnet de lecture. Donnée personnelle, éventuellement partagée en lecture
 * avec une communauté : ce n'est pas un modèle cloisonné par le tenant (un
 * carnet privé n'a pas de communauté), l'accès est vérifié par CarnetPolicy.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $communaute_id
 * @property string $titre
 * @property string|null $description
 * @property string|null $couleur
 * @property VisibiliteCarnet $visibilite
 * @property Carbon|null $archive_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $auteur
 * @property-read Communaute|null $communaute
 */
class CarnetLecture extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'carnets_lecture';

    /** @var list<string> */
    protected $fillable = ['titre', 'description', 'couleur'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'communaute_id' => null,
        'description' => null,
        'couleur' => null,
        'visibilite' => 'prive',
        'archive_le' => null,
    ];

    protected function casts(): array
    {
        return [
            'visibilite' => VisibiliteCarnet::class,
            'archive_le' => 'datetime',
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
     * @return BelongsTo<Communaute, $this>
     */
    public function communaute(): BelongsTo
    {
        return $this->belongsTo(Communaute::class);
    }

    /**
     * @return HasMany<SeanceLecture, $this>
     */
    public function seances(): HasMany
    {
        return $this->hasMany(SeanceLecture::class);
    }

    public function estArchive(): bool
    {
        return $this->archive_le !== null;
    }

    /** Partage ou rend privé (les deux colonnes restent cohérentes, cf. contrainte CHECK). */
    public function partagerAvec(?string $communauteId): void
    {
        $this->forceFill([
            'communaute_id' => $communauteId,
            'visibilite' => $communauteId === null ? VisibiliteCarnet::Prive : VisibiliteCarnet::Communaute,
        ]);
    }

    /**
     * Carnets partagés avec une communauté et dont l'auteur en est toujours
     * membre actif (vérifié à chaque lecture, pas seulement à l'écriture).
     *
     * @param  Builder<self>  $requete
     */
    public function scopePartagesAvec(Builder $requete, string $communauteId): void
    {
        $requete->where('carnets_lecture.communaute_id', $communauteId)
            ->where('carnets_lecture.visibilite', VisibiliteCarnet::Communaute)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('membres_communaute')
                ->whereColumn('membres_communaute.user_id', 'carnets_lecture.user_id')
                ->whereColumn('membres_communaute.communaute_id', 'carnets_lecture.communaute_id')
                ->where('membres_communaute.statut', StatutMembre::Actif->value))
            ->whereHas('communaute', fn ($q) => $q->where('statut', '!=', StatutCommunaute::Suspendue));
    }
}
