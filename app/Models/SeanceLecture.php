<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Séance de lecture consignée dans un carnet, pour un livre de la
 * bibliothèque de son auteur. Lisible par qui peut lire le carnet.
 *
 * @property string $id
 * @property string $user_id
 * @property string $carnet_lecture_id
 * @property string $livre_bibliotheque_id
 * @property Carbon $date_lecture
 * @property string|null $heure_debut
 * @property string|null $heure_fin
 * @property int|null $page_debut
 * @property int|null $page_fin
 * @property int $pages_lues
 * @property int $duree_minutes
 * @property string|null $resume
 * @property string|null $ressenti
 * @property string|null $notes_complementaires
 * @property Carbon|null $created_at
 * @property-read CarnetLecture $carnet
 * @property-read LivreBibliotheque $entree
 */
class SeanceLecture extends Model
{
    use HasUuids;

    protected $table = 'seances_lecture';

    public const CHAMPS = [
        'date_lecture', 'heure_debut', 'heure_fin', 'page_debut', 'page_fin',
        'pages_lues', 'duree_minutes', 'resume', 'ressenti', 'notes_complementaires',
    ];

    /** @var list<string> */
    protected $fillable = self::CHAMPS;

    /** @var array<string, mixed> */
    protected $attributes = [
        'heure_debut' => null,
        'heure_fin' => null,
        'page_debut' => null,
        'page_fin' => null,
        'resume' => null,
        'ressenti' => null,
        'notes_complementaires' => null,
    ];

    protected function casts(): array
    {
        return [
            'date_lecture' => 'date',
            'page_debut' => 'integer',
            'page_fin' => 'integer',
            'pages_lues' => 'integer',
            'duree_minutes' => 'integer',
        ];
    }

    /**
     * Le carnet reste lisible même supprimé logiquement (la séance est alors masquée par les contrôleurs).
     *
     * @return BelongsTo<CarnetLecture, $this>
     */
    public function carnet(): BelongsTo
    {
        return $this->belongsTo(CarnetLecture::class, 'carnet_lecture_id')->withTrashed();
    }

    /**
     * @return BelongsTo<LivreBibliotheque, $this>
     */
    public function entree(): BelongsTo
    {
        return $this->belongsTo(LivreBibliotheque::class, 'livre_bibliotheque_id');
    }

    /**
     * Mots de vocabulaire rencontrés pendant la séance.
     *
     * @return BelongsToMany<MotVocabulaire, $this>
     */
    public function mots(): BelongsToMany
    {
        return $this->belongsToMany(MotVocabulaire::class, 'mots_seance', 'seance_lecture_id', 'mot_vocabulaire_id');
    }
}
