<?php

namespace App\Tests\Controller\Ticket;

use App\Enum\Impact;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;

/**
 * Notifications (US05, US08, CdC §3.1, D-30) : e-mail au déclarant à chaque changement de statut,
 * alerte immédiate aux techniciens pour un ticket critique, cloche avec le nombre de non lues.
 * E-mails MINIMAUX : numéro, statut et lien, jamais le contenu du ticket (R1 §2).
 */
final class NotificationsTicketTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const USER = 'claire.martin@latournelle.example';
    private const AUTRE = 'thomas.bernard@latournelle.example';
    private const TECH = 'nadia.petit@latournelle.example';
    private const TECH2 = 'lea.roux@latournelle.example';
    private const TITRE = 'Titre-confidentiel-du-ticket';

    private string $motDePasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();
        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::USER, $this->motDePasse, nom: 'Martin', prenom: 'Claire');
        $this->creerUtilisateur(self::AUTRE, $this->motDePasse, nom: 'Bernard', prenom: 'Thomas');
        $this->creerUtilisateur(self::TECH, $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->creerUtilisateur(self::TECH2, $this->motDePasse, Role::Technicien, nom: 'Roux', prenom: 'Léa');
    }

    public function testEmailMinimalAuDeclarantAChaqueChangementDeStatut(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER), self::TITRE);
        $id = (int) $ticket->getId();

        // Le technicien change le statut par l'interface : un e-mail part vers le déclarant
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$id);
        $this->client->submit($page->filter('#formulaire-prendre')->form());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', self::USER);
        self::assertEmailHeaderSame($email, 'Subject', sprintf('Ticket\'Tournelle : ticket #%d — Assigné', $id));
        self::assertEmailTextBodyContains($email, sprintf('Le ticket #%d a maintenant le statut « Assigné ».', $id));
        self::assertEmailTextBodyContains($email, 'https://localhost/fr/tickets/'.$id);

        // MINIMAL : ni le titre, ni la description, ni le nom du technicien
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody(), (string) $email->getSubject()] as $contenu) {
            self::assertStringNotContainsString(self::TITRE, $contenu);
            self::assertStringNotContainsString('ne s\'affiche plus', $contenu);
            self::assertStringNotContainsString('Petit', $contenu);
        }

        // Chaque changement suivant envoie un e-mail, y compris avec une justification : elle n'y figure pas
        $page = $this->client->followRedirect();
        $this->client->submit($page->filter('form[name="statut"]')->form(['statut[statut]' => 'en_cours', 'statut[justification]' => 'Justification-secrete']));
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertStringNotContainsString('Justification-secrete', (string) $email->getTextBody().$email->getHtmlBody());

        // Une ligne par envoi dans la table notification : 3 e-mails (accusé, assigné, en cours)
        self::assertSame(3, (int) $this->connexionSql()->fetchOne("SELECT COUNT(*) FROM notification WHERE canal = 'email' AND id_destinataire = ?", [$this->compte(self::USER)->getId()]));
    }

    public function testAlerteCritiqueAuxTechniciens(): void
    {
        // Ticket critique déclaré par le formulaire : alerte immédiate (US08)
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        $this->client->submit($page->filter('form[name="ticket"]')->form([
            'ticket[titre]' => self::TITRE,
            'ticket[description]' => 'Alarme incendie muette',
            'ticket[salle]' => (string) $this->connexionSql()->fetchOne('SELECT id_salle FROM salle'),
            'ticket[categorie]' => (string) $this->categorie()->getId(),
            'ticket[impact]' => 'etablissement',
            'ticket[urgence]' => 'bloquant',
        ]));

        // 3 e-mails : accusé de réception au déclarant + alerte aux 2 techniciens
        self::assertEmailCount(3);
        $destinataires = [];
        foreach (self::getMailerMessages() as $email) {
            $destinataires[$email->getTo()[0]->getAddress()] = (string) $email->getSubject();
            self::assertStringNotContainsString(self::TITRE, (string) $email->getTextBody().$email->getHtmlBody().$email->getSubject());
        }
        self::assertArrayHasKey(self::TECH, $destinataires);
        self::assertArrayHasKey(self::TECH2, $destinataires);
        self::assertStringContainsString('CRITIQUE', $destinataires[self::TECH]);

        // La cloche des techniciens affiche 1 ; celle du déclarant rien (on ne se notifie pas soi-même)
        self::assertCount(0, $this->client->followRedirect()->filter('.tt-cloche-badge'));
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/file');
        self::assertSame('1', $page->filter('.tt-cloche-badge')->text());

        // Un ticket ordinaire n'alerte personne
        $this->declarerTicket($this->compte(self::USER), 'Souris', Impact::Personne, Urgence::PeutAttendre);
        self::assertSame('1', $this->client->request('GET', '/fr/tickets/file')->filter('.tt-cloche-badge')->text());
    }

    public function testClocheListeEtLecture(): void
    {
        $ticket = $this->ticketAuStatut(StatutTicket::EnCours, $this->compte(self::USER), $this->compte(self::TECH));
        $id = (int) $ticket->getId();
        $this->gestion()->commenter($this->ticket($id), $this->compte(self::TECH), 'Je passe à 14 h', false);
        $this->gestion()->commenter($this->ticket($id), $this->compte(self::TECH), 'Note interne', true);

        // Déclarant : 2 changements de statut faits par le technicien + 1 commentaire public = 3 (l'interne ne notifie pas)
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets');
        self::assertSame('3', $page->filter('.tt-cloche-badge')->text());

        $page = $this->client->request('GET', '/fr/notifications');
        self::assertCount(3, $page->filter('#notifications li[data-notification]'));
        $texte = $page->filter('#notifications')->text();
        self::assertStringContainsString(sprintf('Ticket #%d : nouveau commentaire', $id), $texte);
        self::assertStringContainsString(sprintf('Ticket #%d : statut « En cours »', $id), $texte);
        // La liste ne recopie pas le contenu du commentaire
        self::assertStringNotContainsString('Je passe à 14 h', $texte);

        // Ouvrir une notification la marque comme lue et mène au ticket
        $this->client->submit($page->filter('#notifications li[data-notification] form')->first()->form());
        self::assertResponseRedirects('/fr/tickets/'.$id);
        self::assertSame('2', $this->client->followRedirect()->filter('.tt-cloche-badge')->text());

        // « Tout marquer comme lu »
        $page = $this->client->request('GET', '/fr/notifications');
        $this->client->submit($page->filter('form[action$="/tout-lire"]')->form());
        self::assertCount(0, $this->client->followRedirect()->filter('.tt-cloche-badge'));
    }

    public function testUneNotificationNeSOuvreQueParSonDestinataire(): void
    {
        // IDOR sur les notifications : même règle que pour les tickets
        $ticket = $this->ticketAuStatut(StatutTicket::Assigne, $this->compte(self::USER), $this->compte(self::TECH));
        $notification = (int) $this->connexionSql()->fetchOne(
            "SELECT id_notification FROM notification WHERE canal = 'in_app' AND id_destinataire = ?",
            [$this->compte(self::USER)->getId()],
        );

        $this->changerDeCompte(self::AUTRE, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/notifications');
        self::assertCount(0, $page->filter('#notifications li[data-notification]'), 'La liste ne montre que ses propres notifications.');

        $this->client->request('POST', '/fr/notifications/'.$notification.'/ouvrir', ['_csrf_token' => $this->jetonCsrf('notification-'.$notification)]);
        self::assertResponseStatusCodeSame(403);

        // Toujours non lue, et la tentative est journalisée
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT lue FROM notification WHERE id_notification = ?', [$notification]));
        $refus = array_values(array_filter($this->journal(), static fn (array $l): bool => 'ACCESS_DENIED' === $l['action']))[0];
        self::assertSame('notification', $refus['cible_type']);
        self::assertEquals($notification, $refus['cible_id']);
        self::assertNotNull($ticket->getId());
    }

    public function testTechnicienPrevenuQuandUnAdminLuiAffecteUnTicket(): void
    {
        $ticket = $this->declarerTicket($this->compte(self::USER));
        $admin = $this->creerUtilisateur('alice.admin+admin@latournelle.example', $this->motDePasseAleatoire(), Role::Admin, nom: 'Admin', prenom: 'Alice');

        $this->gestion()->affecter($this->ticket($ticket), $this->compte($admin), $this->compte(self::TECH), 'Référente du bâtiment A');

        $evenements = $this->connexionSql()->fetchFirstColumn(
            'SELECT CONCAT(canal, ":", evenement) FROM notification WHERE id_destinataire = ? ORDER BY id_notification',
            [$this->compte(self::TECH)->getId()],
        );
        self::assertSame(['in_app:affectation', 'email:affectation'], $evenements);
    }

    public function testEmailDansLaLangueDuDeclarant(): void
    {
        $this->connexionSql()->executeStatement("UPDATE utilisateur SET langue = 'en' WHERE email = ?", [self::USER]);
        $this->oublierLesEntites();
        $ticket = $this->declarerTicket($this->compte(self::USER));

        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$ticket->getId());
        $this->client->submit($page->filter('#formulaire-prendre')->form());

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', sprintf('Ticket\'Tournelle: ticket #%d — Assigned', $ticket->getId()));
        self::assertEmailTextBodyContains($email, '/en/tickets/'.$ticket->getId());
    }
}
