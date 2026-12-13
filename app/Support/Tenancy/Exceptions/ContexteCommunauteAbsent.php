<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

/**
 * Levée lorsqu'une donnée communautaire est lue ou écrite sans communauté
 * active. Le cloisonnement échoue « fermé » : mieux vaut une erreur qu'une
 * requête qui renverrait les données de toutes les communautés.
 */
class ContexteCommunauteAbsent extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aucune communauté active : accès aux données communautaires refusé.');
    }
}
