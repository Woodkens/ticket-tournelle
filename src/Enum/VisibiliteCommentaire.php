<?php

namespace App\Enum;

/** Un commentaire interne n'est visible que des techniciens et des administrateurs (US17). */
enum VisibiliteCommentaire: string
{
    case Public = 'public';
    case Interne = 'interne';
}
