<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Enum\Langue;
use App\I18n\CheminLocalise;
use App\Security\Compte\GestionComptes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sélecteur FR/EN d'un compte connecté : la langue choisie est enregistrée dans son profil (US03, C2, D-45).
 *
 * POST et jeton CSRF, parce qu'on modifie une donnée. Avec un simple lien (GET), un lien cliqué ou une redirection
 * depuis un autre site suffirait à changer la langue à l'insu de la personne : lors de cette navigation de premier
 * niveau, le cookie SameSite=Lax est envoyé (il n'est bloqué que pour une requête secondaire, comme une image).
 * Un visiteur non connecté garde de simples liens : pour lui, rien n'est enregistré, seule l'adresse de la page change.
 */
final class LangueController extends AbstractController
{
    #[Route('/{_locale}/compte/langue', name: 'app_compte_langue', requirements: ['_locale' => 'fr|en'], methods: ['POST'])]
    public function changer(Request $request, GestionComptes $comptes): RedirectResponse
    {
        $compte = $this->getUser();
        if (!$compte instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid('langue', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // Liste fermée : seules les valeurs de l'énumération Langue (fr, en) sont acceptées.
        $langue = Langue::tryFrom($request->request->getString('langue'))
            ?? throw new BadRequestHttpException('Langue inconnue.');

        $comptes->changerSaLangue($compte, $langue);

        // Retour sur la même page dans la nouvelle langue ; une adresse qui n'est pas une page du site
        // est ignorée (pas de redirection vers un autre site) et remplacée par l'accueil.
        $retour = CheminLocalise::pourChemin($request->request->getString('retour'), $langue);

        return null !== $retour
            ? $this->redirect($retour)
            : $this->redirectToRoute('app_home', ['_locale' => $langue->value]);
    }
}
