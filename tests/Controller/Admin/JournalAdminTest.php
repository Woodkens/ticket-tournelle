<?php

namespace App\Tests\Controller\Admin;

use App\Tests\Support\FonctionnelTestCase;

/**
 * Écran « Journal d'audit » (US19, D-39) : lecture seule, filtres, pagination, export CSV sans injection,
 * consultation et export eux-mêmes journalisés.
 */
final class JournalAdminTest extends FonctionnelTestCase
{
    private const ADMIN = 'alice.admin+admin@latournelle.example';

    private int $idAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $motDePasse = $this->motDePasseAleatoire();
        [$admin, $secret] = $this->creerAdminEnrole(self::ADMIN, $motDePasse);
        $this->idAdmin = (int) $admin->getId();
        $this->seConnecterEnAdmin(self::ADMIN, $motDePasse, $secret);
    }

    public function testListeFiltresEtPagination(): void
    {
        $page = $this->client->request('GET', '/fr/admin/journal');
        self::assertResponseIsSuccessful();
        // Connexion de l'administrateur : TOTP_SUCCESS puis LOGIN_SUCCESS, les plus récentes en premier
        self::assertSame(['LOGIN_SUCCESS', 'TOTP_SUCCESS'], $page->filter('#journal tbody tr code')->each(static fn ($n) => $n->text()));
        self::assertStringContainsString(self::ADMIN, $page->filter('#journal')->text());

        // 60 lignes de plus : 2 pages de 50
        for ($i = 0; $i < 60; ++$i) {
            $this->connexionSql()->executeStatement("INSERT INTO journal_audit (action, ip) VALUES ('LOGIN_FAILED', '10.0.0.1')");
        }
        $page = $this->client->request('GET', '/fr/admin/journal?action=LOGIN_FAILED');
        self::assertCount(50, $page->filter('#journal tbody tr[data-ligne]'));
        self::assertStringContainsString('Page 1 sur 2 (60 lignes)', $page->filter('main')->text());
        self::assertCount(10, $this->client->request('GET', '/fr/admin/journal?action=LOGIN_FAILED&page=2')->filter('#journal tbody tr[data-ligne]'));

        // Filtre par acteur (nom ou e-mail) et par période
        self::assertCount(2, $this->client->request('GET', '/fr/admin/journal?acteur=alice.admin&action=')->filter('#journal tbody tr[data-ligne] code')->reduce(static fn ($n) => \in_array($n->text(), ['LOGIN_SUCCESS', 'TOTP_SUCCESS'], true)));
        self::assertCount(0, $this->client->request('GET', '/fr/admin/journal?du=2020-01-01&au=2020-01-31')->filter('#journal tbody tr[data-ligne]'));

        // Filtres hostiles ou invalides : ignorés, jamais une erreur
        foreach (["action=x'%20OR%201=1", 'acteur=%25', 'du=2026-99-99', 'page=-3', 'action[]=1'] as $requete) {
            $this->client->request('GET', '/fr/admin/journal?'.$requete);
            self::assertResponseIsSuccessful($requete);
        }
        self::assertCount(0, $this->client->request('GET', '/fr/admin/journal?acteur=%25')->filter('#journal tbody tr[data-ligne]'));
    }

    public function testLaConsultationEstElleMemeJournalisee(): void
    {
        $this->client->request('GET', '/fr/admin/journal?action=LOGIN_FAILED');

        $ligne = $this->connexionSql()->fetchAssociative("SELECT * FROM journal_audit WHERE action = 'AUDIT_VIEWED' ORDER BY id_log DESC LIMIT 1");
        self::assertIsArray($ligne);
        self::assertEquals($this->idAdmin, $ligne['id_acteur']);
        self::assertStringContainsString('action=LOGIN_FAILED', $ligne['detail']);
    }

    public function testExportCsvSansInjection(): void
    {
        // Un détail qui ressemble à une formule (par exemple une justification saisie par quelqu'un)
        $this->connexionSql()->executeStatement("INSERT INTO journal_audit (action, ip, detail) VALUES ('TICKET_PRIORITY_CHANGED', '10.0.0.2', '=HYPERLINK(\"https://evil.example\",\"clic\")')");

        $page = $this->client->request('GET', '/fr/admin/journal');
        $this->client->request('GET', (string) $page->filter('#export-journal')->attr('href'));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');

        $csv = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("\xEF\xBB\xBFdate;action;acteur;email;ip;cible_type;cible_id;detail\n", $csv);
        self::assertStringContainsString(";\"'=HYPERLINK(\"\"https://evil.example\"\",\"\"clic\"\")\"\n", $csv);
        self::assertStringNotContainsString(';=HYPERLINK', $csv);
        self::assertContains('AUDIT_EXPORTED', $this->actionsDuJournal());
    }

    public function testAucuneModificationPossible(): void
    {
        // Il n'existe que des routes de lecture ; et le compte SQL de l'application n'a ni UPDATE ni DELETE (ENF-16)
        foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $methode) {
            $this->client->request($methode, '/fr/admin/journal');
            self::assertResponseStatusCodeSame(405, $methode);
        }
    }
}
