<?php

namespace App\Enum;

/** « Pouvez-vous travailler en attendant ? » (CdC §4.2). Valeurs identiques à l'ENUM `urgence` du MPD. */
enum Urgence: string
{
    case Bloquant = 'bloquant';
    case Genant = 'genant';
    case PeutAttendre = 'peut_attendre';
}
