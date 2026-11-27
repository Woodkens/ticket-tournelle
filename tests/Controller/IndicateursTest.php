<?php

namespace App\Tests\Controller;

use App\Enum\Impact;
use App\Enum\Role;
use App\Enum\Urgence;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;

/**
 * Tableau de bord des indicateurs (US07, US21, W7) : droits de la matrice §2.1, période, export CSV.
 */
final class IndicateursTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private string $motDePasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();
        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur('user@latournelle.example', $this->motDePasse);
        $this->creerUtilisateur('tech@latournelle.example', $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->creerUtilisateur('direction@latournelle.example', $this->motDePasse, Role::Direction, nom: 'Leroy', prenom: 'Hugo');

        $user = $this->compte('user@latournelle.example');
        $this->declarerTicket($user, 'Wi-Fi coupé', Impact::Salle, Urgence::Bloquant);
        $this->declarerTicket($user, 'Projecteur', Impact::Salle, Urgence::Genant);
        $this->declarerTicket($user, 'Souris', Impact::Personne, Urgence::PeutAttendre);
    }

    public function testLaDirectionVoitEtExporte(): void
    {
        $this->changerDeCompte('direction@latournelle.example', $this->motDePasse);

        // Page de départ de la Direction
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/fr/indicateurs');

        $page = $this->client->request('GET', '/fr/indicateurs');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Indicateurs');
        self::assertSame('3', trim($page->filter('[data-carte="declares"] .fs-3')->text()));
        // 3 tickets dans la même salle et la même catégorie : le 2e et le 3e sont récurrents
        self::assertStringContainsString('66,7', $page->filter('[data-carte="recurrence"]')->text());
        self::assertCount(1, $page->filter('#volumes-categories li'));
        self::assertCount(4, $page->filter('#delais-priorites tbody tr'));
        self::assertStringContainsString('Récurrence', $page->filter('#definitions')->text());

        // Export CSV de la période affichée, journalisé
        $lien = $page->filter('#export-csv')->attr('href');
        $this->client->request('GET', (string) $lien);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        $csv = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("\xEF\xBB\xBFIndicateurs;", $csv);
        // Les textes qui contiennent une espace sont entre guillemets : c'est la règle du format CSV
        self::assertStringContainsString("\"Tickets déclarés\";3\n", $csv);
        self::assertStringContainsString('"Matériel informatique";3', $csv);
        // Aucune donnée personnelle ni texte de ticket dans l'export
        foreach (['Wi-Fi', 'Projecteur', 'user@', 'Durand'] as $absent) {
            self::assertStringNotContainsString($absent, $csv);
        }
        self::assertContains('INDICATORS_EXPORTED', $this->actionsDuJournal());
    }

    public function testLeTechnicienVoitSansExporter(): void
    {
        $this->changerDeCompte('tech@latournelle.example', $this->motDePasse);

        $page = $this->client->request('GET', '/fr/indicateurs');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('#export-csv'));

        // « Lecture » seulement (CdC §2.1) : l'export est refusé, même en tapant l'adresse
        $this->client->request('GET', '/fr/indicateurs/export.csv');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLAdministrateurVoitSansExporter(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        [, $secret] = $this->creerAdminEnrole('alice.admin+admin@latournelle.example', $motDePasse);
        $this->seConnecterEnAdmin('alice.admin+admin@latournelle.example', $motDePasse, $secret);

        $this->client->request('GET', '/fr/indicateurs');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/fr/indicateurs/export.csv');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnUtilisateurNeVoitPasLesIndicateurs(): void
    {
        $this->changerDeCompte('user@latournelle.example', $this->motDePasse);

        $page = $this->client->request('GET', '/fr/tickets');
        self::assertCount(0, $page->filter('a[href="/fr/indicateurs"]'));
        $this->client->request('GET', '/fr/indicateurs');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/fr/indicateurs/export.csv');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPeriodeChoisieEtPeriodeInvalide(): void
    {
        $this->changerDeCompte('direction@latournelle.example', $this->motDePasse);

        // Une période passée, sans ticket
        $page = $this->client->request('GET', '/fr/indicateurs?du=2026-01-01&au=2026-01-31');
        self::assertSame('0', trim($page->filter('[data-carte="declares"] .fs-3')->text()));
        self::assertStringContainsString('Du 01/01/2026 au 31/01/2026', $page->filter('#periode')->text());

        // Invalide (inversée, dans le futur, trop longue, mal écrite, injection) : les 30 derniers jours, avec un avertissement
        foreach (['du=2026-02-01&au=2026-01-01', 'du=2026-01-01&au=2099-01-01', 'du=2020-01-01&au=2026-01-31', 'du=2026-13-45&au=2026-01-01', "du=2026-01-01'%20OR%201=1&au=2026-01-31"] as $requete) {
            $page = $this->client->request('GET', '/fr/indicateurs?'.$requete);
            self::assertResponseIsSuccessful($requete);
            self::assertCount(1, $page->filter('.alert-warning'), $requete);
            self::assertSame('3', trim($page->filter('[data-carte="declares"] .fs-3')->text()), $requete);
        }
    }

    public function testEcranEnAnglaisEtImpression(): void
    {
        $this->changerDeCompte('direction@latournelle.example', $this->motDePasse);

        $page = $this->client->request('GET', '/en/indicateurs');
        self::assertSelectorTextContains('h1', 'Indicators');
        self::assertStringContainsString('Tickets reported', $page->filter('#cartes')->text());
        // Le choix de la période et le bouton d'export ne sont pas imprimés
        self::assertCount(1, $page->filter('form.tt-ecran-seulement'));
    }
}
