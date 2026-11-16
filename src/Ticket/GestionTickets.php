<?php

namespace App\Ticket;

use App\Entity\Categorie;
use App\Entity\Commentaire;
use App\Entity\Equipement;
use App\Entity\HistoriqueStatut;
use App\Entity\Salle;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\ActionAudit;
use App\Enum\Impact;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Enum\VisibiliteCommentaire;
use App\Security\JournalAuditLogger;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Toutes les écritures sur les tickets passent par ici (US01, US05, US12 à US17, CdC §3.1).
 *
 * Pour chaque changement de statut ou de responsable, la même suite d'étapes (D-29) :
 *  1. ouvrir une transaction et VERROUILLER le ticket en base (SELECT … FOR UPDATE) ;
 *  2. relire son état réel et revérifier la règle (ReglesTickets) : entre l'affichage de la page et le
 *     clic, un collègue a pu agir ;
 *  3. modifier le ticket ET écrire la ligne d'historique, dans la même transaction ;
 *  4. valider, puis prévenir les personnes concernées.
 * Si deux techniciens cliquent « Prendre » au même instant, le second attend le premier, relit le ticket,
 * constate qu'il n'est plus libre et reçoit un refus : il n'y a jamais deux responsables.
 *
 * Il n'existe aucune méthode de suppression : un ticket se termine, il ne s'efface pas.
 */
