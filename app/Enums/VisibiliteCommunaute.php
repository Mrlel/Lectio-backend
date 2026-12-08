<?php

namespace App\Enums;

enum VisibiliteCommunaute: string
{
    /** Visible dans la découverte ; adhésion sur demande. */
    case Publique = 'publique';

    /** Invisible hors membres ; adhésion sur invitation ou validation. */
    case Privee = 'privee';
}
