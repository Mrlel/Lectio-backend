<?php

namespace App\Models;

use App\Enums\TypeReaction;
use App\Support\Tenancy\Concerns\AppartientACommunauteOuEspacePublic;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Réaction d'un lecteur à une publication ou à un commentaire (une par cible,
 * modifiable). `cible_type` vaut « publication » ou « commentaire ».
 *
 * @property string $id
 * @property string $user_id
 * @property string $cible_type
 * @property string $cible_id
 * @property string|null $communaute_id
 * @property TypeReaction $type
 */
class Reaction extends Model
{
    use AppartientACommunauteOuEspacePublic, HasUuids;

    public const PUBLICATION = 'publication';

    public const COMMENTAIRE = 'commentaire';

    protected $table = 'reactions';

    /** @var list<string> */
    protected $fillable = ['type'];

    protected function casts(): array
    {
        return ['type' => TypeReaction::class];
    }

    public static function typeDe(Publication|Commentaire $cible): string
    {
        return $cible instanceof Publication ? self::PUBLICATION : self::COMMENTAIRE;
    }
}
