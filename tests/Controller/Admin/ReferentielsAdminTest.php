<?php

namespace App\Tests\Controller\Admin;

use App\Enum\Role;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;

/**
 * Écran « Catégories et salles » (US18, D-39) : ajout, modification, désactivation, réactivation, jamais de
 * suppression ; réservé à l'administrateur ; chaque action journalisée.
 */
final class ReferentielsAdminTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const ADMIN = 'alice.admin+admin@latournelle.example';

    protected function setUp(): void
    {
        parent::setUp();
        $motDePasse = $this->motDePasseAleatoire();
        [, $secret] = $this->creerAdminEnrole(self::ADMIN, $motDePasse);
        $this->seConnecterEnAdmin(self::ADMIN, $motDePasse, $secret);
    }

    public function testAjouterEtModifierUneCategorie(): void
    {
        $page = $this->client->request('GET', '/fr/admin/referentiels');
        self::assertResponseIsSuccessful();
        self::assertCount(6, $page->filter('#categories tbody tr'));

        $this->client->submit($page->filter('#formulaire-categorie')->form(['categorie[libelleFr]' => 'Mobilier', 'categorie[libelleEn]' => 'Furniture']));
        self::assertResponseRedirects('/fr/admin/referentiels');
        $id = (int) $this->connexionSql()->fetchOne("SELECT id_categorie FROM categorie WHERE libelle_fr = 'Mobilier'");
        self::assertGreaterThan(0, $id);

        // Libellé déjà pris (en français ou en anglais) : refusé
        $page = $this->client->request('GET', '/fr/admin/referentiels');
        $page = $this->client->submit($page->filter('#formulaire-categorie')->form(['categorie[libelleFr]' => 'Autre chose', 'categorie[libelleEn]' => 'Furniture']));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('porte déjà ce libellé', $page->filter('#formulaire-categorie')->text());

        // Modification
        $page = $this->client->request('GET', '/fr/admin/referentiels/categories/'.$id);
        $this->client->submit($page->filter('form[name="categorie"]')->form(['categorie[libelleFr]' => 'Mobilier scolaire', 'categorie[libelleEn]' => 'School furniture']));
        self::assertSame('School furniture', $this->connexionSql()->fetchOne('SELECT libelle_en FROM categorie WHERE id_categorie = ?', [$id]));

        $journal = array_values(array_filter($this->journal(), static fn (array $l): bool => str_starts_with($l['action'], 'REFERENCE_')));
        self::assertSame(['REFERENCE_CREATED', 'REFERENCE_UPDATED'], array_column($journal, 'action'));
        self::assertSame('categorie', $journal[1]['cible_type']);
        self::assertEquals($id, $journal[1]['cible_id']);
        self::assertSame('Mobilier > Mobilier scolaire', $journal[1]['detail']);
    }

    public function testSallesEtEquipementsAvecDesactivation(): void
    {
        // Ajouter deux salles
        foreach ([['Bâtiment A', 'A101'], ['Bâtiment A', 'A102']] as [$batiment, $nom]) {
            $page = $this->client->request('GET', '/fr/admin/referentiels');
            $this->client->submit($page->filter('#formulaire-salle')->form(['salle[batiment]' => $batiment, 'salle[nom]' => $nom]));
        }
        $a101 = (int) $this->connexionSql()->fetchOne("SELECT id_salle FROM salle WHERE nom = 'A101'");

        // Salle en double dans le même bâtiment : refusée
        $page = $this->client->request('GET', '/fr/admin/referentiels');
        $page = $this->client->submit($page->filter('#formulaire-salle')->form(['salle[batiment]' => 'Bâtiment A', 'salle[nom]' => 'A101']));
        self::assertStringContainsString('existe déjà dans ce bâtiment', $page->filter('#formulaire-salle')->text());

        // Ajouter un équipement à A101
        $page = $this->client->request('GET', '/fr/admin/referentiels/salles/'.$a101);
        $this->client->submit($page->filter('#formulaire-equipement')->form(['equipement[type]' => 'Vidéoprojecteur']));
        self::assertResponseRedirects('/fr/admin/referentiels/salles/'.$a101);

        // Désactiver A101 : elle reste en base, mais disparaît du formulaire de déclaration (avec son équipement)
        $page = $this->client->request('GET', '/fr/admin/referentiels');
        $this->client->submit($page->filter(sprintf('tr[data-salle="%d"] form', $a101))->form());
        $page = $this->client->followRedirect();
        self::assertStringContainsString("Rien n'a été supprimé", $page->filter('.alert-success')->text());
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT actif FROM salle WHERE id_salle = ?', [$a101]));
        self::assertSame(2, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM salle'));

        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur('claire@latournelle.example', $motDePasse);
        $this->changerDeCompte('claire@latournelle.example', $motDePasse);
        $formulaire = $this->client->request('GET', '/fr/tickets/declarer');
        self::assertSame(['', (string) $this->connexionSql()->fetchOne("SELECT id_salle FROM salle WHERE nom = 'A102'")], $formulaire->filter('select[name="ticket[salle]"] option')->extract(['value']));
        self::assertCount(0, $formulaire->filter('select[name="ticket[equipement]"] option[data-salle]'));

        $journal = array_column(array_filter($this->journal(), static fn (array $l): bool => str_starts_with($l['action'], 'REFERENCE_')), 'action');
        self::assertSame(['REFERENCE_CREATED', 'REFERENCE_CREATED', 'REFERENCE_CREATED', 'REFERENCE_DISABLED'], array_values($journal));
    }

    public function testUneSalleDesactiveeResteSurLesAnciensTickets(): void
    {
        $salle = $this->creerSalle('Bâtiment B', 'B201');
        $this->creerSalle('Bâtiment B', 'B202');
        $user = $this->creerUtilisateur('claire@latournelle.example', $this->motDePasseAleatoire());
        $ticket = $this->declarerTicket($user, salle: $salle);

        $page = $this->client->request('GET', '/fr/admin/referentiels');
        $this->client->submit($page->filter(sprintf('tr[data-salle="%d"] form', $salle->getId()))->form());

        $page = $this->client->request('GET', '/fr/tickets/'.$ticket->getId());
        self::assertStringContainsString('B201', $page->filter('#informations')->text());
    }

    public function testIlResteToujoursUneCategorieEtUneSalleActives(): void
    {
        $seule = $this->creerSalle('Bâtiment A', 'A101');
        $this->connexionSql()->executeStatement('UPDATE categorie SET actif = 0 WHERE id_categorie <> (SELECT m FROM (SELECT MIN(id_categorie) AS m FROM categorie) x)');
        $categorie = (int) $this->connexionSql()->fetchOne('SELECT id_categorie FROM categorie WHERE actif = 1');

        foreach ([['salle', $seule->getId(), 'au moins une salle active'], ['categorie', $categorie, 'au moins une catégorie active']] as [$type, $id, $message]) {
            $page = $this->client->request('GET', '/fr/admin/referentiels');
            $this->client->submit($page->filter(sprintf('tr[data-%s="%d"] form', $type, $id))->form());
            $page = $this->client->followRedirect();
            self::assertStringContainsString($message, $page->filter('.alert-danger')->text());
        }
        self::assertSame(1, (int) $this->connexionSql()->fetchOne('SELECT actif FROM salle WHERE id_salle = ?', [$seule->getId()]));
    }

    public function testReserveALAdministrateur(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur('tech@latournelle.example', $motDePasse, Role::Technicien);
        $salle = $this->creerSalle();

        $this->changerDeCompte('tech@latournelle.example', $motDePasse);
        foreach (['/fr/admin/referentiels', '/fr/admin/referentiels/salles/'.$salle->getId(), '/fr/admin/journal', '/fr/admin/journal/export.csv'] as $adresse) {
            $this->client->request('GET', $adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
        $this->client->request('POST', '/fr/admin/referentiels/salle/'.$salle->getId().'/desactiver', ['_csrf_token' => $this->jetonCsrf('referentiel-salle-'.$salle->getId())]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, (int) $this->connexionSql()->fetchOne('SELECT actif FROM salle WHERE id_salle = ?', [$salle->getId()]));
    }

    public function testSansJetonCsrfRienNeChange(): void
    {
        $salle = $this->creerSalle();
        $this->creerSalle('Bâtiment B', 'B1');

        $this->client->request('POST', '/fr/admin/referentiels/salle/'.$salle->getId().'/desactiver');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, (int) $this->connexionSql()->fetchOne('SELECT actif FROM salle WHERE id_salle = ?', [$salle->getId()]));
    }

    public function testEcranEnAnglais(): void
    {
        $page = $this->client->request('GET', '/en/admin/referentiels');
        self::assertSelectorTextContains('h1', 'Categories and rooms');
        self::assertStringContainsString('Nothing is deleted', $page->filter('.alert-info')->text());
    }
}
