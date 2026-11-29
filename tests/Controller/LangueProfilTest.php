<?php

namespace App\Tests\Controller;

use App\Tests\Support\FonctionnelTestCase;

/**
 * Sélecteur FR/EN : la langue choisie par un compte connecté est enregistrée dans son profil (US03, C2, D-45).
 * POST avec jeton CSRF, liste fermée fr|en, retour sur une page du site uniquement.
 */
final class LangueProfilTest extends FonctionnelTestCase
{
    private const EMAIL = 'camille.durand@latournelle.example';

    public function testLaLangueChoisieEstEnregistreeEtRetrouveeApresReconnexion(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::EMAIL, $motDePasse);
        $this->seConnecter(self::EMAIL, $motDePasse);
        $page = $this->client->followRedirect();
        self::assertSame('/fr/tickets', $this->client->getRequest()->getPathInfo());

        // Le bouton « English » de l'en-tête envoie un POST avec son jeton CSRF
        $this->client->submit($page->selectButton('English')->form());

        self::assertResponseRedirects('/en/tickets');
        self::assertSame('en', $this->compteEnBase(self::EMAIL)['langue']);
        $changement = $this->journal()[1];
        self::assertSame('LANGUAGE_CHANGED', $changement['action']);
        self::assertSame('fr > en', $changement['detail']);

        // Déconnexion, puis reconnexion depuis l'écran de connexion en français : on revient en anglais
        $page = $this->client->followRedirect();
        $this->client->submit($page->filter('form[action$="/logout"]')->form());
        $this->assertNonConnecte();

        // Nouveau navigateur (aucune page gardée) : on arrive sur « Mes tickets » en anglais
        $this->client->getCookieJar()->clear();
        $this->seConnecter(self::EMAIL, $motDePasse, 'fr');
        self::assertResponseRedirects('/en/tickets');
    }

    public function testLaPageDemandeeAvantLaConnexionSOuvreDansLaLangueDuProfil(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::EMAIL, $motDePasse);
        $this->connexionSql()->executeStatement("UPDATE utilisateur SET langue = 'en' WHERE email = ?", [self::EMAIL]);

        // Lien en français ouvert sans être connecté : Symfony garde la page et demande la connexion
        $this->client->request('GET', '/fr/notifications');
        self::assertResponseRedirects('/fr/login');

        $this->seConnecter(self::EMAIL, $motDePasse, 'fr');

        self::assertSame('/en/notifications', $this->client->getRequest()->getPathInfo());
        self::assertResponseIsSuccessful();
    }

    public function testUneLangueHorsListeEstRefusee(): void
    {
        $page = $this->connecteSurMesTickets();
        $jeton = $page->filter('form[action$="/compte/langue"] input[name="_csrf_token"]')->attr('value');

        foreach (['de', 'EN', 'fr ', ''] as $langue) {
            $this->client->request('POST', '/fr/compte/langue', ['_csrf_token' => $jeton, 'langue' => $langue, 'retour' => '/fr/tickets']);
            self::assertResponseStatusCodeSame(400, sprintf('La langue « %s » aurait dû être refusée.', $langue));
        }

        // Un tableau à la place d'un texte est refusé lui aussi
        $this->client->request('POST', '/fr/compte/langue', ['_csrf_token' => $jeton, 'langue' => ['en']]);
        self::assertResponseStatusCodeSame(400);

        self::assertSame('fr', $this->compteEnBase(self::EMAIL)['langue']);
        self::assertNotContains('LANGUAGE_CHANGED', $this->actionsDuJournal());
    }

    public function testUneRequeteSansJetonCsrfValideEstRefusee(): void
    {
        $this->connecteSurMesTickets();

        $this->client->request('POST', '/fr/compte/langue', ['langue' => 'en', 'retour' => '/fr/tickets']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/fr/compte/langue', ['_csrf_token' => 'faux', 'langue' => 'en']);
        self::assertResponseStatusCodeSame(403);

        // Un lien (GET) ne peut pas changer la langue du profil
        $this->client->request('GET', '/fr/compte/langue?langue=en');
        self::assertResponseStatusCodeSame(405);

        self::assertSame('fr', $this->compteEnBase(self::EMAIL)['langue']);
        self::assertNotContains('LANGUAGE_CHANGED', $this->actionsDuJournal());
    }

    public function testUneAdresseDeRetourHorsDuSiteEstIgnoree(): void
    {
        $page = $this->connecteSurMesTickets();
        $jeton = $page->filter('form[action$="/compte/langue"] input[name="_csrf_token"]')->attr('value');

        foreach (['https://evil.example/fr/', '//evil.example/fr', '/fr\\evil.example', '/de/tickets', '/francais'] as $retour) {
            $this->client->request('POST', '/fr/compte/langue', ['_csrf_token' => $jeton, 'langue' => 'en', 'retour' => $retour]);
            self::assertResponseRedirects('/en', null, sprintf('Le retour « %s » aurait dû être ignoré.', $retour));
        }

        // La langue est quand même enregistrée : seule l'adresse de retour est remplacée par l'accueil
        self::assertSame('en', $this->compteEnBase(self::EMAIL)['langue']);
    }

    public function testUnVisiteurChangeSeulementLaPage(): void
    {
        $page = $this->client->request('GET', '/fr/login');

        // Pas de formulaire d'enregistrement : de simples liens vers la même page dans l'autre langue
        self::assertCount(0, $page->filter('form[action$="/compte/langue"]'));
        self::assertSame('/en/login', $page->filter('.tt-langues a[hreflang="en"]')->attr('href'));

        // Et la route d'enregistrement est fermée à un visiteur
        $this->client->request('POST', '/fr/compte/langue', ['langue' => 'en']);
        self::assertResponseRedirects('/fr/login');
    }

    private function connecteSurMesTickets(): \Symfony\Component\DomCrawler\Crawler
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::EMAIL, $motDePasse);
        $this->seConnecter(self::EMAIL, $motDePasse);

        return $this->client->followRedirect();
    }
}
