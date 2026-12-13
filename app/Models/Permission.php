<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Permission communautaire (référentiel global).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $groupe
 * @property string|null $description
 */
class Permission extends Model
{
    protected $table = 'permissions';

    protected $guarded = ['*'];
}
