<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $donnees */
        $donnees = $this->data;
        unset($donnees['cle']);

        return [
            'id' => $this->id,
            'type' => $this->type,
            'lue' => $this->read_at !== null,
            // Une notification regroupée remonte à chaque nouvel évènement.
            'cree_le' => $this->updated_at?->toIso8601String(),
            'donnees' => $donnees,
        ];
    }
}
