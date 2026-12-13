<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Valeur atteinte par un objectif sur une période. Toujours recalculée depuis
 * les données réelles (séances, livres terminés, mots ajoutés), jamais saisie.
 *
 * @property string $id
 * @property string $objectif_lecture_id
 * @property Carbon $debut_periode
 * @property Carbon $fin_periode
 * @property int $valeur_atteinte
 * @property int $valeur_cible
 * @property Carbon|null $atteint_le
 * @property Carbon $calcule_le
 */
class ProgressionObjectif extends Model
{
    use HasUuids;

    protected $table = 'progressions_objectif';

    /** @var list<string> */
    protected $fillable = ['debut_periode', 'fin_periode'];

    protected function casts(): array
    {
        return [
            'debut_periode' => 'date',
            'fin_periode' => 'date',
            'valeur_atteinte' => 'integer',
            'valeur_cible' => 'integer',
            'atteint_le' => 'datetime',
            'calcule_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<ObjectifLecture, $this> */
    public function objectif(): BelongsTo
    {
        return $this->belongsTo(ObjectifLecture::class, 'objectif_lecture_id');
    }

    public function estAtteinte(): bool
    {
        return $this->valeur_atteinte >= $this->valeur_cible;
    }
}
