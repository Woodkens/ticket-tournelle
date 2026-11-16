<?php

namespace App\Tests\Ticket;

use App\Entity\Utilisateur;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Tests\Support\BaseDeTestTrait;
use App\Tests\Support\TicketsDeTestTrait;
use App\Ticket\ActionTicketRefusee;
use App\Ticket\ReglesTickets;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le cycle de vie du CdC §3.1, statut par statut et rôle par rôle (D-28) : ce qui est permis,
 * et surtout ce qui ne l'est pas. Le test parcourt les 8 statuts.
 */
final class TransitionsTest extends KernelTestCase
{
    use BaseDeTestTrait;
    use TicketsDeTestTrait;

    private Utilisateur $declarant;
    private Utilisateur $technicien;
    private Utilisateur $autreTechnicien;
    private Utilisateur $admin;
    private Utilisateur $autreUtilisateur;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->viderLaBase();
        $this->creerSalle();

        $mdp = $this->motDePasseAleatoire();
        $this->declarant = $this->creerUtilisateur('declarant@latournelle.example', $mdp, nom: 'Martin', prenom: 'Claire');
        $this->autreUtilisateur = $this->creerUtilisateur('autre@latournelle.example', $mdp, nom: 'Bernard', prenom: 'Thomas');
        $this->technicien = $this->creerUtilisateur('tech@latournelle.example', $mdp, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->autreTechnicien = $this->creerUtilisateur('tech2@latournelle.example', $mdp, Role::Technicien, nom: 'Roux', prenom: 'Léa');
        $this->admin = $this->creerUtilisateur('admin+admin@latournelle.example', $mdp, Role::Admin, nom: 'Admin', prenom: 'Alice');
    }

    /**
     * Pour chaque statut : les statuts que le technicien ASSIGNÉ (ou un admin) peut donner avec la carte
     * « Changer le statut ». Rien d'autre n'est possible.
     *
     * @return iterable<string, array{StatutTicket, list<StatutTicket>}>
     */
    public static function statuts(): iterable
    {
        yield 'Nouveau' => [StatutTicket::Nouveau, [StatutTicket::Rejete]];
        yield 'Assigné' => [StatutTicket::Assigne, [StatutTicket::EnCours, StatutTicket::Rejete]];
        yield 'En cours' => [StatutTicket::EnCours, [StatutTicket::EnAttente, StatutTicket::Resolu]];
        yield 'En attente' => [StatutTicket::EnAttente, [StatutTicket::EnCours]];
        yield 'Résolu' => [StatutTicket::Resolu, []];
        yield 'Clôturé' => [StatutTicket::Cloture, []];
        yield 'Rejeté' => [StatutTicket::Rejete, []];
        yield 'Annulé' => [StatutTicket::Annule, []];
    }

