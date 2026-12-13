<?php

namespace App\Models;

use App\Enums\NatureGrammaticale;
use App\Enums\StatutMot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Mot du vocabulaire personnel, avec son état de répétition espacée.
 *
 * @property string $id
 * @property string $user_id
 * @property string $mot
 * @property string $mot_normalise
 * @property string $definition
 * @property NatureGrammaticale $nature_grammaticale
 * @property string|null $exemple
 * @property list<string>|null $synonymes
 * @property list<string>|null $antonymes
 * @property string|null $livre_id
 * @property int|null $page
 * @property StatutMot $statut
 * @property int $niveau_maitrise
 * @property float $facteur_facilite
 * @property int $intervalle_jours
 * @property Carbon|null $prochaine_revision_le
 * @property int $nombre_revisions
 * @property Carbon|null $maitrise_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Livre|null $livre
 */
class MotVocabulaire extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'mots_vocabulaire';

    /** Champs saisis par l'utilisateur. */
    public const CHAMPS = ['mot', 'definition', 'nature_grammaticale', 'exemple', 'synonymes', 'antonymes', 'livre_id', 'page'];

    /** @var list<string> */
    protected $fillable = self::CHAMPS;

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'nouveau',
        'niveau_maitrise' => 0,
        'facteur_facilite' => 2.5,
        'intervalle_jours' => 0,
        'nombre_revisions' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nature_grammaticale' => NatureGrammaticale::class,
            'statut' => StatutMot::class,
            'synonymes' => 'array',
            'antonymes' => 'array',
            'page' => 'integer',
            'niveau_maitrise' => 'integer',
            'facteur_facilite' => 'float',
            'intervalle_jours' => 'integer',
            'nombre_revisions' => 'integer',
            'prochaine_revision_le' => 'datetime',
            'maitrise_le' => 'datetime',
        ];
    }

    /** Minuscules sans accents : recherche, index alphabétique, doublons. */
    public static function normaliser(string $mot): string
    {
        return Str::lower(Str::ascii(trim($mot)));
    }

    protected static function booted(): void
    {
        static::saving(function (MotVocabulaire $mot) {
            $mot->mot_normalise = self::normaliser($mot->mot);
        });
    }

    public function estARevoir(?Carbon $maintenant = null): bool
    {
        return $this->prochaine_revision_le !== null
            && $this->prochaine_revision_le->lte($maintenant ?? now());
    }

    /**
     * @return BelongsTo<Livre, $this>
     */
    public function livre(): BelongsTo
    {
        return $this->belongsTo(Livre::class)->withTrashed();
    }

    /**
     * @return BelongsToMany<SeanceLecture, $this>
     */
    public function seances(): BelongsToMany
    {
        return $this->belongsToMany(SeanceLecture::class, 'mots_seance', 'mot_vocabulaire_id', 'seance_lecture_id')
            ->withPivot('user_id', 'created_at');
    }

    /**
     * @return HasMany<RevisionVocabulaire, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(RevisionVocabulaire::class);
    }

    /**
     * @param  Builder<MotVocabulaire>  $requete
     */
    public function scopeARevoir(Builder $requete): void
    {
        $requete->whereNotNull('prochaine_revision_le')->where('prochaine_revision_le', '<=', now());
    }
}
