<?php

namespace App\Enum;

/** Valeurs identiques à l'ENUM `canal` de la table notification (MPD). */
enum CanalNotification: string
{
    case Email = 'email';
    /** Notification affichée dans l'application : la cloche de l'en-tête. */
    case Application = 'in_app';
}
