<?php

namespace App\Models;

use App\Enums\PeriodeObjectif;
use App\Enums\TypeObjectif;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Objectif de lecture personnel (« 4 livres par mois », « 20 minutes par jour »…).
 *
 * @property string $id
 * @property string $user_id
 * @property TypeObjectif $type
 * @property PeriodeObjectif $periode
 * @property int $valeur_cible
 * @property Carbon $date_debut
 * @property Carbon|null $date_fin
 * @property bool $actif
 * @property bool $rappel_actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProgressionObjectif|null $courante Progression de la période en cours (calculée).
 */
class ObjectifLecture extends Model
{
    use HasUuids;

    protected $table = 'objectifs_lecture';

    /** @var list<string> */
    protected $fillable = ['type', 'periode', 'valeur_cible', 'date_fin', 'actif', 'rappel_actif'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'actif' => true,
        'rappel_actif' => false,
    ];

    /** @var list<string> */
    protected $hidden = ['actif_cle'];

    protected function casts(): array
    {
        return [
            'type' => TypeObjectif::class,
            'periode' => PeriodeObjectif::class,
            'valeur_cible' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
            'rappel_actif' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<ProgressionObjectif, $this> */
    public function progressions(): HasMany
    {
        return $this->hasMany(ProgressionObjectif::class);
    }

    /** L'objectif a une date de fin déjà passée. */
    public function estTermine(): bool
    {
        return $this->date_fin !== null && $this->date_fin->lt(today());
    }
}
