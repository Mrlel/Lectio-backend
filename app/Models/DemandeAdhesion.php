<?php

namespace App\Models;

use App\Enums\StatutDemande;
use App\Support\Tenancy\Concerns\AppartientACommunaute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Demande d'adhésion à une communauté publique.
 *
 * @property string $id
 * @property string $communaute_id
 * @property string $user_id
 * @property string|null $message
 * @property StatutDemande $statut
 * @property string|null $traitee_par_id
 * @property Carbon|null $traitee_le
 * @property string|null $motif_refus
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class DemandeAdhesion extends Model
{
    use AppartientACommunaute, HasUuids;

    protected $table = 'demandes_adhesion';

    protected $fillable = ['message'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutDemande::class,
            'traitee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function estEnAttente(): bool
    {
        return $this->statut === StatutDemande::EnAttente;
    }
}