final class GestionTickets
{
    /** Nombre de jours ouvrés laissés au déclarant pour confirmer ou rouvrir un ticket « Résolu » (CdC §3.1). */
    public const JOURS_AVANT_CLOTURE = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReglesTickets $regles,
        private readonly NotificationsTicket $notifications,
        private readonly JournalAuditLogger $journal,
    ) {
    }

    /** US01 : la priorité est calculée par le serveur à partir des deux questions (CdC §4.2). */
    public function declarer(
        Utilisateur $declarant,
        string $titre,
        string $description,
        Salle $salle,
        Categorie $categorie,
        Impact $impact,
        Urgence $urgence,
        ?Equipement $equipement = null,
    ): Ticket {
        if (!$this->regles->peutDeclarer($declarant)) {
            throw new ActionTicketRefusee('ticket.error.forbidden');
        }
        // L'équipement choisi doit se trouver dans la salle choisie, quoi qu'envoie le navigateur
        if (null !== $equipement && $equipement->getSalle()->getId() !== $salle->getId()) {
            throw new ActionTicketRefusee('ticket.error.equipment_room');
        }

        $priorite = MatricePriorite::suggerer($impact, $urgence);
        $ticket = new Ticket($declarant, $titre, $description, $salle, $categorie, $impact, $urgence, $priorite, $equipement);

        $this->entityManager->wrapInTransaction(function () use ($ticket, $declarant): void {
            $this->entityManager->persist($ticket);
            // Première ligne de l'historique : ancien statut NULL = création
            $this->entityManager->persist(new HistoriqueStatut($ticket, null, StatutTicket::Nouveau, $declarant));
        });

        $this->notifications->ticketDeclare($ticket);

        return $ticket;
    }

    public function commenter(Ticket $ticket, Utilisateur $auteur, string $contenu, bool $interne): Commentaire
    {
        $permis = $interne
            ? $this->regles->peutCommenterEnInterne($auteur, $ticket)
            : $this->regles->peutCommenter($auteur, $ticket);
        if (!$permis) {
            throw new ActionTicketRefusee('ticket.error.forbidden');
        }

        $commentaire = new Commentaire($ticket, $auteur, $contenu, $interne ? VisibiliteCommentaire::Interne : VisibiliteCommentaire::Public);
        $this->entityManager->persist($commentaire);
        $this->entityManager->flush();

        // Un commentaire interne ne déclenche aucune notification vers le déclarant
        if (!$interne) {
            $this->notifications->commentairePublic($ticket, $auteur);
        }

        return $commentaire;
    }

    /** « Prendre » : en un clic, sans justification ; l'historique dira « Pris en charge par … » (US15). */
    public function prendre(Ticket $ticket, Utilisateur $technicien): void
    {
        $this->transition(
            $ticket,
            $technicien,
            fn (Ticket $t): bool => $this->regles->peutPrendre($technicien, $t),
            StatutTicket::Assigne,
            $technicien,
            null,
        );
        $this->notifications->statutChange($ticket, $technicien);
    }

    /** Un autre technicien devient responsable : le statut ne change pas, la justification est obligatoire. */
    public function reprendre(Ticket $ticket, Utilisateur $technicien, string $justification): void
    {
        $this->transition(
            $ticket,
            $technicien,
            fn (Ticket $t): bool => $this->regles->peutReprendre($technicien, $t),
            null,
            $technicien,
            $this->exiger($justification),
        );
    }

    /** Affectation par un administrateur à un technicien (jamais à lui-même). */
    public function affecter(Ticket $ticket, Utilisateur $admin, Utilisateur $technicien, string $justification): void
    {
        if (!$this->regles->peutEtreAssigne($technicien)) {
            throw new ActionTicketRefusee('ticket.error.assignee');
        }

        $ancienStatut = $ticket->getStatut();
        $this->transition(
            $ticket,
            $admin,
            fn (Ticket $t): bool => $this->regles->peutAffecter($admin, $t),
            StatutTicket::Nouveau === $ancienStatut ? StatutTicket::Assigne : null,
            $technicien,
            // L'historique n'a pas de colonne « assigné » : on note à qui le ticket est confié
            sprintf('→ %s %s : %s', $technicien->getPrenom(), $technicien->getNom(), $this->exiger($justification)),
        );

        $this->notifications->ticketAffecte($ticket, $admin);
        if ($ticket->getStatut() !== $ancienStatut) {
            $this->notifications->statutChange($ticket, $admin, responsableDejaPrevenu: true);
        }
    }

    /**
     * Carte « Changer le statut » : seulement vers un statut permis à CE compte pour CE ticket.
     * La justification est obligatoire ; pour « Rejeté » c'est le motif, pour « Résolu » la solution apportée.
     */
    public function changerStatut(Ticket $ticket, Utilisateur $acteur, StatutTicket $nouveauStatut, string $justification): void
    {
        $this->transition(
            $ticket,
            $acteur,
            fn (Ticket $t): bool => \in_array($nouveauStatut, $this->regles->statutsPossibles($acteur, $t), true),
            $nouveauStatut,
            $ticket->getAssigne(),
            $this->exiger($justification),
        );
        $this->notifications->statutChange($ticket, $acteur);
    }

    /** Le déclarant retire sa déclaration, tant que personne ne l'a prise (US14). */
    public function annuler(Ticket $ticket, Utilisateur $declarant, string $justification): void
    {
        $this->transition(
            $ticket,
            $declarant,
            fn (Ticket $t): bool => $this->regles->peutAnnuler($declarant, $t),
            StatutTicket::Annule,
            null,
            $this->exiger($justification),
        );
        $this->notifications->statutChange($ticket, $declarant);
    }

    /** Le déclarant confirme que le problème est réglé : le ticket est clôturé (US13). */
    public function confirmer(Ticket $ticket, Utilisateur $declarant): void
    {
        $this->transition(
            $ticket,
            $declarant,
            fn (Ticket $t): bool => $this->regles->peutConfirmer($declarant, $t),
            StatutTicket::Cloture,
            $ticket->getAssigne(),
            null,
        );
        $this->notifications->statutChange($ticket, $declarant);
    }

    /** Le problème n'est pas réglé : retour à « En cours », avec le même technicien (« Rouvert », CdC §3). */
    public function rouvrir(Ticket $ticket, Utilisateur $declarant, string $justification): void
    {
        $this->transition(
            $ticket,
            $declarant,
            fn (Ticket $t): bool => $this->regles->peutRouvrir($declarant, $t),
            StatutTicket::EnCours,
            $ticket->getAssigne(),
            $this->exiger($justification),
        );
        $this->notifications->statutChange($ticket, $declarant);
    }

    /**
     * Clôture automatique (CdC §3.1, D-03) : ticket « Résolu » resté sans réponse 5 jours ouvrés.
     * L'auteur de la ligne d'historique est NULL : aucun humain n'a agi.
     *
     * @return bool faux si le ticket n'est plus concerné (confirmé ou rouvert entre-temps)
     */
    public function cloturerAutomatiquement(Ticket $ticket, \DateTimeImmutable $limite): bool
    {
        try {
            $this->transition(
                $ticket,
                null,
                static fn (Ticket $t): bool => StatutTicket::Resolu === $t->getStatut()
                    && null !== $t->getDateResolution()
                    && $t->getDateResolution() <= $limite,
                StatutTicket::Cloture,
                $ticket->getAssigne(),
                null,
            );
        } catch (ActionTicketRefusee) {
            return false;
        }

        $this->notifications->statutChange($ticket, null);

        return true;
    }

    /**
     * Le technicien ajuste la priorité suggérée (CdC §4.2). Ce n'est ni un statut ni une affectation :
     * le changement est tracé dans le journal d'audit, avec l'ancienne et la nouvelle valeur.
     */
    public function changerPriorite(Ticket $ticket, Utilisateur $acteur, Priorite $priorite, string $justification): void
    {
        $justification = $this->exiger($justification);
        if (!$this->regles->peutChangerLaPriorite($acteur, $ticket)) {
            throw new ActionTicketRefusee('ticket.error.forbidden');
        }
        if ($priorite === $ticket->getPriorite()) {
            throw new ActionTicketRefusee('ticket.error.same_priority');
        }

        $ancienne = $ticket->getPriorite();
        $ticket->setPriorite($priorite);
        $this->entityManager->flush();

        $this->journal->tracer(
            ActionAudit::PrioriteTicketChangee,
            $acteur,
            'ticket',
            $ticket->getId(),
            sprintf('%s > %s : %s', $ancienne->value, $priorite->value, $justification),
        );

        if (Priorite::Critique === $priorite) {
            $this->notifications->alerteCritique($ticket, $acteur);
        }
    }

    /**
     * Le cœur du cycle de vie : verrouiller, revérifier, modifier, historiser — ou ne rien faire du tout.
     *
     * @param callable(Ticket): bool $regle         vérifiée sur le ticket VERROUILLÉ et relu
     * @param StatutTicket|null      $nouveauStatut NULL = le statut ne change pas (changement de responsable)
     */
    private function transition(
        Ticket $ticket,
        ?Utilisateur $auteur,
        callable $regle,
        ?StatutTicket $nouveauStatut,
        ?Utilisateur $assigne,
        ?string $motif,
    ): void {
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();

        try {
            // SELECT … FOR UPDATE : la ligne est relue et réservée jusqu'à la fin de la transaction
            $this->entityManager->refresh($ticket, LockMode::PESSIMISTIC_WRITE);

            if (!$regle($ticket)) {
                throw new ActionTicketRefusee('ticket.error.changed');
            }

            $ancienStatut = $ticket->getStatut();
            $ticket->appliquerTransition($nouveauStatut ?? $ancienStatut, $assigne);
            $this->entityManager->persist(new HistoriqueStatut($ticket, $ancienStatut, $ticket->getStatut(), $auteur, $motif));
            $this->entityManager->flush();

            $connexion->commit();
        } catch (\Throwable $erreur) {
            // Rien n'est écrit : ni le ticket, ni l'historique
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }
            if ($erreur instanceof ActionTicketRefusee) {
                $this->entityManager->refresh($ticket); // on repart de l'état réel du ticket
            }

            throw $erreur;
        }
    }

    private function exiger(string $justification): string
    {
        $justification = trim($justification);
        if ('' === $justification) {
            throw new ActionTicketRefusee('ticket.error.justification');
        }

        return $justification;
    }
}
