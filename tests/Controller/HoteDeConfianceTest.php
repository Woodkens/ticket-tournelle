<?php

namespace App\Tests\Controller;

use App\Tests\Support\FonctionnelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * En-tête Host (D-36). Symfony construit les adresses absolues avec cet en-tête, que n'importe qui peut écrire.
 * Défaut trouvé le 27/11/2026 : une demande « mot de passe oublié » envoyée avec « Host: evil.example »
 * produisait un e-mail dont le lien, avec le jeton, pointait vers evil.example (empoisonnement du lien).
 */
final class HoteDeConfianceTest extends FonctionnelTestCase
{
    private const EMAIL = 'camille.durand@latournelle.example';

    public function testLaListeDesNomsAcceptesEstReglee(): void
    {
        $this->client->request('GET', '/fr/login');

        self::assertSame(['{^localhost$}i'], Request::getTrustedHosts());
    }

    public function testUneRequeteAvecUnHoteInconnuEstRefusee(): void
    {
        // Noyau sans debug, comme en production : c'est notre page d'erreur qui s'affiche, pas celle de Symfony
        static::ensureKernelShutdown();
        $this->client = static::createClient(['debug' => false], ['HTTPS' => 'on', 'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        foreach (['/', '/fr/login', '/fr/mot-de-passe-oublie', '/fr/tickets'] as $adresse) {
            $this->client->request('GET', 'https://evil.example'.$adresse);

            self::assertResponseStatusCodeSame(400, $adresse);
            self::assertSelectorTextContains('h1', 'Une erreur est survenue');
            // Aucune adresse vers le faux serveur n'est renvoyée, ni en redirection ni dans la page
            self::assertFalse($this->client->getResponse()->headers->has('Location'), $adresse);
            self::assertStringNotContainsString('evil.example', (string) $this->client->getResponse()->getContent(), $adresse);
        }

        // Variantes qui contiennent « localhost » sans être localhost : refusées (l'expression est ancrée par ^ et $)
        foreach (['localhost.evil.example', 'evil-localhost', 'localhost-evil.example', 'xlocalhost'] as $hote) {
            $this->client->request('GET', 'https://'.$hote.'/fr/login');
            self::assertResponseStatusCodeSame(400, $hote);
        }
        // Le vrai nom, en majuscules ou avec le port HTTPS : accepté
        foreach (['LOCALHOST', 'localhost:443'] as $hote) {
            $this->client->request('GET', 'https://'.$hote.'/fr/login');
            self::assertResponseIsSuccessful($hote);
        }
    }

    public function testLeLienDeReinitialisationPointeToujoursVersLeVraiSite(): void
    {
        $this->creerUtilisateur(self::EMAIL, $this->motDePasseAleatoire());

        // 1. L'attaque d'origine : formulaire envoyé au nom d'un faux serveur -> refusée, aucun e-mail
        $this->client->request('POST', 'https://evil.example/fr/mot-de-passe-oublie', [
            'mot_de_passe_oublie' => ['email' => self::EMAIL, '_token' => 'peu-importe'],
        ]);
        self::assertResponseStatusCodeSame(400);
        self::assertEmailCount(0);

        // 2. Variante par un en-tête de proxy : ignoré, car aucun proxy n'est déclaré de confiance
        // Adresse complète : le navigateur de test garderait sinon l'hôte de la requête précédente
        $page = $this->client->request('GET', 'https://localhost/fr/mot-de-passe-oublie');
        $this->client->submit(
            $page->filter('form[name="mot_de_passe_oublie"]')->form(['mot_de_passe_oublie[email]' => self::EMAIL]),
            [],
            ['HTTP_X_FORWARDED_HOST' => 'evil.example', 'HTTP_X_FORWARDED_PROTO' => 'http', 'HTTP_FORWARDED' => 'host=evil.example'],
        );
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);

        // Le lien de l'e-mail : le vrai site, en HTTPS, jamais le faux serveur
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody()] as $contenu) {
            self::assertMatchesRegularExpression('#https://localhost/fr/compte/mot-de-passe/[A-Za-z0-9_-]{43}#', $contenu);
            self::assertStringNotContainsString('evil.example', $contenu);
            self::assertStringNotContainsString('http://', str_replace('http://www.w3.org', '', $contenu));
        }
    }
}
