<?php

namespace App\Ticket;

use App\Entity\Ticket;
use App\Enum\Priorite;

/**
 * Délai cible de prise en charge (CdC §4.2, H5) : 2 heures pour un ticket critique, puis 1, 3 ou 10 jours
 * ouvrés. C'est un repère affiché aux techniciens, et la base de l'indicateur « prise en charge dans les délais ».
 */
final class EcheanceTicket
{
    public static function pour(Ticket $ticket): \DateTimeImmutable
    {
        return self::calculer($ticket->getDateCreation(), $ticket->getPriorite());
    }

    public static function calculer(\DateTimeImmutable $creation, Priorite $priorite): \DateTimeImmutable
    {
        return match ($priorite) {
            Priorite::Critique => $creation->modify('+2 hours'),
            Priorite::Haute => JoursOuvres::ajouter($creation, 1),
            Priorite::Moyenne => JoursOuvres::ajouter($creation, 3),
            Priorite::Basse => JoursOuvres::ajouter($creation, 10),
        };
    }
}
