<?php

namespace App\Tests\Command;

use App\Entity\Utilisateur;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Tests\Support\BaseDeTestTrait;
use App\Tests\Support\TicketsDeTestTrait;
use App\Ticket\JoursOuvres;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Clôture automatique d'un ticket « Résolu » sans réponse après 5 jours ouvrés (CdC §3.1, US13, D-03).
 */
final class CloturerTicketsResolusCommandTest extends KernelTestCase
{
    use BaseDeTestTrait;
    use TicketsDeTestTrait;

    private CommandTester $commande;
    private Utilisateur $declarant;
    private Utilisateur $technicien;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->viderLaBase();
        $this->creerSalle();
        $this->declarant = $this->creerUtilisateur('claire.martin@latournelle.example', $this->motDePasseAleatoire());
        $this->technicien = $this->creerUtilisateur('nadia.petit@latournelle.example', $this->motDePasseAleatoire(), Role::Technicien);
        $this->commande = new CommandTester((new Application(self::$kernel))->find('app:tickets:cloturer-resolus'));
    }

    public function testUnTicketResoluDepuisPlusDe5JoursOuvresEstCloture(): void
    {
        $ancien = $this->resoluDepuis(6);
        $recent = $this->resoluDepuis(2);
        $enCours = $this->ticketAuStatut(StatutTicket::EnCours, $this->declarant, $this->technicien);
        $lignesAvant = \count($this->historiqueEnBase($ancien));

        self::assertSame(0, $this->commande->execute([]));
        self::assertStringContainsString('1 ticket(s) clôturé(s)', $this->commande->getDisplay());

        // Seul le ticket resté 6 jours ouvrés sans réponse est clôturé
        self::assertSame('cloture', $this->ticketEnBase($ancien)['statut']);
        self::assertNotNull($this->ticketEnBase($ancien)['date_cloture']);
        self::assertSame('resolu', $this->ticketEnBase($recent)['statut']);
        self::assertSame('en_cours', $this->ticketEnBase((int) $enCours->getId())['statut']);

        // Historique : une ligne de plus, SANS auteur (c'est le système, D-03)
        $historique = $this->historiqueEnBase($ancien);
        self::assertCount($lignesAvant + 1, $historique);
        $derniere = end($historique);
        self::assertSame(['resolu', 'cloture'], [$derniere['ancien_statut'], $derniere['nouveau_statut']]);
        self::assertNull($derniere['id_auteur']);

        // Le déclarant est prévenu (cloche + e-mail)
        $notifications = $this->connexionSql()->fetchFirstColumn(
            'SELECT canal FROM notification WHERE id_ticket = ? AND id_destinataire = ? ORDER BY id_notification DESC LIMIT 2',
            [$ancien, $this->declarant->getId()],
        );
        sort($notifications);
        self::assertSame(['email', 'in_app'], $notifications);
    }

    public function testLaCommandePeutEtreRelanceeSansRisque(): void
    {
        $ancien = $this->resoluDepuis(8);

        $this->commande->execute([]);
        $lignes = \count($this->historiqueEnBase($ancien));
        $this->commande->execute([]);

        self::assertStringContainsString('0 ticket(s) clôturé(s)', $this->commande->getDisplay());
        self::assertCount($lignes, $this->historiqueEnBase($ancien));
    }

    public function testModeEssaiNeModifieRien(): void
    {
        $ancien = $this->resoluDepuis(6);

        self::assertSame(0, $this->commande->execute(['--dry-run' => true]));

        self::assertStringContainsString(sprintf('Ticket #%d', $ancien), $this->commande->getDisplay());
        self::assertSame('resolu', $this->ticketEnBase($ancien)['statut']);
    }

    public function testLeWeekEndNeComptePas(): void
    {
        // Résolu il y a 5 jours ouvrés moins une heure : pas encore clôturé, quel que soit le jour du test
        $limite = JoursOuvres::retirer(new \DateTimeImmutable(), 5);
        $id = $this->resoluDepuis(0);
        // La date de création recule aussi : la base exige date_resolution >= date_creation (ck_ticket_dates)
        $this->connexionSql()->executeStatement(
            'UPDATE ticket SET date_creation = ?, date_resolution = ? WHERE id_ticket = ?',
            [$limite->modify('-1 day')->format('Y-m-d H:i:s'), $limite->modify('+1 hour')->format('Y-m-d H:i:s'), $id],
        );
        $this->oublierLesEntites();

        $this->commande->execute([]);

        self::assertSame('resolu', $this->ticketEnBase($id)['statut']);
    }

    /** Un ticket « Résolu » dont la résolution est reculée de N jours ouvrés. */
    private function resoluDepuis(int $joursOuvres): int
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Resolu, $this->declarant, $this->technicien);
        $id = (int) $ticket->getId();

        if ($joursOuvres > 0) {
            $date = JoursOuvres::retirer(new \DateTimeImmutable(), $joursOuvres)->modify('-1 hour');
            // La date de création recule aussi : la base exige date_resolution >= date_creation (ck_ticket_dates)
            $this->connexionSql()->executeStatement(
                'UPDATE ticket SET date_creation = ?, date_resolution = ? WHERE id_ticket = ?',
                [$date->modify('-1 day')->format('Y-m-d H:i:s'), $date->format('Y-m-d H:i:s'), $id],
            );
            $this->oublierLesEntites();
        }

        return $id;
    }
}
