<?php

namespace App\Tests\Controller\Ticket;

use App\Enum\Impact;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;

/**
 * Entrées hostiles (C4, R1) :
 *  - XSS : du HTML ou du JavaScript saisi dans un titre, une description, un commentaire ou une
 *    justification est AFFICHÉ comme du texte, jamais exécuté (échappement Twig, aucun |raw) ;
 *  - injection SQL : un texte de recherche est un PARAMÈTRE de requête, jamais un morceau de SQL.
 */
final class InjectionTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const USER = 'claire.martin@latournelle.example';
    private const TECH = 'nadia.petit@latournelle.example';
    private const SCRIPT = '<script>alert("xss")</script>';
    private const IMAGE = '<img src=x onerror="alert(1)">';

    private string $motDePasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();
        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::USER, $this->motDePasse, nom: 'Martin', prenom: 'Claire');
        $this->creerUtilisateur(self::TECH, $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
    }

    public function testXssDansLeTitreEtLaDescription(): void
    {
        // Déclaration par le vrai formulaire, avec du HTML dans le titre et la description
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        $this->client->submit($page->filter('form[name="ticket"]')->form([
            'ticket[titre]' => 'Panne '.self::SCRIPT,
            'ticket[description]' => "Ligne 1\n".self::IMAGE,
            'ticket[salle]' => (string) $this->connexionSql()->fetchOne('SELECT id_salle FROM salle'),
            'ticket[categorie]' => (string) $this->categorie()->getId(),
            'ticket[impact]' => 'etablissement',
            'ticket[urgence]' => 'bloquant',
        ]));
        $id = (int) $this->connexionSql()->fetchOne('SELECT MAX(id_ticket) FROM ticket');

        // Le texte est gardé tel quel en base : c'est à l'AFFICHAGE qu'il est neutralisé
        self::assertSame('Panne '.self::SCRIPT, $this->ticketEnBase($id)['titre']);

        // Détail et « Mes tickets » (déclarant)
        $this->assertTexteInoffensif('/fr/tickets/'.$id, 'Panne <script>');
        $this->assertTexteInoffensif('/fr/tickets', 'Panne <script>');

        // Tableau de bord (titre dans le tableau ET dans le bandeau critique) et notifications (technicien)
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $this->assertTexteInoffensif('/fr/tickets/file', 'Panne <script>');
        $this->assertTexteInoffensif('/fr/tickets/'.$id, '<img src=x');
        $this->assertTexteInoffensif('/fr/notifications', null);
    }

    public function testXssDansUnCommentaireEtUneJustification(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Assigne, $this->compte(self::USER), $this->compte(self::TECH));
        $adresse = '/fr/tickets/'.$ticket->getId();

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', $adresse);
        $this->client->submit($page->filter('form[name="commentaire"]')->form(['commentaire[contenu]' => 'Vu. '.self::IMAGE]));
        $page = $this->client->followRedirect();
        $this->client->submit($page->filter('form[name="statut"]')->form([
            'statut[statut]' => 'en_cours',
            'statut[justification]' => 'En route '.self::SCRIPT,
        ]));

        // Le déclarant ouvre la page : rien ne s'exécute, le texte est visible tel qu'il a été tapé
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->assertTexteInoffensif($adresse, 'Vu. <img src=x');
        self::assertStringContainsString('En route <script>alert("xss")</script>', $page->filter('#historique')->text());
    }

    public function testInjectionSqlDansLaRecherche(): void
    {
        $user = $this->compte(self::USER);
        $this->declarerTicket($user, 'Wi-Fi coupé', Impact::Salle, Urgence::Bloquant);
        $this->declarerTicket($user, 'Clavier usé', Impact::Personne, Urgence::Genant);

        $this->changerDeCompte(self::TECH, $this->motDePasse);

        $attaques = [
            "' OR '1'='1",
            "' OR 1=1 -- ",
            "'; DROP TABLE ticket; -- ",
            "%' UNION SELECT mot_de_passe_hash, 2, 3 FROM utilisateur -- ",
            '" OR ""="',
            '1; UPDATE ticket SET statut = \'cloture\'',
        ];
        foreach ($attaques as $attaque) {
            $page = $this->client->request('GET', '/fr/tickets/file?q='.rawurlencode($attaque));

            // Ni erreur SQL, ni « tout afficher » : le texte est cherché tel quel, et ne correspond à rien
            self::assertResponseIsSuccessful($attaque);
            self::assertCount(0, $page->filter('#file-tickets tr[data-ticket]'), $attaque);
            self::assertStringNotContainsString('SQLSTATE', $page->html());
            self::assertStringNotContainsString('$argon2id$', $page->html());
        }

        // Même chose dans les filtres : une valeur inattendue est IGNORÉE (les 2 tickets ouverts s'affichent)
        foreach (["statut=nouveau'%20OR%201=1&categorie=1%20OR%201=1&priorite=x'--", 'categorie=-1&page=abc', 'categorie[]=1&q[]=x&page[]=2'] as $filtres) {
            $page = $this->client->request('GET', '/fr/tickets/file?'.$filtres);
            self::assertResponseIsSuccessful($filtres);
            self::assertCount(2, $page->filter('#file-tickets tr[data-ticket]'), $filtres);
        }
        // « Mes tickets » : mêmes filtres farfelus, même résultat (la page s'affiche)
        $this->client->request('GET', '/fr/tickets?filtre[]=x&page=1%20OR%201=1');
        self::assertResponseIsSuccessful();

        // La table existe toujours, avec ses deux tickets intacts
        self::assertSame(2, (int) $this->connexionSql()->fetchOne("SELECT COUNT(*) FROM ticket WHERE statut = 'nouveau'"));

        // Les jokers de LIKE sont neutralisés : « % » ne veut pas dire « tout »
        self::assertCount(0, $this->client->request('GET', '/fr/tickets/file?q=%25')->filter('#file-tickets tr[data-ticket]'));
        self::assertCount(0, $this->client->request('GET', '/fr/tickets/file?q=_')->filter('#file-tickets tr[data-ticket]'));
    }

    /**
     * La page s'affiche, ne contient AUCUNE balise injectée, et montre le texte attendu comme du texte.
     */
    private function assertTexteInoffensif(string $adresse, ?string $texteVisible): \Symfony\Component\DomCrawler\Crawler
    {
        $page = $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        // Aucune balise <script> ni <img> venue de la saisie dans le contenu de la page
        self::assertCount(0, $page->filter('main script'), $adresse.' contient un script injecté.');
        self::assertCount(0, $page->filter('main img'), $adresse.' contient une image injectée.');
        self::assertCount(0, $page->filter('main [onerror]'));
        // Dans le HTML envoyé, les chevrons de la saisie sont remplacés par &lt; et &gt;
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(', $html);
        self::assertStringNotContainsString('<img src=x', $html);

        if (null !== $texteVisible) {
            self::assertStringContainsString($texteVisible, $page->filter('main')->text());
        }

        return $page;
    }
}
