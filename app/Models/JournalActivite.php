<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Entrée du journal d'activité (écrite par App\Services\JournalActivite).
 *
 * @property int $id
 * @property string|null $user_id
 * @property string|null $communaute_id
 * @property string $action
 * @property string|null $cible_type
 * @property string|null $cible_id
 * @property array<string, mixed>|null $proprietes
 * @property string|null $ip
 * @property Carbon $created_at
 */
class JournalActivite extends Model
{
    protected $table = 'journaux_activite';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['proprietes' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
