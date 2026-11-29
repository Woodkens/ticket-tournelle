<?php

namespace App\Ticket;

use App\Entity\Notification;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\CanalNotification;
use App\Enum\EvenementNotification;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\Mail\TicketMailer;
use App\Repository\UtilisateurRepository;
use App\Service\TachesApresReponse;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Qui est prévenu, et comment, quand il se passe quelque chose sur un ticket (CdC §3.1, US05, US08, D-30).
 *
 *  - la CLOCHE de l'en-tête (canal « in_app ») : jamais pour sa propre action, on sait ce qu'on vient de faire ;
 *  - l'E-MAIL : au déclarant à chaque changement de statut, aux techniciens pour un ticket critique,
 *    et au technicien à qui un administrateur affecte un ticket.
 *
 * Chaque envoi laisse une ligne dans la table `notification`. Si le relais SMTP est en panne,
 * la cloche fonctionne quand même (H6).
 */
final class NotificationsTicket
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly TicketMailer $mailer,
        private readonly TachesApresReponse $apresReponse,
    ) {
    }

    /** Nouveau ticket : accusé de réception au déclarant, alerte immédiate aux techniciens s'il est critique. */
    public function ticketDeclare(Ticket $ticket): void
    {
        $this->parEmail($ticket->getDeclarant(), $ticket, EvenementNotification::Statut);

        if (Priorite::Critique === $ticket->getPriorite()) {
            $this->alerteCritique($ticket, $ticket->getDeclarant());
        }

        $this->entityManager->flush();
    }

    /** Alerte « ticket critique » : cloche et e-mail pour tous les techniciens actifs (US08). */
    public function alerteCritique(Ticket $ticket, ?Utilisateur $auteur): void
    {
        foreach ($this->utilisateurs->techniciensActifs() as $technicien) {
            if (!$this->estLeMeme($technicien, $auteur)) {
                $this->dansLApplication($technicien, $ticket, EvenementNotification::Critique);
                $this->parEmail($technicien, $ticket, EvenementNotification::Critique);
            }
        }

        $this->entityManager->flush();
    }

    /**
     * Le statut vient de changer. $auteur est NULL pour la clôture automatique.
     *
     * @param bool $responsableDejaPrevenu vrai quand le technicien vient de recevoir « ce ticket vous est affecté »
     */
    public function statutChange(Ticket $ticket, ?Utilisateur $auteur, bool $responsableDejaPrevenu = false): void
    {
        $declarant = $ticket->getDeclarant();
        $assigne = $ticket->getAssigne();

        // Le déclarant reçoit toujours l'e-mail (US05) ; la cloche seulement si un autre a agi
        $this->parEmail($declarant, $ticket, EvenementNotification::Statut);
        if (!$this->estLeMeme($declarant, $auteur)) {
            $this->dansLApplication($declarant, $ticket, EvenementNotification::Statut);
        }

        // Le technicien responsable est prévenu de ce que font les autres (réouverture, décision d'un admin…)
        if (null !== $assigne && !$responsableDejaPrevenu && !$this->estLeMeme($assigne, $auteur) && !$this->estLeMeme($assigne, $declarant)) {
            $this->dansLApplication($assigne, $ticket, EvenementNotification::Statut);
        }

        // Ticket annulé par son déclarant : « information aux techniciens » (CdC §3.1)
        if (StatutTicket::Annule === $ticket->getStatut()) {
            foreach ($this->utilisateurs->techniciensActifs() as $technicien) {
                if (!$this->estLeMeme($technicien, $auteur)) {
                    $this->dansLApplication($technicien, $ticket, EvenementNotification::Statut);
                }
            }
        }

        $this->entityManager->flush();
    }

    /** Un administrateur (ou un collègue) vient de confier le ticket à ce technicien. */
    public function ticketAffecte(Ticket $ticket, Utilisateur $auteur): void
    {
        $assigne = $ticket->getAssigne();
        if (null !== $assigne && !$this->estLeMeme($assigne, $auteur)) {
            $this->dansLApplication($assigne, $ticket, EvenementNotification::Affectation);
            $this->parEmail($assigne, $ticket, EvenementNotification::Affectation);
        }

        $this->entityManager->flush();
    }

    /** Nouveau commentaire PUBLIC : cloche pour le déclarant et pour le technicien responsable (pas d'e-mail). */
    public function commentairePublic(Ticket $ticket, Utilisateur $auteur): void
    {
        $destinataires = [$ticket->getDeclarant(), $ticket->getAssigne()];

        foreach ($destinataires as $rang => $destinataire) {
            $dejaPrevenu = 1 === $rang && $this->estLeMeme($destinataire, $destinataires[0]);
            if (null !== $destinataire && !$dejaPrevenu && !$this->estLeMeme($destinataire, $auteur)) {
                $this->dansLApplication($destinataire, $ticket, EvenementNotification::Commentaire);
            }
        }

        $this->entityManager->flush();
    }

    private function dansLApplication(Utilisateur $destinataire, Ticket $ticket, EvenementNotification $evenement): void
    {
        $this->entityManager->persist(new Notification($destinataire, CanalNotification::Application, $evenement, $ticket));
    }

    private function parEmail(Utilisateur $destinataire, Ticket $ticket, EvenementNotification $evenement): void
    {
        if (!$destinataire->isActif()) {
            return; // un compte désactivé ne reçoit plus rien
        }

        $notification = new Notification($destinataire, CanalNotification::Email, $evenement, $ticket);
        $this->entityManager->persist($notification);

        // L'envoi se fait après la réponse (hors mode debug) : la page ne dépend pas de la vitesse du serveur SMTP.
        // L'e-mail annonce le statut photographié dans la notification, pas celui qu'aura le ticket au moment de l'envoi (D-54).
        $mailer = $this->mailer;
        $statut = $notification->getStatutNotifie() ?? $ticket->getStatut();
        $this->apresReponse->planifier(static fn () => $mailer->envoyer($destinataire, $ticket, $evenement, $statut));
    }

    private function estLeMeme(?Utilisateur $a, ?Utilisateur $b): bool
    {
        return null !== $a && null !== $b && $a->getId() === $b->getId();
    }
}
