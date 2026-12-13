<?php

namespace App\Services;

use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Écrit le journal d'activité.
 *
 * Règles : aucune donnée sensible (mot de passe, jeton, contenu de note) ;
 * les propriétés sont choisies explicitement par l'appelant ; l'adresse IP
 * est tronquée (dernier octet IPv4 / 80 derniers bits IPv6 mis à zéro).
 */
class Journaliseur
{
    /** Clés interdites dans les propriétés, quelle que soit leur origine. */
    private const CLES_INTERDITES = ['password', 'mot_de_passe', 'token', 'jeton', 'remember_token', 'contenu', 'secret'];

    public function __construct(private readonly Request $requete) {}

    /**
     * @param  array<string, scalar|null>  $proprietes
     */
    public function enregistrer(
        string $action,
        ?Model $cible = null,
        array $proprietes = [],
        ?string $communauteId = null,
        ?User $acteur = null,
    ): JournalActivite {
        $acteur ??= $this->requete->user();

        $entree = new JournalActivite;
        $entree->forceFill([
            'user_id' => $acteur?->getAuthIdentifier(),
            'communaute_id' => $communauteId,
            'action' => $action,
            'cible_type' => $cible ? class_basename($cible) : null,
            'cible_id' => $cible?->getKey(),
            'proprietes' => $this->filtrer($proprietes) ?: null,
            'ip' => $this->tronquerIp($this->requete->ip()),
            'agent_utilisateur' => mb_substr((string) $this->requete->userAgent(), 0, 255) ?: null,
        ])->save();

        return $entree;
    }

    /**
     * @param  array<string, scalar|null>  $proprietes
     * @return array<string, scalar|null>
     */
    private function filtrer(array $proprietes): array
    {
        return array_filter(
            $proprietes,
            fn (string $cle) => ! in_array(mb_strtolower($cle), self::CLES_INTERDITES, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function tronquerIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }

        $binaire = @inet_pton($ip);

        if ($binaire === false) {
            return null;
        }

        return inet_ntop(substr($binaire, 0, 6).str_repeat("\0", 10)) ?: null;
    }
}
