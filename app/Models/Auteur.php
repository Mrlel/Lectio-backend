<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Personne ayant contribué à un ouvrage (catalogue global).
 *
 * @property string $id
 * @property string $nom_complet
 * @property string $nom_tri
 * @property string|null $biographie
 * @property string|null $cree_par_id
 * @property-read object{role: string, ordre: int}|null $pivot
 */
class Auteur extends Model
{
    use HasUuids;

    protected $table = 'auteurs';

    /** @var list<string> */
    protected $fillable = ['nom_complet', 'nom_tri', 'biographie'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'biographie' => null,
        'cree_par_id' => null,
    ];

    /**
     * @return BelongsToMany<Livre, $this>
     */
    public function livres(): BelongsToMany
    {
        return $this->belongsToMany(Livre::class, 'auteur_livre')->withPivot(['role', 'ordre']);
    }

    /** Nom normalisé pour la saisie : espaces superflus retirés. */
    public static function nettoyerNom(string $nom): string
    {
        return Str::of($nom)->squish()->limit(150, '')->toString();
    }

    /** Clé de tri « Nom, Prénom » : « Victor Hugo » → « Hugo, Victor ». */
    public static function nomDeTri(string $nomComplet): string
    {
        $mots = explode(' ', self::nettoyerNom($nomComplet));

        if (count($mots) < 2) {
            return $mots[0];
        }

        $nom = array_pop($mots);

        return Str::limit($nom.', '.implode(' ', $mots), 150, '');
    }
}
