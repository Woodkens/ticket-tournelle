<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * En-têtes de sécurité de TOUTES les réponses de l'application (ENF-29, R1 §2, D-41). Ils sont posés ici,
 * dans Symfony, pour être vérifiés par les tests automatiques ; Nginx ajoute HSTS (production seulement)
 * et les mêmes en-têtes sur les fichiers statiques qu'il sert lui-même.
 *
 * Content-Security-Policy STRICTE, sans 'unsafe-inline' : le navigateur n'exécute que les scripts de notre
 * serveur, plus les deux petits scripts écrits dans la page par importmap(), qui portent un jeton à usage
 * unique (« nonce ») tiré au hasard à chaque requête. Un script injecté par un attaquant n'a pas ce jeton :
 * il est bloqué, même si l'échappement de Twig avait été contourné (défense en profondeur contre le XSS).
 */
final class EnTetesSecuriteSubscriber implements EventSubscriberInterface
{
    public const ATTRIBUT_NONCE = '_tt_csp_nonce';

    public static function getSubscribedEvents(): array
    {
        return [
            // Très tôt : le jeton existe avant que la page soit fabriquée
            KernelEvents::REQUEST => ['tirerLeJeton', 512],
            KernelEvents::RESPONSE => 'poserLesEnTetes',
        ];
    }

    public function tirerLeJeton(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::ATTRIBUT_NONCE, base64_encode(random_bytes(18)));
        }
    }

    public function poserLesEnTetes(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $reponse = $event->getResponse();
        $nonce = (string) $event->getRequest()->attributes->get(self::ATTRIBUT_NONCE, '');

        // Une réponse qui a déjà sa propre politique (photo jointe : « sandbox ») la garde
        if (!$reponse->headers->has('Content-Security-Policy')) {
            $reponse->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-".$nonce."'",
                "style-src 'self'",
                // data: : petites icônes SVG intégrées à la feuille de style de Bootstrap (cases, listes)
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'none'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        $reponse->headers->set('X-Frame-Options', 'DENY');                 // pas d'affichage dans un cadre (clickjacking)
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');       // le navigateur ne devine pas le type d'un fichier
        $reponse->headers->set('Referrer-Policy', 'same-origin');          // l'adresse d'un ticket ne part pas vers un autre site
        $reponse->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $reponse->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
    }
}
