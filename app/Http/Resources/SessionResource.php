<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Session ouverte (appareil connecté). L'identifiant réel de session n'est
 * jamais renvoyé : il est remplacé par une empreinte non réutilisable.
 *
 * @property object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int} $resource
 */
class SessionResource extends JsonResource
{
    public function __construct(object $session, private readonly ?string $sessionCourante)
    {
        parent::__construct($session);
    }

    public static function empreinte(string $idSession): string
    {
        return substr(hash_hmac('sha256', $idSession, (string) config('app.key')), 0, 32);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->resource;

        return [
            'id' => self::empreinte($session->id),
            'adresse_ip' => $session->ip_address,
            'navigateur' => mb_substr((string) $session->user_agent, 0, 200),
            'derniere_activite' => date(DATE_ATOM, $session->last_activity),
            'est_courante' => $session->id === $this->sessionCourante,
        ];
    }
}
