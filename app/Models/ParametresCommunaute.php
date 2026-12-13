<?php

namespace App\Models;

use App\Enums\ModeAdhesion;
use App\Support\Tenancy\Concerns\AppartientACommunaute;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres propres à une communauté (relation 1–1).
 *
 * @property string $communaute_id
 * @property ModeAdhesion $mode_adhesion
 * @property bool $membres_peuvent_inviter
 * @property bool $moderation_prealable
 * @property string|null $regles
 * @property string $langue
 */
class ParametresCommunaute extends Model
{
    use AppartientACommunaute;

    protected $table = 'parametres_communaute';

    protected $primaryKey = 'communaute_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['mode_adhesion', 'membres_peuvent_inviter', 'moderation_prealable', 'regles', 'langue'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'mode_adhesion' => 'sur_demande',
        'membres_peuvent_inviter' => false,
        'moderation_prealable' => false,
        'langue' => 'fr',
        'regles' => null,
    ];

    protected function casts(): array
    {
        return [
            'mode_adhesion' => ModeAdhesion::class,
            'membres_peuvent_inviter' => 'boolean',
            'moderation_prealable' => 'boolean',
        ];
    }
}
