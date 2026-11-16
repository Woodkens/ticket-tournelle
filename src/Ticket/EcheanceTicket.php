<?php

namespace App\Ticket;

use App\Entity\Ticket;
use App\Enum\Priorite;

/**
 * Délai cible de prise en charge (CdC §4.2, H5) : 2 heures pour un ticket critique, puis 1, 3 ou 10 jours
 * ouvrés. C'est un repère affiché aux techniciens, pas un engagement calculé à la minute.
 */
final class EcheanceTicket
{
    public static function pour(Ticket $ticket): \DateTimeImmutable
    {
        $creation = $ticket->getDateCreation();

        return match ($ticket->getPriorite()) {
            Priorite::Critique => $creation->modify('+2 hours'),
            Priorite::Haute => JoursOuvres::ajouter($creation, 1),
            Priorite::Moyenne => JoursOuvres::ajouter($creation, 3),
            Priorite::Basse => JoursOuvres::ajouter($creation, 10),
        };
    }
}
