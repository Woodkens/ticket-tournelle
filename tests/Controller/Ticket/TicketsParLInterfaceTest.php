<?php

namespace App\Tests\Controller\Ticket;

use App\Enum\Impact;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Les tickets vus depuis le navigateur : déclarer (US01), « Mes tickets » (US02), tableau de bord
 * technicien (US04), détail, commentaires (US12, US17) et cycle de vie complet (CdC §3.1).
 */
final class TicketsParLInterfaceTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const USER = 'claire.martin@latournelle.example';
    private const TECH = 'nadia.petit@latournelle.example';
    private const TECH2 = 'lea.roux@latournelle.example';

    private string $motDePasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle('Bâtiment A', 'A101', 'Vidéoprojecteur');
        $this->creerSalle('Bâtiment B', 'B201', 'Imprimante');

        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::USER, $this->motDePasse, nom: 'Martin', prenom: 'Claire');
        $this->creerUtilisateur(self::TECH, $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->creerUtilisateur(self::TECH2, $this->motDePasse, Role::Technicien, nom: 'Roux', prenom: 'Léa');
    }

    // ---------------------------------------------------------------- Déclarer

    public function testDeclarerUnTicket(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        self::assertResponseIsSuccessful();

        // Maquette W2 : salles groupées par bâtiment, deux questions, PAS de champ « priorité »
        self::assertCount(2, $page->filter('select[name="ticket[salle]"] optgroup'));
        self::assertCount(3, $page->filter('input[name="ticket[impact]"]'));
        self::assertCount(3, $page->filter('input[name="ticket[urgence]"]'));
        self::assertCount(0, $page->filter('[name="ticket[priorite]"]'));
        self::assertStringContainsString('critique', (string) $page->filter('#bloc-priorite')->attr('data-matrice'));

        $this->client->submit($page->filter('form[name="ticket"]')->form($this->saisie([
            'ticket[impact]' => 'etablissement',
            'ticket[urgence]' => 'bloquant',
        ])));

        $id = (int) $this->connexionSql()->fetchOne('SELECT MAX(id_ticket) FROM ticket');
        self::assertResponseRedirects('/fr/tickets/'.$id);
        $page = $this->client->followRedirect();
        self::assertStringContainsString(sprintf('Ticket #%d enregistré.', $id), $page->filter('.alert-success')->text());

        // Priorité calculée par le serveur (matrice §4.2), statut « Nouveau », première ligne d'historique
        $ticket = $this->ticketEnBase($id);
        self::assertSame('critique', $ticket['priorite']);
        self::assertSame('nouveau', $ticket['statut']);
        self::assertNull($ticket['id_assigne']);
        self::assertSame([[null, 'nouveau']], array_map(static fn (array $l): array => [$l['ancien_statut'], $l['nouveau_statut']], $this->historiqueEnBase($id)));

        self::assertStringContainsString('Critique', $page->filter('#badges-ticket')->text());
        self::assertStringContainsString('Ticket déclaré', $page->filter('#historique')->text());
    }

    public function testUnePrioriteEnvoyeeParLeNavigateurNEstPasLue(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $formulaire = $this->client->request('GET', '/fr/tickets/declarer')->filter('form[name="ticket"]')->form($this->saisie([
            'ticket[impact]' => 'personne',
            'ticket[urgence]' => 'peut_attendre',
        ]));

        // Requête écrite à la main : on ajoute une priorité « critique » qui n'existe pas dans le formulaire
        $valeurs = $formulaire->getPhpValues();
        $valeurs['ticket']['priorite'] = 'critique';
        $this->client->request('POST', $formulaire->getUri(), $valeurs);

        // Le champ en trop fait refuser le formulaire ; aucun ticket « critique » n'a été créé
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM ticket'));
    }

    public function testLaSaisieEstValideeParLeServeur(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/declarer');

        // Titre plus long que la colonne du MPD (150), description vide, aucune réponse aux deux questions
        $formulaire = $page->filter('form[name="ticket"]')->form();
        $formulaire->disableValidation();
        $formulaire['ticket[titre]'] = str_repeat('a', 151);
        $formulaire['ticket[description]'] = '';
        $page = $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(4, $page->filter('.invalid-feedback')->count());

        // Équipement d'une AUTRE salle que celle choisie : refusé par le serveur
        $imprimanteB201 = $this->connexionSql()->fetchOne("SELECT id_equipement FROM equipement WHERE type = 'Imprimante'");
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        $page = $this->client->submit($page->filter('form[name="ticket"]')->form($this->saisie(['ticket[equipement]' => (string) $imprimanteB201])));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('ne se trouve pas dans la salle choisie', $page->filter('.invalid-feedback')->text());

        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM ticket'));
    }

    // ---------------------------------------------------------------- Listes

    public function testMesTickets(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);

        // Aucun ticket : message et bouton de déclaration (maquette W3)
        $page = $this->client->request('GET', '/fr/tickets');
        self::assertStringContainsString('Vous n\'avez déclaré aucun incident', $page->filter('main')->text());

        $ouvert = $this->declarerTicket($this->compte(self::USER), 'Prise électrique HS');
        $resolu = $this->ticketAuStatut(StatutTicket::Resolu, $this->compte(self::USER), $this->compte(self::TECH));
        $clos = $this->ticketAuStatut(StatutTicket::Cloture, $this->compte(self::USER), $this->compte(self::TECH));

        $page = $this->client->request('GET', '/fr/tickets');
        self::assertCount(3, $page->filter('tr[data-ticket]'));
        // Le ticket résolu porte un badge « À confirmer » bien visible
        self::assertStringContainsString('À confirmer', $page->filter(sprintf('tr[data-ticket="%d"]', $resolu->getId()))->text());
        self::assertStringNotContainsString('À confirmer', $page->filter(sprintf('tr[data-ticket="%d"]', $ouvert->getId()))->text());

        // Filtres simples par statut
        self::assertCount(1, $this->client->request('GET', '/fr/tickets?filtre=en_cours')->filter('tr[data-ticket]'));
        self::assertCount(1, $this->client->request('GET', '/fr/tickets?filtre=a_confirmer')->filter('tr[data-ticket]'));
        $clotures = $this->client->request('GET', '/fr/tickets?filtre=clotures');
        self::assertCount(1, $clotures->filter(sprintf('tr[data-ticket="%d"]', $clos->getId())));
        // Une valeur de filtre inconnue est ignorée
        self::assertCount(3, $this->client->request('GET', '/fr/tickets?filtre=nimporte')->filter('tr[data-ticket]'));
    }

    public function testTableauDeBordTechnicien(): void
    {
        $user = $this->compte(self::USER);
        $salleB = $this->em()->getRepository(\App\Entity\Salle::class)->findOneBy(['nom' => 'B201']);

        // Créés dans cet ordre : basse, critique, haute, puis une seconde basse
        $basse1 = $this->declarerTicket($user, 'Souris qui accroche', Impact::Personne, Urgence::PeutAttendre);
        $critique = $this->declarerTicket($user, 'Alarme incendie muette', Impact::Etablissement, Urgence::Bloquant, $salleB);
        $haute = $this->declarerTicket($user, 'Wi-Fi coupé en salle', Impact::Salle, Urgence::Bloquant);
        $basse2 = $this->declarerTicket($user, 'Clavier usé', Impact::Personne, Urgence::Genant);
        $this->connexionSql()->executeStatement('UPDATE ticket SET date_creation = DATE_SUB(NOW(), INTERVAL 3 DAY) WHERE id_ticket = ?', [$basse1->getId()]);
        $enCours = $this->ticketAuStatut(StatutTicket::EnCours, $user, $this->compte(self::TECH2));

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/file');
        self::assertResponseIsSuccessful();

        // Triée par priorité (critique, haute, moyenne, basse) puis par ancienneté
        $ordre = array_map('intval', $page->filter('#file-tickets tr[data-ticket]')->extract(['data-ticket']));
        self::assertSame([$critique->getId(), $haute->getId(), $enCours->getId(), $basse1->getId(), $basse2->getId()], $ordre);

        // Bandeau rouge du ticket critique non assigné, avec « Prendre en charge »
        $bandeau = $page->filter('#bandeau-critique');
        self::assertStringContainsString('#'.$critique->getId(), $bandeau->text());
        self::assertStringContainsString('Alarme incendie muette', $bandeau->text());
        self::assertCount(1, $bandeau->filter('form[action$="/prendre"]'));

        // Les 4 compteurs
        self::assertSame('4', $page->filter('[data-compteur="non_assignes"] .fs-3')->text());
        self::assertSame('1', $page->filter('[data-compteur="en_cours"] .fs-3')->text());
        self::assertSame('0', $page->filter('[data-compteur="en_attente"] .fs-3')->text());
        self::assertSame('1', $page->filter('[data-compteur="critiques"] .fs-3')->text());

        // Action : « Prendre » si le ticket est libre, « Mettre à jour » sinon
        self::assertStringContainsString('Prendre', $page->filter(sprintf('tr[data-ticket="%d"]', $haute->getId()))->text());
        $ligneEnCours = $page->filter(sprintf('tr[data-ticket="%d"]', $enCours->getId()))->text();
        self::assertStringContainsString('Mettre à jour', $ligneEnCours);
        self::assertStringContainsString('Léa Roux', $ligneEnCours);

        // Filtres et recherche (titre, salle, numéro)
        $compter = fn (string $requete): int => $this->client->request('GET', '/fr/tickets/file?'.$requete)->filter('#file-tickets tr[data-ticket]')->count();
        self::assertSame(2, $compter('priorite=basse'));
        self::assertSame(1, $compter('statut=en_cours'));
        self::assertSame(5, $compter('categorie='.$this->categorie()->getId()));
        self::assertSame(1, $compter('q=wi-fi'));
        self::assertSame(1, $compter('q=B201'));
        self::assertSame(1, $compter('q=%23'.$haute->getId()));
        self::assertSame(1, $compter('q='.$haute->getId()));
        self::assertSame(0, $compter('q=introuvable'));
        // Valeurs de filtre inconnues : ignorées, pas d'erreur
        self::assertSame(5, $compter('statut=nimporte&priorite=xyz&categorie=abc'));
    }

    // ---------------------------------------------------------------- Cycle de vie

    public function testCycleDeVieCompletParLInterface(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER));
        $id = (int) $ticket->getId();
        $adresse = '/fr/tickets/'.$id;

        // 1. Le technicien prend le ticket en UN clic, sans justification
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', $adresse);
        self::assertCount(0, $page->filter('#formulaire-prendre textarea'));
        $this->client->submit($page->filter('#formulaire-prendre')->form());
        $page = $this->client->followRedirect();
        self::assertStringContainsString('Pris en charge par Nadia Petit', $page->filter('#historique')->text());
        self::assertStringContainsString('Nadia Petit', $page->filter('#informations')->text());

        // 2. La carte « Changer le statut » ne propose QUE les transitions permises depuis « Assigné »
        self::assertSame(['', 'en_cours', 'rejete'], $page->filter('select[name="statut[statut]"] option')->extract(['value']));
        $page = $this->changerLeStatut($page, 'en_cours', 'Je passe en salle A101 à 10 h');
        self::assertSame(['', 'en_attente', 'resolu'], $page->filter('select[name="statut[statut]"] option')->extract(['value']));

        // 3. En attente, puis reprise
        $page = $this->changerLeStatut($page, 'en_attente', 'Quelle est la marque du vidéoprojecteur ?');
        self::assertSame(['', 'en_cours'], $page->filter('select[name="statut[statut]"] option')->extract(['value']));
        $page = $this->changerLeStatut($page, 'en_cours', 'Réponse reçue');

        // 4. Résolu : la justification est la solution apportée
        $page = $this->changerLeStatut($page, 'resolu', 'Lampe du vidéoprojecteur remplacée');
        self::assertCount(0, $page->filter('#carte-statut'), 'Après « Résolu », la suite appartient au déclarant.');

        // 5. Le déclarant voit « À confirmer », puis confirme : le ticket est clôturé
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', $adresse);
        self::assertStringContainsString('Lampe du vidéoprojecteur remplacée', $page->filter('#historique')->text());
        $this->client->submit($page->filter('#formulaire-confirmer')->form());
        $page = $this->client->followRedirect();

        self::assertSame('cloture', $this->ticketEnBase($id)['statut']);
        self::assertStringContainsString('Résolution confirmée par le déclarant', $page->filter('#historique')->text());
        // Lecture seule : plus aucun formulaire d'action ni de commentaire
        self::assertCount(0, $page->filter('form[name="commentaire"], #carte-statut, #carte-annuler, #carte-confirmer'));
        self::assertStringContainsString('lecture seule', $page->filter('main')->text());

        // 7 lignes d'historique, une par étape
        self::assertCount(7, $this->historiqueEnBase($id));
        self::assertCount(7, $page->filter('#historique li'));
    }

    public function testJustificationObligatoireEtTransitionInterdite(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Assigne, $this->compte(self::USER), $this->compte(self::TECH));
        $id = (int) $ticket->getId();

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$id);

        // Justification vide : la page revient avec l'erreur, rien n'est écrit
        $formulaire = $page->filter('form[name="statut"]')->form(['statut[statut]' => 'en_cours']);
        $formulaire->disableValidation();
        $formulaire['statut[justification]'] = '   ';
        $page = $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $page->filter('#carte-statut .invalid-feedback'));

        // Transition hors table (« Assigné » -> « Clôturé »), envoyée à la main : refusée
        $formulaire = $page->filter('form[name="statut"]')->form();
        $formulaire->disableValidation();
        $formulaire['statut[statut]'] = 'cloture';
        $formulaire['statut[justification]'] = 'Je clôture directement';
        $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422);

        self::assertSame('assigne', $this->ticketEnBase($id)['statut']);
        self::assertCount(2, $this->historiqueEnBase($id));
    }

    public function testUnAutreTechnicienDoitDAbordReprendreLeTicket(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::EnCours, $this->compte(self::USER), $this->compte(self::TECH));
        $id = (int) $ticket->getId();

        $this->changerDeCompte(self::TECH2, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$id);

        // Pas de carte « Changer le statut » pour lui, et une requête écrite à la main est refusée
        self::assertCount(0, $page->filter('#carte-statut'));
        $this->client->request('POST', '/fr/tickets/'.$id.'/statut', ['statut' => ['statut' => 'resolu', 'justification' => 'x', '_token' => $this->jetonCsrf('statut')]]);
        self::assertResponseStatusCodeSame(403);

        // Il reprend le ticket, avec une justification : il devient le seul responsable
        $page = $this->client->request('GET', '/fr/tickets/'.$id);
        $this->client->submit($page->filter('form[name="reprendre"]')->form(['reprendre[justification]' => 'Nadia est absente cette semaine']));
        $page = $this->client->followRedirect();

        self::assertEquals($this->compte(self::TECH2)->getId(), $this->ticketEnBase($id)['id_assigne']);
        self::assertSame('en_cours', $this->ticketEnBase($id)['statut']);
        self::assertStringContainsString('Changement de responsable', $page->filter('#historique')->text());
        self::assertStringContainsString('Nadia est absente cette semaine', $page->filter('#historique')->text());
        self::assertCount(1, $page->filter('#carte-statut'));
    }

    public function testRejetAvecMotifEtAnnulationParLeDeclarant(): void
    {
        $aRejeter = $this->declarerTicket($this->compte(self::USER), 'Doublon');
        $aAnnuler = $this->declarerTicket($this->compte(self::USER), 'Erreur de salle');
        $pris = $this->ticketAuStatut(StatutTicket::Assigne, $this->compte(self::USER), $this->compte(self::TECH));

        // Rejet par un technicien, depuis « Nouveau », avec son motif
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$aRejeter->getId());
        self::assertSame(['', 'rejete'], $page->filter('select[name="statut[statut]"] option')->extract(['value']));
        $this->changerLeStatut($page, 'rejete', 'Doublon du ticket précédent');
        self::assertSame('rejete', $this->ticketEnBase((int) $aRejeter->getId())['statut']);
        self::assertSame('Doublon du ticket précédent', $this->historiqueEnBase((int) $aRejeter->getId())[1]['motif']);

        // Annulation par le déclarant : seulement tant que le ticket est « Nouveau »
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$aAnnuler->getId());
        $this->client->submit($page->filter('form[name="annuler"]')->form(['annuler[justification]' => 'Mauvaise salle, je recommence']));
        self::assertSame('annule', $this->ticketEnBase((int) $aAnnuler->getId())['statut']);

        $page = $this->client->request('GET', '/fr/tickets/'.$pris->getId());
        self::assertCount(0, $page->filter('#carte-annuler'), 'Un ticket déjà pris ne s\'annule plus (US14).');
        $this->client->request('POST', '/fr/tickets/'.$pris->getId().'/annuler', ['annuler' => ['justification' => 'x', '_token' => $this->jetonCsrf('annuler')]]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('assigne', $this->ticketEnBase((int) $pris->getId())['statut']);
    }

    public function testLeDeclarantRouvreUnTicketResolu(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::Resolu, $this->compte(self::USER), $this->compte(self::TECH));
        $id = (int) $ticket->getId();

        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$id);
        $this->client->submit($page->filter('form[name="rouvrir"]')->form(['rouvrir[justification]' => 'L\'image clignote toujours']));

        // « Rouvert » = retour à « En cours », avec le même technicien (CdC §3)
        $enBase = $this->ticketEnBase($id);
        self::assertSame('en_cours', $enBase['statut']);
        self::assertEquals($this->compte(self::TECH)->getId(), $enBase['id_assigne']);
        self::assertNull($enBase['date_resolution']);
    }

    public function testUnAdministrateurAffecteAUnTechnicien(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER));
        $id = (int) $ticket->getId();
        $motDePasse = $this->motDePasseAleatoire();
        [$admin, $secret] = $this->creerAdminEnrole('alice.admin+admin@latournelle.example', $motDePasse);
        $this->seConnecterEnAdmin('alice.admin+admin@latournelle.example', $motDePasse, $secret);

        $page = $this->client->request('GET', '/fr/tickets/'.$id);
        // La liste ne propose que des techniciens : l'administrateur n'y est pas (C5)
        $choix = $page->filter('select[name="affecter[technicien]"] option')->extract(['value']);
        self::assertNotContains((string) $admin->getId(), $choix);
        self::assertCount(3, $choix); // « Choisir… » + 2 techniciens
        self::assertCount(0, $page->filter('#formulaire-prendre'), 'Un administrateur ne « prend » pas un ticket.');

        $tech = $this->compte(self::TECH);
        $this->client->submit($page->filter('form[name="affecter"]')->form([
            'affecter[technicien]' => (string) $tech->getId(),
            'affecter[justification]' => 'Référente du bâtiment A',
        ]));
        self::assertResponseRedirects('/fr/tickets/'.$id);

        $enBase = $this->ticketEnBase($id);
        self::assertSame('assigne', $enBase['statut']);
        self::assertEquals($tech->getId(), $enBase['id_assigne']);
        $ligne = $this->historiqueEnBase($id)[1];
        self::assertSame('→ Nadia Petit : Référente du bâtiment A', $ligne['motif']);
        self::assertEquals($admin->getId(), $ligne['id_auteur']);
    }

    public function testAjusterLaPrioriteEstJournalise(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER));
        $id = (int) $ticket->getId();

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$id);
        $this->client->submit($page->filter('form[name="priorite"]')->form([
            'priorite[priorite]' => 'haute',
            'priorite[justification]' => 'Salle utilisée pour un examen demain',
        ]));

        self::assertSame('haute', $this->ticketEnBase($id)['priorite']);
        $trace = array_values(array_filter($this->journal(), static fn (array $l): bool => 'TICKET_PRIORITY_CHANGED' === $l['action']))[0];
        self::assertSame('ticket', $trace['cible_type']);
        self::assertEquals($id, $trace['cible_id']);
        self::assertSame('moyenne > haute : Salle utilisée pour un examen demain', $trace['detail']);
    }

    // ---------------------------------------------------------------- Commentaires

    public function testCommentairesPublicsEtInternes(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::EnCours, $this->compte(self::USER), $this->compte(self::TECH));
        $adresse = '/fr/tickets/'.$ticket->getId();

        // Le technicien écrit un commentaire public et un commentaire interne
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', $adresse);
        $this->client->submit($page->filter('form[name="commentaire"]')->form(['commentaire[contenu]' => 'Je passe à 14 h.']));
        $page = $this->client->followRedirect();
        $formulaire = $page->filter('form[name="commentaire"]')->form(['commentaire[contenu]' => 'Attention : appareil hors garantie.']);
        $formulaire['commentaire[interne]']->tick();
        $this->client->submit($formulaire);
        $page = $this->client->followRedirect();

        // Technicien : il voit les deux, l'interne est repérable
        self::assertCount(2, $page->filter('#commentaires article'));
        self::assertCount(1, $page->filter('#commentaires .tt-commentaire-interne'));

        // Déclarant : il ne voit QUE le commentaire public, l'interne n'est même pas dans la page
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', $adresse);
        self::assertCount(1, $page->filter('#commentaires article'));
        self::assertStringContainsString('Je passe à 14 h.', $page->filter('#commentaires')->text());
        self::assertStringNotContainsString('hors garantie', $page->html());

        // Pas de case « interne » pour lui ; s'il l'envoie à la main, le formulaire est refusé
        self::assertCount(0, $page->filter('input[name="commentaire[interne]"]'));
        $formulaire = $page->filter('form[name="commentaire"]')->form(['commentaire[contenu]' => 'Message caché ?']);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['commentaire']['interne'] = '1';
        $this->client->request('POST', $formulaire->getUri(), $valeurs);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM commentaire'));
        self::assertSame(1, (int) $this->connexionSql()->fetchOne("SELECT COUNT(*) FROM commentaire WHERE visibilite = 'interne'"));
    }

    public function testEcransEnAnglais(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER));

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        self::assertSelectorTextContains('h1', 'Dashboard', $this->client->request('GET', '/en/tickets/file')->text());
        $page = $this->client->request('GET', '/en/tickets/'.$ticket->getId());
        self::assertStringContainsString('New', $page->filter('#badges-ticket')->text());
        self::assertStringContainsString('Ticket reported', $page->filter('#historique')->text());
        // Les catégories aussi sont bilingues (C2)
        self::assertStringContainsString('IT hardware', $page->filter('#informations')->text());
    }

    // ---------------------------------------------------------------- Outils

    /**
     * @param array<string, string> $remplace
     *
     * @return array<string, string>
     */
    private function saisie(array $remplace = []): array
    {
        $salle = (string) $this->connexionSql()->fetchOne("SELECT id_salle FROM salle WHERE nom = 'A101'");

        return $remplace + [
            'ticket[titre]' => 'Vidéoprojecteur en panne',
            'ticket[description]' => "L'image ne s'affiche plus.\nLe voyant clignote en rouge.",
            'ticket[salle]' => $salle,
            'ticket[categorie]' => (string) $this->categorie()->getId(),
            'ticket[impact]' => 'salle',
            'ticket[urgence]' => 'genant',
        ];
    }

    private function changerLeStatut(Crawler $page, string $statut, string $justification): Crawler
    {
        $this->client->submit($page->filter('form[name="statut"]')->form([
            'statut[statut]' => $statut,
            'statut[justification]' => $justification,
        ]));
        self::assertResponseRedirects();

        return $this->client->followRedirect();
    }
}
