<?php

namespace App\Models;

use App\Enums\TypeExercice;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une révision d'un mot (historique).
 *
 * @property string $id
 * @property string $user_id
 * @property string $mot_vocabulaire_id
 * @property TypeExercice $type_exercice
 * @property int $qualite
 * @property bool $reussie
 * @property int $niveau_avant
 * @property int $niveau_apres
 * @property Carbon $revisee_le
 * @property-read MotVocabulaire|null $mot
 */
class RevisionVocabulaire extends Model
{
    use HasUuids;

    protected $table = 'revisions_vocabulaire';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['type_exercice', 'qualite', 'reussie', 'niveau_avant', 'niveau_apres', 'revisee_le'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type_exercice' => TypeExercice::class,
            'qualite' => 'integer',
            'reussie' => 'boolean',
            'niveau_avant' => 'integer',
            'niveau_apres' => 'integer',
            'revisee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MotVocabulaire, $this>
     */
    public function mot(): BelongsTo
    {
        return $this->belongsTo(MotVocabulaire::class, 'mot_vocabulaire_id')->withTrashed();
    }
}
