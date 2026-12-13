<?php

namespace App\Models;

use App\Enums\FormatLivre;
use App\Enums\StatutLecture;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Présence d'un livre dans la bibliothèque personnelle d'un utilisateur,
 * avec son état de lecture. Donnée strictement personnelle : toujours lue
 * à partir de l'utilisateur authentifié (User::bibliotheque()).
 *
 * @property string $id
 * @property string $user_id
 * @property string $livre_id
 * @property StatutLecture $statut
 * @property FormatLivre $format
 * @property int $page_actuelle
 * @property Carbon|null $commence_le
 * @property Carbon|null $termine_le
 * @property int|null $appreciation
 * @property Carbon|null $derniere_lecture_le
 * @property string|null $fichier_chemin
 * @property string|null $fichier_nom
 * @property int|null $fichier_taille
 * @property Carbon|null $fichier_ajoute_le
 * @property int|null $fichier_page
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Livre $livre
 */
class LivreBibliotheque extends Model
{
    use HasUuids;

    protected $table = 'livres_bibliotheque';

    /** Champs personnels modifiables par l'utilisateur. */
    public const CHAMPS_SUIVI = ['statut', 'format', 'page_actuelle', 'commence_le', 'termine_le', 'appreciation'];

    /** @var list<string> */
    protected $fillable = self::CHAMPS_SUIVI;

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'a_lire',
        'format' => 'papier',
        'page_actuelle' => 0,
        'commence_le' => null,
        'termine_le' => null,
        'appreciation' => null,
        'derniere_lecture_le' => null,
    ];

    /**
     * Description du fichier PDF (sans son emplacement sur le disque).
     *
     * @return array{nom: string|null, taille: int|null, ajoute_le: string|null, page: int|null}|null
     */
    public function donneesFichier(): ?array
    {
        return $this->fichier_chemin === null ? null : [
            'nom' => $this->fichier_nom,
            'taille' => $this->fichier_taille,
            'ajoute_le' => $this->fichier_ajoute_le?->toIso8601String(),
            'page' => $this->fichier_page,
        ];
    }

    /** Le fichier du livre part avec l'entrée (retrait du livre). */
    protected static function booted(): void
    {
        static::deleted(function (LivreBibliotheque $entree) {
            if ($entree->fichier_chemin !== null) {
                Storage::disk((string) config('lectio.fichiers_livres.disque'))->delete($entree->fichier_chemin);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'statut' => StatutLecture::class,
            'format' => FormatLivre::class,
            'page_actuelle' => 'integer',
            'fichier_taille' => 'integer',
            'fichier_ajoute_le' => 'datetime',
            'fichier_page' => 'integer',
            'commence_le' => 'date',
            'termine_le' => 'date',
            'appreciation' => 'integer',
            'derniere_lecture_le' => 'datetime',
        ];
    }

    /**
     * Le livre reste lisible même s'il a été retiré du catalogue (suppression logique).
     *
     * @return BelongsTo<Livre, $this>
     */
    public function livre(): BelongsTo
    {
        return $this->belongsTo(Livre::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<SeanceLecture, $this>
     */
    public function seances(): HasMany
    {
        return $this->hasMany(SeanceLecture::class, 'livre_bibliotheque_id');
    }

    /** Pourcentage lu (0 à 100), si le nombre de pages est connu. */
    public function progression(): ?int
    {
        $pages = $this->livre->nombre_pages;

        if ($this->statut === StatutLecture::Termine) {
            return 100;
        }

        if ($pages === null || $pages === 0) {
            return null;
        }

        return (int) min(100, floor($this->page_actuelle * 100 / $pages));
    }
}
