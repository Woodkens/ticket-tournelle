<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Une page d'erreur (403, 404, 500…) s'affiche dans la langue de l'adresse demandée (C2, D-52).
 *
 * Pour afficher une erreur, Symfony relance une « sous-requête » vers le contrôleur d'erreur, en remplaçant tous ses
 * attributs (ErrorListener::duplicateRequest) : la langue de l'adresse (_locale) est perdue, et le LocaleListener de
 * Symfony prend alors celle du navigateur (set_locale_from_accept_language). Un navigateur réglé en anglais voyait
 * donc « Access denied » sur /fr/tickets/3.
 *
 * Cet écouteur redonne _locale à la sous-requête d'erreur, et à elle seule (elle porte l'attribut « exception ») :
 *  - la langue de la route demandée, si la route a été trouvée (cas d'un 403) ;
 *  - sinon le préfixe /fr ou /en du chemin (cas d'un 404, où aucune route n'a été trouvée) ;
 *  - seulement fr ou en (enabled_locales) ; une adresse sans préfixe garde la langue du navigateur.
 */
final class LangueDesPagesDErreurSubscriber implements EventSubscriberInterface
{
    /**
     * @param list<string> $languesActives
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $languesActives,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Avant le LocaleListener de Symfony (priorité 16) : c'est lui qui règle la langue du traducteur ET celle de
        // la génération d'URL à partir de _locale. Les deux prennent donc la bonne langue.
        return [KernelEvents::REQUEST => ['donnerLaLangueDeLAdresse', 20]];
    }

    public function donnerLaLangueDeLAdresse(RequestEvent $event): void
    {
        $sousRequete = $event->getRequest();
        if ($event->isMainRequest() || !$sousRequete->attributes->has('exception')) {
            return;
        }

        $principale = $this->requestStack->getMainRequest();
        if (null === $principale) {
            return;
        }

        $langue = $principale->attributes->get('_locale');
        if (!\is_string($langue) || !\in_array($langue, $this->languesActives, true)) {
            $prefixes = implode('|', array_map(static fn (string $l): string => preg_quote($l, '#'), $this->languesActives));
            $langue = 1 === preg_match('#^/('.$prefixes.')(/|$)#', $principale->getPathInfo(), $m) ? $m[1] : null;
        }

        if (null !== $langue) {
            $sousRequete->attributes->set('_locale', $langue);
        }
    }
}
