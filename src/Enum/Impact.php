<?php

namespace App\Enum;

/** « Qui est touché ? » (CdC §4.2). Valeurs identiques à l'ENUM `impact` du MPD. */
enum Impact: string
{
    case Etablissement = 'etablissement';
    case Salle = 'salle';
    case Personne = 'personne';
}
