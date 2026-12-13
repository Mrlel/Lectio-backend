<?php

namespace App\Enums;

enum TypeNote: string
{
    case IdeePrincipale = 'idee_principale';
    case PassageImportant = 'passage_important';
    case Reflexion = 'reflexion';
    case Question = 'question';
    case Critique = 'critique';
}
