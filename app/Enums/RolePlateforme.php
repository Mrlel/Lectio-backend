<?php

namespace App\Enums;

/** Rôle global d'un compte, indépendant de toute communauté. */
enum RolePlateforme: string
{
    case Utilisateur = 'utilisateur';
    case SuperAdmin = 'super_admin';
}
