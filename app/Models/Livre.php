<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Fiche bibliographique d'un ouvrage, partagée par toutes les bibliothèques
 * personnelles qui le contiennent (aucune duplication).
 *
 * @property string $id
 * @property string $titre
 * @property string|null $sous_titre
 * @property string|null $description
 * @property string|null $isbn_13
 * @property string|null $isbn_10
 * @property string|null $editeur
 * @property int|null $annee_publication
 * @property string|null $langue
 * @property int|null $nombre_pages
 * @property int|null $categorie_id
 * @property string|null $couverture_chemin
 * @property string|null $cree_par_id
 * @property Carbon|null $created_at
 * @property-read Categorie|null $categorie
 * @property-read Collection<int, Auteur> $auteurs
 * @property-read Collection<int, Genre> $genres
 */
class Livre extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'livres';

    /** Champs bibliographiques modifiables (jamais le créateur ni la couverture). */
    public const CHAMPS_FICHE = [
        'titre', 'sous_titre', 'description', 'isbn_13', 'isbn_10', 'editeur',
        'annee_publication', 'langue', 'nombre_pages', 'categorie_id',
    ];

    /** @var list<string> */
    protected $fillable = self::CHAMPS_FICHE;

    /** @var array<string, mixed> */
    protected $attributes = [
        'sous_titre' => null,
        'description' => null,
        'isbn_13' => null,
        'isbn_10' => null,
        'editeur' => null,
        'annee_publication' => null,
        'langue' => null,
        'nombre_pages' => null,
        'categorie_id' => null,
        'couverture_chemin' => null,
        'cree_par_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'annee_publication' => 'integer',
            'nombre_pages' => 'integer',
            'categorie_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Categorie, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    /**
     * Contributeurs, dans l'ordre de saisie.
     *
     * @return BelongsToMany<Auteur, $this>
     */
    public function auteurs(): BelongsToMany
    {
        return $this->belongsToMany(Auteur::class, 'auteur_livre')
            ->withPivot(['role', 'ordre'])
            ->orderByPivot('ordre');
    }

    /**
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'genre_livre')->orderBy('nom');
    }

    /**
     * Présences dans les bibliothèques personnelles. À n'utiliser que pour des
     * comptages : le contenu d'une bibliothèque n'est visible que de son propriétaire.
     *
     * @return HasMany<LivreBibliotheque, $this>
     */
    public function entreesBibliotheque(): HasMany
    {
        return $this->hasMany(LivreBibliotheque::class);
    }

    public function couvertureUrl(): ?string
    {
        return $this->couverture_chemin !== null
            ? Storage::disk('public')->url($this->couverture_chemin)
            : null;
    }

    /** Un autre utilisateur que celui-ci a-t-il ajouté le livre à sa bibliothèque ? */
    public function estPartageAvecDAutres(User $utilisateur): bool
    {
        return $this->entreesBibliotheque()->where('user_id', '!=', $utilisateur->id)->exists();
    }
}