    /** @param list<StatutTicket> $permisAuResponsable */
    #[DataProvider('statuts')]
    public function testDroitsDeChaqueRoleAChaqueStatut(StatutTicket $statut, array $permisAuResponsable): void
    {
        $regles = static::getContainer()->get(ReglesTickets::class);
        $ticket = $this->ticketAuStatut($statut, $this->declarant, $this->technicien);
        self::assertSame($statut, $ticket->getStatut());

        $nouveau = StatutTicket::Nouveau === $statut;
        $enTraitement = \in_array($statut, [StatutTicket::Assigne, StatutTicket::EnCours, StatutTicket::EnAttente], true);
        $ouvert = $nouveau || $enTraitement;

        // --- Carte « Changer le statut » ---
        self::assertSame($permisAuResponsable, $regles->statutsPossibles($this->admin, $ticket), 'administrateur');
        // Technicien assigné (un ticket « Nouveau » ou rejeté depuis « Nouveau » n'a pas de responsable)
        self::assertSame($permisAuResponsable, $regles->statutsPossibles($this->technicien, $ticket), 'technicien assigné');
        // Un AUTRE technicien ne change le statut que d'un ticket encore libre (pour le rejeter)
        self::assertSame($nouveau ? [StatutTicket::Rejete] : [], $regles->statutsPossibles($this->autreTechnicien, $ticket), 'autre technicien');
        // Le déclarant et un autre utilisateur n'ont jamais cette carte
        self::assertSame([], $regles->statutsPossibles($this->declarant, $ticket), 'déclarant');
        self::assertSame([], $regles->statutsPossibles($this->autreUtilisateur, $ticket), 'autre utilisateur');

        // --- Prendre, reprendre, affecter ---
        self::assertSame($nouveau, $regles->peutPrendre($this->technicien, $ticket));
        self::assertFalse($regles->peutPrendre($this->admin, $ticket), 'un admin n\'est jamais responsable');
        self::assertFalse($regles->peutPrendre($this->declarant, $ticket));
        self::assertSame($enTraitement, $regles->peutReprendre($this->autreTechnicien, $ticket));
        self::assertFalse($regles->peutReprendre($this->technicien, $ticket), 'déjà responsable, ou ticket libre');
        self::assertSame($ouvert, $regles->peutAffecter($this->admin, $ticket));
        self::assertFalse($regles->peutAffecter($this->technicien, $ticket));

        // --- Actions du déclarant ---
        self::assertSame($nouveau, $regles->peutAnnuler($this->declarant, $ticket));
        self::assertSame(StatutTicket::Resolu === $statut, $regles->peutConfirmer($this->declarant, $ticket));
        self::assertSame(StatutTicket::Resolu === $statut, $regles->peutRouvrir($this->declarant, $ticket));
        foreach ([$this->autreUtilisateur, $this->technicien, $this->admin] as $autre) {
            self::assertFalse($regles->peutAnnuler($autre, $ticket), 'seul le déclarant annule');
            self::assertFalse($regles->peutConfirmer($autre, $ticket), 'seul le déclarant confirme');
            self::assertFalse($regles->peutRouvrir($autre, $ticket), 'seul le déclarant rouvre');
        }

        // --- Voir, commenter, priorité ---
        foreach ([$this->declarant, $this->technicien, $this->autreTechnicien, $this->admin] as $lecteur) {
            self::assertTrue($regles->peutVoir($lecteur, $ticket));
            self::assertSame(!$statut->estFinal(), $regles->peutCommenter($lecteur, $ticket), 'lecture seule une fois terminé');
        }
        self::assertFalse($regles->peutVoir($this->autreUtilisateur, $ticket), 'un utilisateur ne voit que ses tickets');
        self::assertFalse($regles->peutCommenter($this->autreUtilisateur, $ticket));
        self::assertFalse($regles->peutCommenterEnInterne($this->declarant, $ticket), 'jamais de commentaire interne pour le déclarant');
        self::assertSame(!$statut->estFinal(), $regles->peutCommenterEnInterne($this->technicien, $ticket));
        self::assertSame($ouvert, $regles->peutChangerLaPriorite($this->technicien, $ticket));
        self::assertFalse($regles->peutChangerLaPriorite($this->declarant, $ticket));
    }

    public function testUneTransitionHorsTableEstRefuseeParLeService(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Assigne, $this->declarant, $this->technicien);

        // « Assigné » ne va pas directement à « Résolu », « Clôturé » ou « En attente »
        foreach ([StatutTicket::Resolu, StatutTicket::Cloture, StatutTicket::EnAttente, StatutTicket::Nouveau, StatutTicket::Annule] as $interdit) {
            try {
                $this->gestion()->changerStatut($ticket, $this->compte($this->technicien), $interdit, 'tentative');
                self::fail(sprintf('La transition Assigné -> %s aurait dû être refusée.', $interdit->value));
            } catch (ActionTicketRefusee $refus) {
                self::assertSame('ticket.error.changed', $refus->getMessage());
            }
        }

