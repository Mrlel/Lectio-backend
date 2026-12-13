<?php

namespace App\Models;

use App\Enums\RoleCommunaute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rôle communautaire (référentiel global).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $niveau
 */
class Role extends Model
{
    protected $table = 'roles';

    protected $guarded = ['*'];

    /** @var array<string, int> */
    private static array $identifiants = [];

    public function enum(): RoleCommunaute
    {
        return RoleCommunaute::from($this->code);
    }

    /**
     * Identifiant en base d'un rôle, mis en cache pour la durée du processus.
     */
    public static function idPour(RoleCommunaute $role): int
    {
        return self::$identifiants[$role->value] ??= (int) self::query()->where('code', $role->value)->value('id');
    }

    public static function viderCache(): void
    {
        self::$identifiants = [];
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }
}
