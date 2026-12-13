<?php

namespace App\Enums;

/** Notifications internes (cahier des charges, module J). */
enum TypeNotification: string
{
    case Invitation = 'invitation';
    case DemandeAdhesion = 'demande_adhesion';
    case DemandeAcceptee = 'demande_acceptee';
    case Commentaire = 'commentaire';
    case Reponse = 'reponse';
    case Reaction = 'reaction';
    case RappelObjectif = 'rappel_objectif';
}
