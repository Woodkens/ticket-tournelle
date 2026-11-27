<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use App\I18n\CheminLocalise;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * À la connexion, on continue dans la langue du profil (US03, D-45).
 *
 * Sans page demandée, « / » envoie déjà vers l'accueil dans la langue du profil (HomeController). Il restait un cas :
 * la personne a ouvert « /fr/tickets/3 » avant d'être connectée. Symfony garde cette adresse pour l'y ramener
 * après la connexion ; on y remplace la langue par celle du profil. Cela vaut aussi pour un administrateur, qui
 * passe d'abord par le code TOTP : la page gardée est la même.
 *
 * L'événement arrive juste après la vérification du mot de passe, avant le choix de la page de destination.
 */
final class LangueALaConnexionSubscriber implements EventSubscriberInterface
{
    use TargetPathTrait;

    private const PARE_FEU = 'main';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [AuthenticationTokenCreatedEvent::class => 'appliquerLaLangueDuProfil'];
    }

    public function appliquerLaLangueDuProfil(AuthenticationTokenCreatedEvent $event): void
    {
        $compte = $event->getPassport()->getUser();
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if (!$compte instanceof Utilisateur || null === $session) {
            return;
        }

        $pageGardee = $this->getTargetPath($session, self::PARE_FEU);
        if (null === $pageGardee) {
            return;
        }

        $dansLaLangueDuProfil = CheminLocalise::pourAdresse($pageGardee, $compte->getLangue());
        if (null !== $dansLaLangueDuProfil) {
            $this->saveTargetPath($session, self::PARE_FEU, $dansLaLangueDuProfil);
        }
    }
}
