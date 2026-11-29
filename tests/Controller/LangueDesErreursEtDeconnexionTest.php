<?php

namespace App\Tests\Controller;

use App\Enum\Role;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pages d'erreur et déconnexion dans la langue de l'adresse, même si le navigateur parle l'autre langue (C2, D-52).
 *
 * Défaut trouvé pendant la vidéo de démonstration : avec un navigateur en anglais, /fr/tickets/3 affichait
 * « Access denied » et la déconnexion depuis /fr/… renvoyait vers /en/login. Chaque cas est donc joué avec un
 * navigateur réglé dans l'AUTRE langue que celle de l'adresse.
 */
final class LangueDesErreursEtDeconnexionTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const THOMAS = 'thomas.bernard@latournelle.example';
    private const CLAIRE = 'claire.martin@latournelle.example';

    /** @return iterable<string, array{string, string, string, string, string}> langue de l'adresse, du navigateur, titre, bouton actif, retour */
    public static function langues(): iterable
    {
        yield 'adresse /fr, navigateur en anglais' => ['fr', 'en', 'Accès refusé', 'Français', "Retour à l'accueil"];
        yield 'adresse /en, navigateur en français' => ['en', 'fr', 'Access denied', 'English', 'Back to the home page'];
    }

    #[DataProvider('langues')]
    public function testLaPage403EstDansLaLangueDeLAdresse(string $langue, string $navigateur, string $titre, string $actif, string $retour): void
    {
        $this->navigateurEn($navigateur);
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::THOMAS, $motDePasse, Role::User, nom: 'Bernard', prenom: 'Thomas');
        $claire = $this->creerUtilisateur(self::CLAIRE, $motDePasse, Role::User, nom: 'Martin', prenom: 'Claire');
        $ticketDeClaire = $this->declarerTicket($claire);
        $this->seConnecter(self::THOMAS, $motDePasse, $langue);

        // Thomas ouvre le ticket de Claire (IDOR) : refusé, dans la langue de l'adresse
        $page = $this->client->request('GET', sprintf('/%s/tickets/%d', $langue, $ticketDeClaire->getId()));

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorExists(sprintf('html[lang="%s"]', $langue));
        self::assertSelectorTextContains('h1', $titre);
        self::assertSame($actif, trim($page->filter('.tt-langues .active')->text()));
        // Le lien « Retour à l'accueil » reste dans la même langue : la génération d'URL a pris la bonne langue
        self::assertSame('/'.$langue, $page->selectLink($retour)->attr('href'));
    }

    /** @return iterable<string, array{string, string, string}> adresse, langue attendue, navigateur, titre */
    public static function pagesInexistantes(): iterable
    {
        yield 'adresse /fr, navigateur en anglais' => ['/fr/cette-page-n-existe-pas', 'fr', 'en', 'Page introuvable'];
        yield 'adresse /en, navigateur en français' => ['/en/this-page-does-not-exist', 'en', 'fr', 'Page not found'];
    }

    #[DataProvider('pagesInexistantes')]
    public function testLaPage404EstDansLaLangueDeLAdresse(string $adresse, string $langue, string $navigateur, string $titre): void
    {
        $this->navigateurEn($navigateur);

        // Aucune route ne correspond : la langue vient du préfixe du chemin
        $page = $this->client->request('GET', $adresse);

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorExists(sprintf('html[lang="%s"]', $langue));
        self::assertSelectorTextContains('h1', $titre);
        self::assertSame('/'.$langue, $page->filter('a.btn-primary')->attr('href'));
    }

    public function testUneAdresseSansLangueGardeCelleDuNavigateur(): void
    {
        $this->navigateurEn('en');

        $this->client->request('GET', '/cette-page-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorExists('html[lang="en"]');
    }

    /** @return iterable<string, array{string, string}> langue de la page quittée, langue du navigateur */
    public static function deconnexions(): iterable
    {
        yield 'depuis /fr, navigateur en anglais' => ['fr', 'en'];
        yield 'depuis /en, navigateur en français' => ['en', 'fr'];
    }

    #[DataProvider('deconnexions')]
    public function testLaDeconnexionRameneALaConnexionDansLaLangueCourante(string $langue, string $navigateur): void
    {
        $this->navigateurEn($navigateur);
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::THOMAS, $motDePasse, Role::User, nom: 'Bernard', prenom: 'Thomas');
        $this->seConnecter(self::THOMAS, $motDePasse, $langue);
        $page = $this->client->request('GET', sprintf('/%s/tickets', $langue));

        // Le bouton « Déconnexion » de l'en-tête vise /fr/logout ou /en/logout (POST + jeton CSRF)
        $this->client->submit($page->filter(sprintf('form[action="/%s/logout"]', $langue))->form());

        self::assertResponseRedirects(sprintf('/%s/login', $langue));
        $this->assertNonConnecte();
    }

    /** Nouveau navigateur de test (noyau sans mode debug, comme en production), réglé dans la langue voulue. */
    private function navigateurEn(string $langue): void
    {
        static::ensureKernelShutdown();
        $this->client = static::createClient(['debug' => false], [
            'HTTPS' => 'on',
            'HTTP_ACCEPT_LANGUAGE' => 'en' === $langue ? 'en-GB,en;q=0.9' : 'fr-FR,fr;q=0.9',
        ]);
    }
}
