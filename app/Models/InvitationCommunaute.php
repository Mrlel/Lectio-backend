<?php

namespace App\Models;

use App\Support\Tenancy\Concerns\AppartientACommunaute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Invitation par lien ou code. Seule l'empreinte du code est conservée.
 *
 * @property string $id
 * @property string $communaute_id
 * @property string|null $cree_par_id
 * @property string|null $destinataire_id
 * @property string $code_hache
 * @property string $code_fin
 * @property string|null $libelle
 * @property int|null $utilisations_max
 * @property int $nombre_utilisations
 * @property Carbon|null $expire_le
 * @property Carbon|null $revoquee_le
 * @property string|null $revoquee_par_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class InvitationCommunaute extends Model
{
    use AppartientACommunaute, HasUuids;

    protected $table = 'invitations_communaute';

    protected $fillable = ['libelle', 'utilisations_max', 'expire_le'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'utilisations_max' => 'integer',
            'nombre_utilisations' => 'integer',
            'expire_le' => 'datetime',
            'revoquee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function destinataire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinataire_id');
    }

    /** « active », « expiree », « epuisee » ou « revoquee ». */
    public function etat(): string
    {
        return match (true) {
            $this->revoquee_le !== null => 'revoquee',
            $this->expire_le !== null && $this->expire_le->isPast() => 'expiree',
            $this->utilisations_max !== null && $this->nombre_utilisations >= $this->utilisations_max => 'epuisee',
            default => 'active',
        };
    }

    public function estUtilisable(): bool
    {
        return $this->etat() === 'active';
    }
}
