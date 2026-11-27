<?php

namespace App\Tests\Controller\Ticket;

use App\Entity\Utilisateur;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use Symfony\Component\Routing\RouterInterface;

/**
 * ⚠ TEST IDOR (R1 §3.2, CdC §2.1, D-27) — preuve pour le rapport de recette R4.
 *
 * IDOR = accéder à l'objet d'un autre en changeant son numéro dans l'adresse (/tickets/42 -> /tickets/43).
 * Deux utilisateurs, A et B. A déclare un ticket. B est connecté, envoie des requêtes PARFAITEMENT formées
 * (bon format, jeton CSRF valide) sur le ticket de A, sur TOUTES les routes qui reçoivent un numéro de ticket.
 *
 * Attendu à chaque fois : erreur 403, rien de modifié en base, et une ligne ACCESS_DENIED dans le journal.
 * Le scénario manuel correspondant est dans docs/recette/test-idor.md.
 */
final class IdorTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const A = 'alice.a@latournelle.example';
    private const B = 'bruno.b@latournelle.example';
    private const TECH = 'tech@latournelle.example';
    private const DIRECTION = 'direction@latournelle.example';

    /**
     * Toutes les routes qui reçoivent un numéro de ticket, avec une requête valide pour chacune.
     * Si une route est ajoutée sans être listée ici, testToutesLesRoutesAvecUnNumeroSontCouvertes échoue.
     *
     * @var array<string, array{0: string, 1: string, 2: string|null, 3: array<string, mixed>}> route => [méthode, suffixe, formulaire, données]
     */
    private const ROUTES = [
        'app_ticket_voir' => ['GET', '', null, []],
        'app_ticket_commenter' => ['POST', '/commenter', 'commentaire', ['contenu' => 'Je passe voir']],
        'app_ticket_joindre' => ['POST', '/joindre', null, []],
        // PIECE est remplacé par le numéro d'une vraie photo du ticket visé
        'app_ticket_piece' => ['GET', '/pieces/PIECE', null, []],
        'app_ticket_prendre' => ['POST', '/prendre', null, []],
        'app_ticket_reprendre' => ['POST', '/reprendre', 'reprendre', ['justification' => 'Je reprends']],
        'app_ticket_affecter' => ['POST', '/affecter', 'affecter', ['technicien' => '1', 'justification' => 'À traiter']],
        'app_ticket_statut' => ['POST', '/statut', 'statut', ['statut' => 'rejete', 'justification' => 'Hors périmètre']],
        'app_ticket_priorite' => ['POST', '/priorite', 'priorite', ['priorite' => 'basse', 'justification' => 'Pas urgent']],
        'app_ticket_annuler' => ['POST', '/annuler', 'annuler', ['justification' => 'Erreur']],
        'app_ticket_confirmer' => ['POST', '/confirmer', null, []],
        'app_ticket_rouvrir' => ['POST', '/rouvrir', 'rouvrir', ['justification' => 'Toujours en panne']],
    ];

    private string $motDePasse;
    private Utilisateur $a;
    private Utilisateur $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();

        $this->motDePasse = $this->motDePasseAleatoire();
        $this->a = $this->creerUtilisateur(self::A, $this->motDePasse, nom: 'Aubert', prenom: 'Alice');
        $this->b = $this->creerUtilisateur(self::B, $this->motDePasse, nom: 'Blanc', prenom: 'Bruno');
        $this->creerUtilisateur(self::TECH, $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->creerUtilisateur(self::DIRECTION, $this->motDePasse, Role::Direction, nom: 'Leroy', prenom: 'Hugo');
    }

    public function testToutesLesRoutesAvecUnNumeroSontCouvertes(): void
    {
        $routes = static::getContainer()->get(RouterInterface::class)->getRouteCollection();

        $avecNumero = [];
        foreach ($routes as $nom => $route) {
            if (str_starts_with($nom, 'app_ticket') && str_contains($route->getPath(), '{id}')) {
                $avecNumero[] = $nom;
            }
        }

        sort($avecNumero);
        $couvertes = array_keys(self::ROUTES);
        sort($couvertes);
        self::assertSame($avecNumero, $couvertes, 'Une route qui reçoit un numéro de ticket n\'est pas dans le test IDOR.');
    }

    /**
     * B attaque le ticket de A, dans chacun des états où une action serait possible pour quelqu'un d'autre.
     */
    public function testBNePeutRienFaireSurLeTicketDeA(): void
    {
        $etats = [StatutTicket::Nouveau, StatutTicket::EnCours, StatutTicket::Resolu];

        foreach ($etats as $etat) {
            $ticket = $this->ticketAuStatut($etat, $this->a, $this->compte(self::TECH));
            $id = (int) $ticket->getId();
            $this->creerPiece($ticket);
            $avant = $this->photo($id);
            $refusAvant = $this->nombreDeRefus();

            $this->changerDeCompte(self::B, $this->motDePasse);

            foreach (self::ROUTES as $route => [$methode, $suffixe, $formulaire, $donnees]) {
                $this->envoyer($id, $methode, $suffixe, $formulaire, $donnees);

                self::assertResponseStatusCodeSame(403, sprintf('%s sur le ticket de A (%s) : B aurait dû être refusé.', $route, $etat->value));
            }

            // Rien n'a bougé : ni le ticket, ni ses commentaires, ni son historique
            self::assertSame($avant, $this->photo($id), sprintf('Le ticket de A (%s) a été modifié par B.', $etat->value));

            // ENF-14 : chaque refus est journalisé avec le compte de B et le ticket visé
            $refus = \array_slice($this->refus(), $refusAvant);
            self::assertCount(\count(self::ROUTES), $refus);
            foreach ($refus as $ligne) {
                self::assertEquals($this->b->getId(), $ligne['id_acteur']);
                self::assertSame('ticket', $ligne['cible_type']);
                self::assertEquals($id, $ligne['cible_id']);
                self::assertStringStartsWith('app_ticket_', $ligne['detail']);
            }
        }
    }

    public function testLaListeDeBNeContientPasLeTicketDeA(): void
    {
        $ticketDeA = $this->declarerTicket($this->a, 'Écran cassé en A101');
        $ticketDeB = $this->declarerTicket($this->b, 'Souris introuvable');

        $this->changerDeCompte(self::B, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets');

        self::assertCount(1, $page->filter('tr[data-ticket]'));
        self::assertCount(1, $page->filter(sprintf('tr[data-ticket="%d"]', $ticketDeB->getId())));
        self::assertStringNotContainsString('Écran cassé en A101', $page->html());

        // La file de tous les tickets est réservée aux techniciens et aux administrateurs
        $this->client->request('GET', '/fr/tickets/file');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/fr/tickets/file?q='.$ticketDeA->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testLeMemeEnvoiReussitPourLeProprietaire(): void
    {
        // Contrôle positif : la requête refusée à B est acceptée quand c'est A qui l'envoie
        $ticket = $this->declarerTicket($this->a);
        $id = (int) $ticket->getId();

        $this->changerDeCompte(self::A, $this->motDePasse);

        $this->client->request('GET', '/fr/tickets/'.$id);
        self::assertResponseIsSuccessful();

        $this->envoyer($id, 'POST', '/commenter', 'commentaire', ['contenu' => 'Précision : c\'est le PC du fond']);
        self::assertResponseRedirects('/fr/tickets/'.$id);

        $this->envoyer($id, 'POST', '/annuler', 'annuler', ['justification' => 'Erreur de ma part']);
        self::assertResponseRedirects('/fr/tickets/'.$id);
        self::assertSame('annule', $this->ticketEnBase($id)['statut']);
        self::assertSame(0, $this->nombreDeRefus());
    }

    public function testLaDirectionNeVoitQueSesPropresTickets(): void
    {
        $ticketDeA = $this->declarerTicket($this->a);
        $this->creerPiece($ticketDeA);
        $ticketDeLaDirection = $this->declarerTicket($this->compte(self::DIRECTION), 'Chauffage du bureau');

        $this->changerDeCompte(self::DIRECTION, $this->motDePasse);

        // Le ticket d'un autre : refusé, sur toutes les routes
        foreach (self::ROUTES as $route => [$methode, $suffixe, $formulaire, $donnees]) {
            $this->envoyer((int) $ticketDeA->getId(), $methode, $suffixe, $formulaire, $donnees);
            self::assertResponseStatusCodeSame(403, $route.' : la Direction ne voit pas les tickets des autres.');
        }
        $this->client->request('GET', '/fr/tickets/file');
        self::assertResponseStatusCodeSame(403);

        // Son propre ticket : visible, comme pour tout déclarant (H15)
        $this->client->request('GET', '/fr/tickets/'.$ticketDeLaDirection->getId());
        self::assertResponseIsSuccessful();
    }

    public function testUnTechnicienNePeutPasAgirALaPlaceDuDeclarant(): void
    {
        $nouveau = $this->declarerTicket($this->a);
        $resolu = $this->ticketAuStatut(StatutTicket::Resolu, $this->a, $this->compte(self::TECH));

        $this->changerDeCompte(self::TECH, $this->motDePasse);

        // Il voit tous les tickets…
        $this->client->request('GET', '/fr/tickets/'.$nouveau->getId());
        self::assertResponseIsSuccessful();

        // … mais annuler, confirmer et rouvrir appartiennent au déclarant
        $this->envoyer((int) $nouveau->getId(), 'POST', '/annuler', 'annuler', ['justification' => 'À la place de A']);
        self::assertResponseStatusCodeSame(403);
        $this->envoyer((int) $resolu->getId(), 'POST', '/confirmer', null, []);
        self::assertResponseStatusCodeSame(403);
        $this->envoyer((int) $resolu->getId(), 'POST', '/rouvrir', 'rouvrir', ['justification' => 'À la place de A']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame('nouveau', $this->ticketEnBase((int) $nouveau->getId())['statut']);
        self::assertSame('resolu', $this->ticketEnBase((int) $resolu->getId())['statut']);
    }

    public function testLeCompteAdministrateurNeDeclarePasDeTicket(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        [, $secret] = $this->creerAdminEnrole('alice.admin+admin@latournelle.example', $motDePasse);
        $this->seConnecterEnAdmin('alice.admin+admin@latournelle.example', $motDePasse, $secret);

        $this->client->request('GET', '/fr/tickets/declarer');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/fr/tickets');
        self::assertResponseStatusCodeSame(403);

        // Mais il voit la file et le détail de tous les tickets (CdC §2.1)
        $ticket = $this->declarerTicket($this->a);
        $this->client->request('GET', '/fr/tickets/file');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/fr/tickets/'.$ticket->getId());
        self::assertResponseIsSuccessful();
    }

    public function testUnVisiteurNonConnecteEstRenvoyeALaConnexion(): void
    {
        $ticket = $this->declarerTicket($this->a);

        foreach (['/fr/tickets', '/fr/tickets/file', '/fr/tickets/declarer', '/fr/tickets/'.$ticket->getId(), '/fr/notifications'] as $adresse) {
            $this->client->request('GET', $adresse);
            self::assertResponseRedirects('/fr/login', null, $adresse);
        }
        $this->client->request('POST', '/fr/tickets/'.$ticket->getId().'/annuler');
        self::assertResponseRedirects('/fr/login');
    }

    public function testUnNumeroInexistantDonneUne404(): void
    {
        $this->changerDeCompte(self::B, $this->motDePasse);

        $this->client->request('GET', '/fr/tickets/999999');
        self::assertResponseStatusCodeSame(404);
        // Un numéro qui n'est pas un nombre ne correspond à aucune route
        $this->client->request('GET', "/fr/tickets/1' OR '1'='1");
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Envoie une requête bien formée, avec un jeton CSRF VALIDE pour la session en cours :
     * si elle est refusée, c'est donc le contrôle d'accès qui refuse, pas la protection CSRF.
     *
     * @param array<string, mixed> $donnees
     */
    private function envoyer(int $id, string $methode, string $suffixe, ?string $formulaire, array $donnees): void
    {
        if (str_contains($suffixe, 'PIECE')) {
            $suffixe = str_replace('PIECE', (string) $this->connexionSql()->fetchOne('SELECT MAX(id_piece) FROM piece_jointe WHERE id_ticket = ?', [$id]), $suffixe);
        }
        $adresse = '/fr/tickets/'.$id.$suffixe;
        if ('GET' === $methode) {
            $this->client->request('GET', $adresse);

            return;
        }

        $corps = null === $formulaire
            ? ['_csrf_token' => $this->jetonCsrf('ticket-'.$id)]
            : [$formulaire => $donnees + ['_token' => $this->jetonCsrf($formulaire)]];

        $this->client->request('POST', $adresse, $corps);
    }

    /** État complet du ticket : sa ligne, ses commentaires, ses photos et ses lignes d'historique. */
    private function photo(int $id): array
    {
        return [
            $this->ticketEnBase($id),
            (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM commentaire WHERE id_ticket = ?', [$id]),
            (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe WHERE id_ticket = ?', [$id]),
            \count($this->historiqueEnBase($id)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function refus(): array
    {
        return array_values(array_filter($this->journal(), static fn (array $ligne): bool => 'ACCESS_DENIED' === $ligne['action']));
    }

    private function nombreDeRefus(): int
    {
        return \count($this->refus());
    }
}
