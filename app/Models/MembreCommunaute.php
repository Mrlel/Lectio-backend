<?php

namespace App\Models;

use App\Enums\RoleCommunaute;
use App\Enums\StatutMembre;
use App\Support\Tenancy\Concerns\AppartientACommunaute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appartenance d'un utilisateur à une communauté, avec son rôle.
 *
 * @property string $id
 * @property string $communaute_id
 * @property string $user_id
 * @property int $role_id
 * @property StatutMembre $statut
 * @property Carbon $rejoint_le
 * @property string|null $invite_par_id
 * @property Carbon|null $exclu_le
 * @property string|null $exclu_par_id
 * @property string|null $motif_exclusion
 * @property-read Role $role
 * @property-read User $utilisateur
 */
class MembreCommunaute extends Model
{
    use AppartientACommunaute, HasUuids;

    protected $table = 'membres_communaute';

    /** Aucun champ n'est assignable en masse : rôle, statut et rattachements sont fixés par les actions. */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'actif',
        'invite_par_id' => null,
        'exclu_le' => null,
        'exclu_par_id' => null,
        'motif_exclusion' => null,
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutMembre::class,
            'rejoint_le' => 'datetime',
            'exclu_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function roleCommunaute(): RoleCommunaute
    {
        return $this->role->enum();
    }

    public function estProprietaire(): bool
    {
        return $this->roleCommunaute() === RoleCommunaute::Proprietaire;
    }

    public function estActif(): bool
    {
        return $this->statut === StatutMembre::Actif;
    }
}
