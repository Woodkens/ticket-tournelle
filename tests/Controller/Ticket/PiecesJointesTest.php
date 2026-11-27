<?php

namespace App\Tests\Controller\Ticket;

use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Tests\Support\FichiersDeTestTrait;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pièces jointes (US11, ENF-30, R1 §3.4, D-37) : seules de vraies images JPG ou PNG de 5 Mo au plus sont
 * acceptées, ré-encodées, rangées hors de public/ sous un nom aléatoire, et affichées seulement à qui peut
 * voir le ticket. Chaque refus est journalisé (ENF-14).
 */
final class PiecesJointesTest extends FonctionnelTestCase
{
    use FichiersDeTestTrait;
    use TicketsDeTestTrait;

    private const USER = 'claire.martin@latournelle.example';
    private const AUTRE = 'thomas.bernard@latournelle.example';
    private const TECH = 'nadia.petit@latournelle.example';

    private string $motDePasse;
    private int $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerSalle();
        $this->motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur(self::USER, $this->motDePasse, nom: 'Martin', prenom: 'Claire');
        $this->creerUtilisateur(self::AUTRE, $this->motDePasse, nom: 'Bernard', prenom: 'Thomas');
        $this->creerUtilisateur(self::TECH, $this->motDePasse, Role::Technicien, nom: 'Petit', prenom: 'Nadia');
        $this->ticket = (int) $this->declarerTicket($this->compte(self::USER))->getId();
    }

    protected function tearDown(): void
    {
        $this->effacerFichiersTemporaires();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- Refus

    /** @return iterable<string, array{0: callable(self): string, 1: string, 2: string, 3: string}> */
    public static function fichiersRefuses(): iterable
    {
        yield 'script PHP' => [static fn (): string => "<?php system(\$_GET['c']); ?>", 'shell.php', 'application/x-php', 'extension'];
        yield 'script PHP renommé en .jpg' => [static fn (): string => "<?php system(\$_GET['c']); ?>", 'photo.jpg', 'image/jpeg', 'type'];
        yield 'programme Windows' => [static fn (): string => "MZ\x90\0\x03\0\0\0\x04\0\0\0\xFF\xFF".str_repeat("\0", 200), 'setup.exe', 'application/octet-stream', 'extension'];
        yield 'programme renommé en .png' => [static fn (): string => "MZ\x90\0\x03\0\0\0\x04\0\0\0\xFF\xFF".str_repeat("\0", 200), 'image.png', 'image/png', 'type'];
        yield 'image SVG' => [static fn (): string => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="10"/></svg>', 'dessin.svg', 'image/svg+xml', 'extension'];
        yield 'image SVG renommée en .png' => [static fn (): string => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="10"/></svg>', 'dessin.png', 'image/png', 'type'];
        yield 'fichier de 6 Mo' => [static fn (self $test): string => $test->jpeg().str_repeat("\0", 6 * 1024 * 1024), 'grande.jpg', 'image/jpeg', 'size'];
        yield 'JPEG annoncé en .png' => [static fn (self $test): string => $test->jpeg(), 'photo.png', 'image/png', 'mismatch'];
        yield 'GIF' => [static fn (): string => "GIF89a\x01\0\x01\0\x80\0\0\0\0\0\xFF\xFF\xFF!\xF9\x04\x01\0\0\0\0,\0\0\0\0\x01\0\x01\0\0\x02\x02D\x01\0;", 'anim.jpg', 'image/jpeg', 'type'];
        yield 'fichier vide' => [static fn (): string => '', 'vide.jpg', 'image/jpeg', 'size'];
    }

    /** @param callable(self): string $contenu */
    #[DataProvider('fichiersRefuses')]
    public function testFichierRefuseEtJournalise(callable $contenu, string $nom, string $typeAnnonce, string $motif): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->envoyerSurLeTicket($this->envoi($contenu($this), $nom, $typeAnnonce));

        // Refusé, avec un message clair, et rien n'est enregistré : ni en base, ni sur le disque
        self::assertResponseRedirects('/fr/tickets/'.$this->ticket);
        $page = $this->client->followRedirect();
        self::assertCount(1, $page->filter('.alert-danger'));
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe'));
        self::assertSame([], glob(\dirname(__DIR__, 3).'/var/test-uploads/*') ?: []);

        // ENF-14 : refus journalisé, avec le compte, le ticket et le motif (jamais le contenu du fichier)
        $refus = array_values(array_filter($this->journal(), static fn (array $l): bool => 'UPLOAD_REJECTED' === $l['action']));
        self::assertCount(1, $refus);
        self::assertEquals($this->compte(self::USER)->getId(), $refus[0]['id_acteur']);
        self::assertSame('ticket', $refus[0]['cible_type']);
        self::assertEquals($this->ticket, $refus[0]['cible_id']);
        self::assertStringStartsWith($motif, (string) $refus[0]['detail']);
        self::assertStringNotContainsString('system(', (string) $refus[0]['detail']);
        self::assertNotNull($page);
    }

    public function testImageTropGrandeEnPixels(): void
    {
        // PNG de 6 000 x 5 000 = 30 millions de pixels, mais quelques Ko seulement : refusé AVANT d'être décodé
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $this->envoyerSurLeTicket($this->envoi($this->png(6000, 5000), 'piege.png', 'image/png'));

        $refus = array_values(array_filter($this->journal(), static fn (array $l): bool => 'UPLOAD_REJECTED' === $l['action']));
        self::assertStringStartsWith('dimensions', (string) $refus[0]['detail']);
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe'));
    }

    public function testPasPlusDeCinqPhotosParTicket(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        for ($i = 1; $i <= 5; ++$i) {
            $this->envoyerSurLeTicket($this->envoi($this->jpeg(), "photo$i.jpg"));
        }
        self::assertSame(5, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe'));

        // Le formulaire disparaît, et un envoi écrit à la main est refusé
        $page = $this->client->request('GET', '/fr/tickets/'.$this->ticket);
        self::assertCount(0, $page->filter('#formulaire-photo'));
        $this->client->request('POST', '/fr/tickets/'.$this->ticket.'/joindre', ['_csrf_token' => $this->jetonCsrf('ticket-'.$this->ticket)], ['photo' => $this->envoi($this->jpeg(), 'photo6.jpg')]);
        self::assertSame(5, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe'));
    }

    // ---------------------------------------------------------------- Acceptation et ré-encodage

    public function testPhotoAccepteeReencodeeEtRangeeHorsDePublic(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $this->envoyerSurLeTicket($this->envoi($this->jpegAvecExif('REPERE-EXIF'), 'Photo de ma salle.JPG'));
        self::assertResponseRedirects('/fr/tickets/'.$this->ticket);

        $piece = $this->connexionSql()->fetchAssociative('SELECT * FROM piece_jointe');
        self::assertIsArray($piece);

        // Nom aléatoire, nom d'origine gardé pour l'affichage seulement
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}\.jpg$/', $piece['chemin']);
        self::assertSame('Photo de ma salle.JPG', $piece['nom_fichier']);
        self::assertSame('image/jpeg', $piece['type_mime']);

        // Hors de public/, sans droit d'exécution, empreinte exacte
        $fichier = \dirname(__DIR__, 3).'/var/test-uploads/'.$piece['chemin'];
        self::assertFileExists($fichier);
        self::assertFileDoesNotExist(\dirname(__DIR__, 3).'/public/'.$piece['chemin']);
        self::assertSame(0640, fileperms($fichier) & 0777);
        self::assertSame(hash_file('sha256', $fichier), $piece['empreinte']);
        self::assertSame(filesize($fichier), (int) $piece['taille']);

        // Ré-encodée : l'EXIF (fausse position GPS et repère) a disparu, mais c'est toujours une image JPEG
        $contenu = (string) file_get_contents($fichier);
        self::assertStringNotContainsString('REPERE-EXIF', $contenu);
        self::assertStringNotContainsString('GPSLatitude', $contenu);
        self::assertSame('image/jpeg', getimagesize($fichier)['mime'] ?? null);

        self::assertContains('ATTACHMENT_ADDED', $this->actionsDuJournal());
    }

    public function testFichierPolyglotteNeutralise(): void
    {
        // Une vraie image JPEG avec un script PHP ajouté à la fin : elle passe les contrôles (c'est une image)…
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $this->envoyerSurLeTicket($this->envoi($this->jpeg()."\n<?php system(\$_GET['c']); ?>", 'polyglotte.jpg'));

        // … mais seuls les pixels sont réécrits : le script n'est plus dans le fichier enregistré
        $chemin = (string) $this->connexionSql()->fetchOne('SELECT chemin FROM piece_jointe');
        $contenu = (string) file_get_contents(\dirname(__DIR__, 3).'/var/test-uploads/'.$chemin);
        self::assertStringNotContainsString('<?php', $contenu);
        self::assertStringNotContainsString('system(', $contenu);
    }

    public function testGrandePhotoReduiteEtPngConserve(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $this->envoyerSurLeTicket($this->envoi($this->jpeg(4000, 3000), 'grande.jpg'));
        $this->envoyerSurLeTicket($this->envoi($this->png(), 'capture.png', 'image/png'));

        $pieces = $this->connexionSql()->fetchAllAssociative('SELECT chemin, type_mime FROM piece_jointe ORDER BY id_piece');
        [$largeur, $hauteur] = getimagesize(\dirname(__DIR__, 3).'/var/test-uploads/'.$pieces[0]['chemin']);
        self::assertSame([2560, 1920], [$largeur, $hauteur]);
        self::assertSame('image/png', $pieces[1]['type_mime']);
        self::assertStringEndsWith('.png', $pieces[1]['chemin']);
    }

    public function testPhotoJointeALaDeclaration(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        $formulaire = $page->filter('form[name="ticket"]')->form([
            'ticket[titre]' => 'Écran fissuré',
            'ticket[description]' => 'Voir la photo.',
            'ticket[salle]' => (string) $this->connexionSql()->fetchOne('SELECT id_salle FROM salle'),
            'ticket[categorie]' => (string) $this->categorie()->getId(),
            'ticket[impact]' => 'personne',
            'ticket[urgence]' => 'genant',
        ]);
        $formulaire['photo']->upload($this->envoi($this->jpeg(), 'ecran.jpg')->getPathname());
        $this->client->submit($formulaire);
        $id = (int) $this->connexionSql()->fetchOne('SELECT MAX(id_ticket) FROM ticket');
        self::assertResponseRedirects('/fr/tickets/'.$id);
        self::assertSame(1, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe WHERE id_ticket = ?', [$id]));

        // Un fichier refusé à la déclaration : aucun ticket créé, la page revient avec l'erreur
        $avant = (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM ticket');
        $page = $this->client->request('GET', '/fr/tickets/declarer');
        $valeurs = $formulaire->getValues();
        unset($valeurs['photo'], $valeurs['ticket[_token]']);
        $formulaire = $page->filter('form[name="ticket"]')->form($valeurs);
        $formulaire['photo']->upload($this->envoi('<?php echo 1;', 'shell.php', 'application/x-php')->getPathname());
        $page = $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('.jpg, .jpeg et .png', $page->filter('.invalid-feedback')->text());
        self::assertSame($avant, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM ticket'));
        self::assertContains('UPLOAD_REJECTED', $this->actionsDuJournal());
    }

    // ---------------------------------------------------------------- Affichage protégé (IDOR)

    public function testAffichageReserveAQuiPeutVoirLeTicket(): void
    {
        $this->changerDeCompte(self::USER, $this->motDePasse);
        $this->envoyerSurLeTicket($this->envoi($this->jpeg(), 'photo.jpg'));
        $piece = (int) $this->connexionSql()->fetchOne('SELECT id_piece FROM piece_jointe');
        $adresse = sprintf('/fr/tickets/%d/pieces/%d', $this->ticket, $piece);

        // Le déclarant la voit, servie par le contrôleur avec des en-têtes stricts
        $page = $this->client->request('GET', '/fr/tickets/'.$this->ticket);
        self::assertCount(1, $page->filter(sprintf('#photos img[src="%s"]', $adresse)));
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; sandbox");
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        // Le technicien aussi
        $this->changerDeCompte(self::TECH, $this->motDePasse);
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        // Un autre utilisateur : 403 journalisé, avec le ticket visé
        $this->changerDeCompte(self::AUTRE, $this->motDePasse);
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(403);
        $refus = array_values(array_filter($this->journal(), static fn (array $l): bool => 'ACCESS_DENIED' === $l['action']));
        self::assertSame('app_ticket_piece', $refus[0]['detail']);

        // La pièce d'un ticket présentée sous le numéro d'un AUTRE ticket (le sien) : introuvable
        $sonTicket = (int) $this->declarerTicket($this->compte(self::AUTRE))->getId();
        $this->client->request('GET', sprintf('/fr/tickets/%d/pieces/%d', $sonTicket, $piece));
        self::assertResponseStatusCodeSame(404);

        // Aucun moyen d'atteindre le fichier par une adresse directe
        $chemin = (string) $this->connexionSql()->fetchOne('SELECT chemin FROM piece_jointe');
        foreach (['/uploads/'.$chemin, '/'.$chemin, '/var/test-uploads/'.$chemin] as $direct) {
            $this->client->request('GET', $direct);
            self::assertResponseStatusCodeSame(404, $direct);
        }
    }

    public function testPlusDAjoutSurUnTicketTermine(): void
    {
        $clos = $this->ticketAuStatut(StatutTicket::Cloture, $this->compte(self::USER), $this->compte(self::TECH));

        $this->changerDeCompte(self::USER, $this->motDePasse);
        $page = $this->client->request('GET', '/fr/tickets/'.$clos->getId());
        self::assertCount(0, $page->filter('#formulaire-photo'));

        $this->client->request('POST', '/fr/tickets/'.$clos->getId().'/joindre', ['_csrf_token' => $this->jetonCsrf('ticket-'.$clos->getId())], ['photo' => $this->envoi($this->jpeg(), 'photo.jpg')]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM piece_jointe'));
    }

    /** Envoie un fichier par le vrai formulaire de la page de détail (jeton CSRF compris). */
    private function envoyerSurLeTicket(\Symfony\Component\HttpFoundation\File\UploadedFile $fichier): \Symfony\Component\DomCrawler\Crawler
    {
        $page = $this->client->request('GET', '/fr/tickets/'.$this->ticket);
        $formulaire = $page->filter('#formulaire-photo')->form();

        // Le type annoncé par le « navigateur » est celui du test (il peut mentir : le serveur ne le croit pas)
        return $this->client->request('POST', $formulaire->getUri(), $formulaire->getPhpValues(), ['photo' => $fichier]);
    }
}
