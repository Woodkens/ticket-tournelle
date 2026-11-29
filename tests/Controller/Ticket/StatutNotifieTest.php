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
 * Chaque notification affiche le statut ANNONCÉ au moment où elle a été créée, pas le statut actuel du ticket (D-54).
 *
 * Défaut trouvé pendant la vidéo de démonstration : Karim passe le ticket de Claire en Assigné, En cours puis Résolu ;
 * les trois notifications de Claire affichaient toutes « statut « Résolu » ».
 */
final class StatutNotifieTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const CLAIRE = 'claire.martin@latournelle.example';
    private const KARIM = 'karim.benali@latournelle.example';

    private string $motDePasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();
        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::CLAIRE, $this->motDePasse, nom: 'Martin', prenom: 'Claire');
        $this->creerUtilisateur(self::KARIM, $this->motDePasse, Role::Technicien, nom: 'Benali', prenom: 'Karim');
    }

    public function testTroisTransitionsDonnentTroisNotificationsAvecLeurStatutDansLOrdre(): void
    {
        $id = (int) $this->declarerTicket($this->compte(self::CLAIRE))->getId();
        $karim = $this->compte(self::KARIM);

        $this->gestion()->prendre($this->ticket($id), $karim);
        $this->gestion()->changerStatut($this->ticket($id), $karim, StatutTicket::EnCours, 'Je passe en salle');
        $this->gestion()->changerStatut($this->ticket($id), $karim, StatutTicket::Resolu, 'Câble HDMI remplacé');

        // En base : un statut enregistré par notification, dans l'ordre des transitions. La cloche ne prévient que des
        // actions des autres (3 lignes) ; l'e-mail part aussi à la déclaration, en accusé de réception (« Nouveau »).
        self::assertSame(['assigne', 'en_cours', 'resolu'], $this->statutsEnBase('in_app'));
        self::assertSame(['nouveau', 'assigne', 'en_cours', 'resolu'], $this->statutsEnBase('email'));

        // E-mails : chacun annonce le statut du moment, pas celui qu'a le ticket quand l'e-mail part
        $emails = array_values(array_filter(self::getMailerMessages(), static fn ($m): bool => str_contains((string) $m->getHeaders()->get('To')?->getBodyAsString(), self::CLAIRE)));
        self::assertCount(4, $emails);
        foreach (['Nouveau', 'Assigné', 'En cours', 'Résolu'] as $rang => $statut) {
            self::assertEmailHeaderSame($emails[$rang], 'Subject', sprintf("Ticket'Tournelle : ticket #%d — %s", $id, $statut));
            self::assertEmailTextBodyContains($emails[$rang], sprintf('Le ticket #%d a maintenant le statut « %s ».', $id, $statut));
        }

        // Cloche de Claire : trois lignes, chacune avec SON statut, dans l'ordre où elles ont été créées
        $this->changerDeCompte(self::CLAIRE, $this->motDePasse);
        self::assertSame([
            sprintf('Ticket #%d : statut « Assigné »', $id),
            sprintf('Ticket #%d : statut « En cours »', $id),
            sprintf('Ticket #%d : statut « Résolu »', $id),
        ], $this->textesDeLaCloche($this->client->request('GET', '/fr/notifications')));
    }

    public function testChaqueTypeDEvenementSAfficheCorrectement(): void
    {
        $claire = $this->compte(self::CLAIRE);
        $karim = $this->compte(self::KARIM);
        $admin = $this->creerUtilisateur('alice.admin+admin@latournelle.example', $this->motDePasseAleatoire(), Role::Admin, nom: 'Admin', prenom: 'Alice');

        // critique : un ticket critique alerte les techniciens
        $critique = (int) $this->declarerTicket($claire, 'Serveur en panne', Impact::Etablissement, Urgence::Bloquant)->getId();
        // affectation : un administrateur confie un ticket à Karim (le ticket passe en « Assigné »)
        $affecte = (int) $this->declarerTicket($claire, 'Imprimante bloquée')->getId();
        $this->gestion()->affecter($this->ticket($affecte), $this->compte($admin), $karim, 'Référent du bâtiment A');
        // commentaire, puis deux changements de statut (CdC §3.1 : Assigné -> En cours -> En attente). À chaque étape,
        // le ticket continue de changer : les notifications déjà créées ne doivent pas suivre.
        $this->gestion()->commenter($this->ticket($affecte), $karim, 'Je passe demain matin', false);
        $this->gestion()->changerStatut($this->ticket($affecte), $karim, StatutTicket::EnCours, 'Je passe en salle');
        $this->gestion()->changerStatut($this->ticket($affecte), $karim, StatutTicket::EnAttente, 'Quelle est la référence ?');

        $this->changerDeCompte(self::KARIM, $this->motDePasse);
        $textesKarim = $this->textesDeLaCloche($this->client->request('GET', '/fr/notifications'));
        self::assertContains(sprintf('Ticket CRITIQUE #%d à prendre en charge', $critique), $textesKarim);
        self::assertContains(sprintf('Ticket #%d : il vous a été affecté', $affecte), $textesKarim);

        // Claire, déclarante : l'affectation lui annonce « Assigné », puis le commentaire et les deux statuts suivants
        $this->changerDeCompte(self::CLAIRE, $this->motDePasse);
        self::assertSame([
            sprintf('Ticket #%d : statut « Assigné »', $affecte),
            sprintf('Ticket #%d : nouveau commentaire', $affecte),
            sprintf('Ticket #%d : statut « En cours »', $affecte),
            sprintf('Ticket #%d : statut « En attente »', $affecte),
        ], $this->textesDeLaCloche($this->client->request('GET', '/fr/notifications')));

        // Chaque notification garde le statut du ticket au moment où elle a été créée, quel que soit son type
        $statuts = $this->connexionSql()->fetchAllKeyValue(
            "SELECT CONCAT(id_ticket, ':', evenement, ':', id_destinataire), statut_notifie FROM notification WHERE canal = 'in_app'",
        );
        self::assertSame('nouveau', $statuts[sprintf('%d:critique:%d', $critique, $karim->getId())]);
        self::assertSame('assigne', $statuts[sprintf('%d:affectation:%d', $affecte, $karim->getId())]);
        self::assertSame('assigne', $statuts[sprintf('%d:commentaire:%d', $affecte, $claire->getId())]);
    }

    public function testUneNotificationEnregistreeAvantLeCorrectifAfficheStatutModifie(): void
    {
        $claire = $this->compte(self::CLAIRE);
        $id = (int) $this->declarerTicket($claire)->getId();

        // Lignes d'avant le correctif : statut_notifie est NULL
        foreach (['statut', 'commentaire'] as $evenement) {
            $this->connexionSql()->executeStatement(
                "INSERT INTO notification (canal, evenement, statut_notifie, lue, id_destinataire, id_ticket) VALUES ('in_app', ?, NULL, 0, ?, ?)",
                [$evenement, $claire->getId(), $id],
            );
        }

        $this->changerDeCompte(self::CLAIRE, $this->motDePasse);
        self::assertSame(
            [sprintf('Ticket #%d : statut modifié', $id), sprintf('Ticket #%d : nouveau commentaire', $id)],
            $this->textesDeLaCloche($this->client->request('GET', '/fr/notifications')),
        );
        self::assertSame(
            [sprintf('Ticket #%d: status changed', $id), sprintf('Ticket #%d: new comment', $id)],
            $this->textesDeLaCloche($this->client->request('GET', '/en/notifications')),
        );
    }

    /** @return list<string> statuts enregistrés des notifications de Claire sur ce canal, dans l'ordre de création */
    private function statutsEnBase(string $canal): array
    {
        return $this->connexionSql()->fetchFirstColumn(
            'SELECT statut_notifie FROM notification WHERE id_destinataire = ? AND canal = ? ORDER BY id_notification',
            [$this->compte(self::CLAIRE)->getId(), $canal],
        );
    }

    /**
     * Texte de chaque notification de la cloche, dans l'ordre de création (la page les montre de la plus récente à
     * la plus ancienne), sans le badge « Nouveau » ni la date.
     *
     * @return list<string>
     */
    private function textesDeLaCloche(Crawler $page): array
    {
        $lignes = $page->filter('#notifications li[data-notification]')->each(static function (Crawler $li): array {
            $texte = $li->filter('span')->first()->text();
            $texte = preg_replace('/^(Nouveau|New)\s+/u', '', $texte) ?? $texte;
            $texte = trim(preg_replace('/\s*·\s*\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/u', '', $texte) ?? $texte);

            return [(int) $li->attr('data-notification'), $texte];
        });
        usort($lignes, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($lignes, 1);
    }
}
