<?php

namespace App\Support\Interactions;

use App\Enums\PermissionCommunaute;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Services\AutorisationsCommunaute;
use App\Support\Tenancy\CommunauteCourante;

/**
 * Espace où se déroule une interaction : la communauté active (fixée par le
 * middleware `communaute.membre`), ou l'espace public quand il n'y en a pas.
 * Les droits de modération n'existent que dans une communauté : l'espace
 * public est modéré par le super administrateur (phase 5).
 */
class EspaceCourant
{
    public function __construct(
        private readonly CommunauteCourante $contexte,
        private readonly AutorisationsCommunaute $autorisations,
    ) {}

    public function estPublic(): bool
    {
        return ! $this->contexte->existe();
    }

    public function communaute(): ?Communaute
    {
        return $this->contexte->communaute();
    }

    public function membre(): ?MembreCommunaute
    {
        return $this->contexte->membre();
    }

    /** Une communauté fermée est en lecture seule, même pour son propriétaire. */
    public function ecritureAutorisee(): bool
    {
        return $this->estPublic() || $this->communaute()?->estActive() === true;
    }

    public function peut(PermissionCommunaute $permission): bool
    {
        $membre = $this->membre();

        return $membre !== null && $this->autorisations->peut($membre, $permission);
    }

    public function peutModererPublications(): bool
    {
        return $this->peut(PermissionCommunaute::ModererPublications);
    }

    public function peutModererCommentaires(): bool
    {
        return $this->peut(PermissionCommunaute::ModererCommentaires);
    }
}