        // Rien n'a été écrit : ni le statut, ni l'historique (création + prise en charge)
        self::assertSame('assigne', $this->ticketEnBase($ticket->getId())['statut']);
        self::assertCount(2, $this->historiqueEnBase($ticket->getId()));
    }

    public function testUnTicketTermineNeBougePlus(): void
    {
        foreach ([StatutTicket::Cloture, StatutTicket::Rejete, StatutTicket::Annule] as $final) {
            $ticket = $this->ticketAuStatut($final, $this->declarant, $this->technicien);
            $lignes = \count($this->historiqueEnBase($ticket->getId()));

            foreach ([StatutTicket::EnCours, StatutTicket::Nouveau, StatutTicket::Resolu] as $cible) {
                try {
                    $this->gestion()->changerStatut($ticket, $this->compte($this->admin), $cible, 'tentative');
                    self::fail('Un ticket terminé ne se rouvre pas : on crée un nouveau ticket (CdC §3.1).');
                } catch (ActionTicketRefusee) {
                }
            }

            self::assertSame($final->value, $this->ticketEnBase($ticket->getId())['statut']);
            self::assertCount($lignes, $this->historiqueEnBase($ticket->getId()));
        }
    }

    public function testUnSeulResponsableALaFois(): void
    {
        $ticket = $this->declarerTicket($this->declarant);

        // Deux techniciens veulent le même ticket : le premier l'obtient…
        $this->gestion()->prendre($ticket, $this->compte($this->technicien));

        // … le second est refusé, parce que le ticket est relu et verrouillé avant d'écrire
        try {
            $this->gestion()->prendre($ticket, $this->compte($this->autreTechnicien));
            self::fail('Le second technicien aurait dû être refusé.');
        } catch (ActionTicketRefusee $refus) {
            self::assertSame('ticket.error.changed', $refus->getMessage());
        }

        self::assertEquals($this->technicien->getId(), $this->ticketEnBase($ticket->getId())['id_assigne']);
        self::assertCount(2, $this->historiqueEnBase($ticket->getId()), 'une seule ligne « prise en charge »');
    }

    public function testUnAdministrateurNEstJamaisResponsable(): void
    {
        $ticket = $this->declarerTicket($this->declarant);

        try {
            $this->gestion()->affecter($ticket, $this->compte($this->admin), $this->compte($this->admin), 'je m\'en occupe');
            self::fail('Un ticket ne s\'affecte pas à un administrateur (C5).');
        } catch (ActionTicketRefusee $refus) {
            self::assertSame('ticket.error.assignee', $refus->getMessage());
        }

        self::assertNull($this->ticketEnBase($ticket->getId())['id_assigne']);
    }

    public function testLaJustificationEstObligatoireSaufPourPrendreEtConfirmer(): void
    {
        $ticket = $this->declarerTicket($this->declarant);

        // « Prendre » : un clic, l'historique n'a pas de motif (l'écran affichera « Pris en charge par … »)
        $this->gestion()->prendre($ticket, $this->compte($this->technicien));
        self::assertNull($this->historiqueEnBase($ticket->getId())[1]['motif']);

        // Tout autre changement : justification vide refusée
        foreach (['', '   '] as $vide) {
            try {
                $this->gestion()->changerStatut($ticket, $this->compte($this->technicien), StatutTicket::EnCours, $vide);
                self::fail('Une justification vide aurait dû être refusée.');
            } catch (ActionTicketRefusee $refus) {
                self::assertSame('ticket.error.justification', $refus->getMessage());
            }
        }
        self::assertSame('assigne', $this->ticketEnBase($ticket->getId())['statut']);
    }

    public function testLeDeclarantAGardeSesDroitsQuelQueSoitSonRole(): void
    {
        // H15 : un technicien ou la direction qui déclare un ticket a les droits « les siens » de la matrice
        $regles = static::getContainer()->get(ReglesTickets::class);
        $direction = $this->creerUtilisateur('direction@latournelle.example', $this->motDePasseAleatoire(), Role::Direction, nom: 'Leroy', prenom: 'Hugo');

        foreach ([$direction, $this->autreTechnicien] as $declarant) {
            $ticket = $this->declarerTicket($declarant);
            self::assertTrue($regles->peutVoir($declarant, $ticket));
            self::assertTrue($regles->peutCommenter($declarant, $ticket));
            self::assertTrue($regles->peutAnnuler($declarant, $ticket));
        }

        // … mais la Direction ne voit toujours pas les tickets des autres, et l'admin ne déclare pas
        $ticketDUnAutre = $this->declarerTicket($this->declarant);
        self::assertFalse($regles->peutVoir($direction, $ticketDUnAutre));
        self::assertFalse($regles->peutVoirLaFile($direction));
        self::assertTrue($regles->peutDeclarer($direction));
        self::assertFalse($regles->peutDeclarer($this->admin));
    }

    public function testChaqueTransitionEcritUneLigneDHistorique(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Cloture, $this->declarant, $this->technicien);

        $historique = $this->historiqueEnBase($ticket->getId());
        self::assertSame(
            [[null, 'nouveau'], ['nouveau', 'assigne'], ['assigne', 'en_cours'], ['en_cours', 'resolu'], ['resolu', 'cloture']],
            array_map(static fn (array $ligne): array => [$ligne['ancien_statut'], $ligne['nouveau_statut']], $historique),
        );
        // Auteurs : le déclarant crée et confirme, le technicien fait le reste
        self::assertEquals($this->declarant->getId(), $historique[0]['id_auteur']);
        self::assertEquals($this->technicien->getId(), $historique[1]['id_auteur']);
        self::assertSame('Câble HDMI remplacé', $historique[3]['motif']);
        self::assertEquals($this->declarant->getId(), $historique[4]['id_auteur']);

        $enBase = $this->ticketEnBase($ticket->getId());
        self::assertNotNull($enBase['date_resolution']);
        self::assertNotNull($enBase['date_cloture']);
    }
}
