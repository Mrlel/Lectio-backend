<?php

namespace App\Models;

use App\Enums\MotifSignalement;
use App\Enums\StatutSignalement;
use App\Support\Tenancy\Concerns\AppartientACommunauteOuEspacePublic;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Signalement d'une publication ou d'un commentaire, traité par les
 * modérateurs de la communauté (espace public : super administrateur).
 *
 * @property string $id
 * @property string $signale_par_id
 * @property string $cible_type
 * @property string $cible_id
 * @property string|null $communaute_id
 * @property MotifSignalement $motif
 * @property string|null $details
 * @property StatutSignalement $statut
 * @property string|null $traite_par_id
 * @property Carbon|null $traite_le
 * @property string|null $decision
 * @property bool $escalade
 * @property Carbon $created_at
 * @property-read User $signalePar
 */
class Signalement extends Model
{
    use AppartientACommunauteOuEspacePublic, HasUuids;

    protected $table = 'signalements';

    /** @var list<string> */
    protected $fillable = ['motif', 'details'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente', 'escalade' => false];

    protected function casts(): array
    {
        return [
            'motif' => MotifSignalement::class,
            'statut' => StatutSignalement::class,
            'traite_le' => 'datetime',
            'escalade' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signalePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signale_par_id');
    }
}
