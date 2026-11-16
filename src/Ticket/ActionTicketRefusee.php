<?php

namespace App\Ticket;

/**
 * Action refusée par une règle des tickets au moment d'écrire (par exemple : le ticket a changé de statut
 * ou de responsable pendant que la page était ouverte). Le message est une clé de traduction.
 */
final class ActionTicketRefusee extends \DomainException
{
}
