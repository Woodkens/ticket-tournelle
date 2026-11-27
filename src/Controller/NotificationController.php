<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Repository\NotificationRepository;
use App\Security\Voter\TicketVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * La cloche de l'en-tête (US05, US08) : liste des notifications du compte connecté.
 * Même règle que pour les tickets : une notification ne s'ouvre que par SON destinataire,
 * même si on change le numéro dans la requête (protection IDOR).
 */
#[Route('/{_locale}/notifications', requirements: ['_locale' => 'fr|en'])]
final class NotificationController extends AbstractController
{
    #[Route('', name: 'app_notifications', methods: ['GET'])]
    public function liste(NotificationRepository $notifications): Response
    {
        return $this->render('notifications/liste.html.twig', [
            'notifications' => $notifications->dernieres($this->compte()),
        ]);
    }

    /** Ouvrir une notification : elle est marquée comme lue, puis on arrive sur le ticket concerné. */
    #[Route('/{id}/ouvrir', name: 'app_notification_ouvrir', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ouvrir(Notification $notification, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($notification->getDestinataire()->getId() !== $this->compte()->getId()) {
            throw $this->createAccessDeniedException('Cette notification appartient à un autre compte.');
        }
        if (!$this->isCsrfTokenValid('notification-'.$notification->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $notification->marquerLue();
        $entityManager->flush();

        $ticket = $notification->getTicket();
        if (null !== $ticket && $this->isGranted(TicketVoter::VOIR, $ticket)) {
            return $this->redirectToRoute('app_ticket_voir', ['id' => $ticket->getId()]);
        }

        return $this->redirectToRoute('app_notifications');
    }

    #[Route('/tout-lire', name: 'app_notifications_tout_lire', methods: ['POST'])]
    public function toutLire(Request $request, NotificationRepository $notifications, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('notifications-tout-lire', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        foreach ($notifications->nonLues($this->compte()) as $notification) {
            $notification->marquerLue();
        }
        $entityManager->flush();

        return $this->redirectToRoute('app_notifications');
    }

    private function compte(): Utilisateur
    {
        $compte = $this->getUser();
        if (!$compte instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $compte;
    }
}
