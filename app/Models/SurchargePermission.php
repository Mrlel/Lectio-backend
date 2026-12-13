<?php

namespace App\Models;

use App\Support\Tenancy\Concerns\AppartientACommunaute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Surcharge, pour une communauté, d'une permission par défaut d'un rôle.
 *
 * @property string $id
 * @property string $communaute_id
 * @property int $role_id
 * @property int $permission_id
 * @property bool $accordee
 */
class SurchargePermission extends Model
{
    use AppartientACommunaute, HasUuids;

    protected $table = 'permissions_communaute';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['accordee' => 'boolean'];
    }
}
