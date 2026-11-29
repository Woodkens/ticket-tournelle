<?php

namespace App\Mail;

use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\EvenementNotification;
use App\Enum\StatutTicket;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * E-mails de suivi des tickets (US05, US08), dans la langue du destinataire (C2).
 *
 * E-mail MINIMAL (R1 §2) : le numéro du ticket, son statut et un lien. Ni le titre, ni la description,
 * ni la justification, ni un commentaire : un e-mail voyage hors de l'application et peut être transféré.
 * Pour lire le détail, il faut se connecter, et le contrôle d'accès s'applique.
 */
final class TicketMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly string $expediteur,
    ) {
    }

    /**
     * @param StatutTicket $statutNotifie statut du ticket au moment de la notification (D-54) : l'e-mail part après la
     *                                    réponse, et le ticket a pu changer entre-temps
     */
    public function envoyer(Utilisateur $destinataire, Ticket $ticket, EvenementNotification $evenement, StatutTicket $statutNotifie): void
    {
        $langue = $destinataire->getLangue()->value;
        $statut = $this->translator->trans('ticket.status.'.$statutNotifie->value, [], 'messages', $langue);
        $parametres = ['%numero%' => (string) $ticket->getId(), '%statut%' => $statut];

        $email = (new TemplatedEmail())
            ->from(new Address($this->expediteur, $this->translator->trans('app.name', [], 'messages', $langue)))
            ->to(new Address($destinataire->getEmail(), $destinataire->getPrenom().' '.$destinataire->getNom()))
            ->subject($this->translator->trans('email.ticket.'.$evenement->value.'.subject', $parametres, 'messages', $langue))
            ->locale($langue)
            ->htmlTemplate('emails/ticket_notification.html.twig')
            ->textTemplate('emails/ticket_notification.txt.twig')
            ->context([
                'cle' => 'email.ticket.'.$evenement->value,
                'parametres' => $parametres,
                'prenom' => $destinataire->getPrenom(),
                'lien' => $this->urlGenerator->generate(
                    'app_ticket_voir',
                    ['_locale' => $langue, 'id' => $ticket->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ]);

        $this->mailer->send($email);
    }
}
