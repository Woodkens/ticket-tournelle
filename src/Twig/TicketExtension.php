<?php

namespace App\Twig;

use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\EventSubscriber\EnTetesSecuriteSubscriber;
use App\Repository\NotificationRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Ticket\EcheanceTicket;
use App\Ticket\MatricePriorite;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Petites aides d'affichage pour les gabarits : couleur des badges, cloche, délai cible.
 * Aucune ne produit de HTML : elles rendent du texte ou un nombre, que Twig échappe comme le reste.
 */
final class TicketExtension extends AbstractExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly NotificationRepository $notifications,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('notifications_non_lues', $this->notificationsNonLues(...)),
            new TwigFunction('echeance_ticket', EcheanceTicket::pour(...)),
            new TwigFunction('matrice_priorite', MatricePriorite::enTableau(...)),
            new TwigFunction('delai_depasse', $this->delaiDepasse(...)),
            // Jeton CSP de la requête en cours, à poser sur les scripts écrits dans la page (D-41)
            new TwigFunction('csp_nonce', fn (): string => (string) $this->requestStack->getMainRequest()?->attributes->get(EnTetesSecuriteSubscriber::ATTRIBUT_NONCE, '')),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('classe_priorite', $this->classePriorite(...)),
            new TwigFilter('classe_statut', $this->classeStatut(...)),
        ];
    }

    /** Nombre du badge rouge de la cloche : notifications non lues du compte connecté. */
    public function notificationsNonLues(): int
    {
        $compte = $this->security->getUser();

        return $compte instanceof Utilisateur ? $this->notifications->compterNonLues($compte) : 0;
    }

    /** Ticket encore libre alors que son délai cible de prise en charge est passé. */
    public function delaiDepasse(Ticket $ticket): bool
    {
        return StatutTicket::Nouveau === $ticket->getStatut() && EcheanceTicket::pour($ticket) < new \DateTimeImmutable();
    }

    public function classePriorite(Priorite $priorite): string
    {
        return match ($priorite) {
            Priorite::Critique => 'text-bg-danger',
            Priorite::Haute => 'tt-badge-haute',
            Priorite::Moyenne => 'text-bg-primary',
            Priorite::Basse => 'text-bg-secondary',
        };
    }

    public function classeStatut(StatutTicket $statut): string
    {
        return match ($statut) {
            StatutTicket::Nouveau => 'text-bg-info',
            StatutTicket::Assigne, StatutTicket::EnCours => 'text-bg-primary',
            StatutTicket::EnAttente => 'text-bg-warning',
            StatutTicket::Resolu => 'text-bg-success',
            StatutTicket::Cloture, StatutTicket::Rejete, StatutTicket::Annule => 'text-bg-secondary',
        };
    }
}
