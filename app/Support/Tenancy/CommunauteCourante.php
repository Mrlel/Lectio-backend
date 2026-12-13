<?php

namespace App\Support\Tenancy;

use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Support\Tenancy\Exceptions\ContexteCommunauteAbsent;

/**
 * Communauté active (tenant) pour la requête en cours.
 *
 * Elle est définie exclusivement par le middleware ResoudreCommunaute, après
 * vérification de l'appartenance de l'utilisateur authentifié. Aucune donnée
 * envoyée par le client (corps, en-tête) ne permet de la choisir.
 *
 * Enregistrée en « scoped singleton » et réinitialisée au début de chaque requête.
 */
final class CommunauteCourante
{
    private ?Communaute $communaute = null;

    private ?MembreCommunaute $membre = null;

    public function definir(Communaute $communaute, ?MembreCommunaute $membre = null): void
    {
        if ($membre !== null && $membre->communaute_id !== $communaute->id) {
            throw new \LogicException('Le membre ne correspond pas à la communauté active.');
        }

        $this->communaute = $communaute;
        $this->membre = $membre;
    }

    public function oublier(): void
    {
        $this->communaute = null;
        $this->membre = null;
    }

    public function existe(): bool
    {
        return $this->communaute !== null;
    }

    public function communaute(): ?Communaute
    {
        return $this->communaute;
    }

    /** Communauté active ; lève une exception s'il n'y en a pas (échec fermé). */
    public function communauteOuEchec(): Communaute
    {
        return $this->communaute ?? throw new ContexteCommunauteAbsent;
    }

    public function id(): ?string
    {
        return $this->communaute?->id;
    }

    /** Adhésion de l'utilisateur courant à la communauté active. */
    public function membre(): ?MembreCommunaute
    {
        return $this->membre;
    }

    /**
     * Exécute un traitement dans le contexte d'une communauté, puis restaure le
     * contexte précédent (tâches planifiées, files d'attente, tests).
     *
     * @template T
     *
     * @param  callable(): T  $traitement
     * @return T
     */
    public function executerPour(Communaute $communaute, callable $traitement, ?MembreCommunaute $membre = null): mixed
    {
        [$precedente, $precedentMembre] = [$this->communaute, $this->membre];
        $this->definir($communaute, $membre);

        try {
            return $traitement();
        } finally {
            $this->communaute = $precedente;
            $this->membre = $precedentMembre;
        }
    }
}
