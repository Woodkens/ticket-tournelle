<?php

namespace App\Command;

use App\Repository\TicketRepository;
use App\Ticket\GestionTickets;
use App\Ticket\JoursOuvres;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Clôture automatique (CdC §3.1, US13) : un ticket « Résolu » que son déclarant n'a ni confirmé ni rouvert
 * pendant 5 jours ouvrés passe à « Clôturé ». La ligne d'historique a un auteur NULL : c'est le système (D-03).
 *
 * À lancer par cron sur le serveur, une fois par jour ouvré, par exemple à 7 h :
 *   0 7 * * 1-5  www-data  php /var/www/ticket-tournelle/bin/console app:tickets:cloturer-resolus --env=prod
 *
 * La commande peut tourner plusieurs fois sans risque : un ticket déjà clôturé, confirmé ou rouvert
 * entre-temps est simplement ignoré.
 */
#[AsCommand(
    name: 'app:tickets:cloturer-resolus',
    description: 'Clôture les tickets « Résolu » restés sans réponse pendant 5 jours ouvrés.',
)]
final class CloturerTicketsResolusCommand extends Command
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly GestionTickets $gestion,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Montre les tickets concernés sans rien modifier.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $essai = (bool) $input->getOption('dry-run');

        // Résolus depuis au moins 5 jours ouvrés (lundi à vendredi, H16)
        $limite = JoursOuvres::retirer(new \DateTimeImmutable(), GestionTickets::JOURS_AVANT_CLOTURE);
        $candidats = $this->tickets->resolusAvant($limite);

        $clotures = 0;
        foreach ($candidats as $ticket) {
            if ($essai) {
                $io->writeln(sprintf('Ticket #%d : résolu le %s (UTC), serait clôturé.', $ticket->getId(), $ticket->getDateResolution()?->format('d/m/Y H:i')));
                continue;
            }
            if ($this->gestion->cloturerAutomatiquement($ticket, $limite)) {
                ++$clotures;
            }
        }

        $essai
            ? $io->note(sprintf('%d ticket(s) concerné(s). Aucune modification (--dry-run).', \count($candidats)))
            : $io->success(sprintf('%d ticket(s) clôturé(s) automatiquement.', $clotures));

        return Command::SUCCESS;
    }
}
