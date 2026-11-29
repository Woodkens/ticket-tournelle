<?php

namespace App\Tests\I18n;

use App\Enum\ActionAudit;
use App\Enum\EvenementNotification;
use App\Enum\Impact;
use App\Enum\Priorite;
use App\Enum\Role;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\PieceJointe\RefusPieceJointe;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Bilinguisme (C2, ENF-27, D-40) : ce test échoue s'il manque une traduction en français ou en anglais.
 *
 *  1. les fichiers fr et en de chaque domaine ont exactement les mêmes clés ;
 *  2. chaque clé écrite en toutes lettres dans le code ou les gabarits existe dans les deux langues ;
 *  3. chaque clé construite à partir d'une liste fixe (statuts, priorités, rôles…) existe dans les deux langues ;
 *  4. une page affichée en anglais ne contient aucun texte français de l'application ;
 *  5. une clé est soit dans messages.*.yaml, soit dans messages+intl-icu.*.yaml (pluriels ICU, D-53), jamais dans les
 *     deux : sinon on ne saurait pas laquelle Symfony affiche.
 */
final class TraductionsTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    private const DOMAINES = ['messages', 'validators', 'security'];

    public function testLesDeuxLanguesOntLesMemesCles(): void
    {
        foreach (self::DOMAINES as $domaine) {
            $fr = $this->catalogue($domaine, 'fr');
            $en = $this->catalogue($domaine, 'en');

            self::assertSame([], array_keys(array_diff_key($fr, $en)), "Clés de $domaine.fr.yaml absentes en anglais.");
            self::assertSame([], array_keys(array_diff_key($en, $fr)), "Clés de $domaine.en.yaml absentes en français.");
            foreach ($en as $cle => $texte) {
                self::assertNotSame('', trim($texte), "Traduction vide : $domaine.$cle");
            }
        }
    }

    public function testAucuneCleALaFoisDansLesDeuxFormats(): void
    {
        $verifies = 0;
        foreach (self::DOMAINES as $domaine) {
            foreach (['fr', 'en'] as $langue) {
                $icu = $this->fichier("$domaine+intl-icu.$langue.yaml");
                if ([] === $icu) {
                    continue;
                }
                $verifies++;
                $enDouble = array_keys(array_intersect_key($this->fichier("$domaine.$langue.yaml"), $icu));
                self::assertSame([], $enDouble, "Clés présentes à la fois dans $domaine.$langue.yaml et dans $domaine+intl-icu.$langue.yaml.");
            }
        }
        self::assertGreaterThan(0, $verifies, 'Aucun fichier ICU trouvé : le test ne vérifie rien.');
    }

    public function testChaqueCleEcriteDansLeCodeExiste(): void
    {
        $premiersMots = [];
        foreach (self::DOMAINES as $domaine) {
            foreach (array_keys($this->catalogue($domaine, 'fr')) as $cle) {
                $premiersMots[strtok($cle, '.')] = true;
            }
        }

        $manquantes = [];
        $fichiers = (new Finder())->files()->in([\dirname(__DIR__, 2).'/src', \dirname(__DIR__, 2).'/templates'])->name(['*.php', '*.twig']);
        foreach ($fichiers as $fichier) {
            preg_match_all("/'([a-z_0-9]+(?:\.[a-zA-Z_0-9]+)+)'/", $fichier->getContents(), $trouvees);
            foreach (array_unique($trouvees[1]) as $cle) {
                // Seulement ce qui ressemble à nos clés (même premier mot) ; « s.nom » ou « c.id » sont des alias SQL
                if (isset($premiersMots[strtok($cle, '.')]) && !$this->existe($cle)) {
                    $manquantes[] = $fichier->getRelativePathname().' : '.$cle;
                }
            }
        }

        self::assertSame([], $manquantes, 'Clés de traduction utilisées dans le code mais absentes en fr ou en en.');
    }

    public function testLesClesConstruitesExistent(): void
    {
        $cles = [];
        foreach (StatutTicket::cases() as $s) {
            $cles[] = 'ticket.status.'.$s->value;
        }
        foreach (Priorite::cases() as $p) {
            array_push($cles, 'ticket.priority.'.$p->value, 'ticket.target.'.$p->delaiCible(), 'indicators.target.'.$p->value);
        }
        foreach (Impact::cases() as $i) {
            $cles[] = 'ticket.impact.'.$i->value;
        }
        foreach (Urgence::cases() as $u) {
            $cles[] = 'ticket.urgency.'.$u->value;
        }
        foreach (Role::cases() as $r) {
            $cles[] = 'role.'.$r->value;
        }
        foreach (EvenementNotification::cases() as $e) {
            array_push($cles, 'notification.event.'.$e->value, 'email.ticket.'.$e->value.'.subject', 'email.ticket.'.$e->value.'.intro');
        }
        foreach ((new \ReflectionClass(RefusPieceJointe::class))->getConstants() as $motif) {
            $cles[] = 'attachment.error.'.$motif;
        }
        foreach (['activation', 'reset'] as $lien) {
            foreach (['subject', 'intro', 'button', 'ignore'] as $partie) {
                $cles[] = "email.$lien.$partie";
            }
        }
        foreach (['403', '404', '500'] as $code) {
            array_push($cles, "error.$code.title", "error.$code.text");
        }
        foreach (['tous', 'en_cours', 'a_confirmer', 'clotures'] as $filtre) {
            $cles[] = 'ticket.mine.filter.'.$filtre;
        }
        foreach (['non_assignes', 'en_cours', 'en_attente', 'critiques'] as $compteur) {
            $cles[] = 'ticket.queue.counter.'.$compteur;
        }
        foreach (['fr', 'en'] as $langue) {
            $cles[] = 'nav.locale.'.$langue;
        }

        $manquantes = array_values(array_filter($cles, fn (string $cle): bool => !$this->existe($cle)));
        self::assertSame([], $manquantes);
        // Toutes les actions du journal sont des codes, pas des textes à traduire : ils restent identiques partout
        self::assertNotEmpty(ActionAudit::cases());
    }

    public function testAucunTexteFrancaisSurLesPagesAnglaises(): void
    {
        $francais = $this->textesFrancaisPropres();
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerSalle('Building A', 'A101');
        $this->creerUtilisateur('user@latournelle.example', $motDePasse);
        $this->creerUtilisateur('tech@latournelle.example', $motDePasse, Role::Technicien);
        $this->creerUtilisateur('direction@latournelle.example', $motDePasse, Role::Direction);
        $ticket = $this->ticketAuStatut(StatutTicket::EnCours, $this->compte('user@latournelle.example'), $this->compte('tech@latournelle.example'));
        $this->creerPiece($ticket);

        $pages = [
            null => ['/en/login', '/en/mot-de-passe-oublie', '/en/compte/mot-de-passe/'.str_repeat('A', 43)],
            'user@latournelle.example' => ['/en/tickets', '/en/tickets/declarer', '/en/tickets/'.$ticket->getId(), '/en/notifications'],
            'tech@latournelle.example' => ['/en/tickets/file', '/en/tickets/'.$ticket->getId(), '/en/indicateurs'],
            'direction@latournelle.example' => ['/en/indicateurs'],
        ];

        $trouves = [];
        foreach ($pages as $compte => $adresses) {
            $this->client->getCookieJar()->clear();
            if ('' !== (string) $compte) {
                $this->seConnecter((string) $compte, $motDePasse, 'en');
            }
            foreach ($adresses as $adresse) {
                $page = $this->client->request('GET', $adresse);
                $texte = $page->filter('body')->text();
                foreach ($francais as $morceau) {
                    if (str_contains($texte, $morceau)) {
                        $trouves[] = "$adresse : « $morceau »";
                    }
                }
            }
        }

        // Pages d'administration, avec la double authentification
        $motDePasseAdmin = $this->motDePasseAleatoire();
        [, $secret] = $this->creerAdminEnrole('alice.admin+admin@latournelle.example', $motDePasseAdmin);
        $this->client->getCookieJar()->clear();
        $this->seConnecterEnAdmin('alice.admin+admin@latournelle.example', $motDePasseAdmin, $secret);
        $salle = (int) $this->connexionSql()->fetchOne('SELECT id_salle FROM salle LIMIT 1');
        foreach (['/en/admin/comptes', '/en/admin/comptes/creer', '/en/admin/comptes/import', '/en/admin/referentiels', '/en/admin/referentiels/salles/'.$salle, '/en/admin/journal'] as $adresse) {
            $texte = $this->client->request('GET', $adresse)->filter('body')->text();
            foreach ($francais as $morceau) {
                if (str_contains($texte, $morceau)) {
                    $trouves[] = "$adresse : « $morceau »";
                }
            }
        }

        self::assertSame([], $trouves, 'Texte français trouvé sur une page anglaise.');
    }

    /**
     * Les textes français de l'application qui n'existent pas tels quels en anglais, découpés autour des
     * paramètres (%nom%). On ne garde que les morceaux de plusieurs mots et d'au moins 12 caractères : un mot seul
     * (« Notifications », « Description ») peut s'écrire pareil dans les deux langues.
     *
     * @return list<string>
     */
    private function textesFrancaisPropres(): array
    {
        $morceaux = [];
        foreach (self::DOMAINES as $domaine) {
            $en = $this->catalogue($domaine, 'en');
            foreach ($this->catalogue($domaine, 'fr') as $cle => $texte) {
                if (($en[$cle] ?? null) === $texte || 'footer.text' === $cle) {
                    continue; // identique dans les deux langues (nom propre, mot commun)
                }
                // On coupe aussi autour de la syntaxe ICU ({n, plural, one {…} other {…}}, « # ») pour ne garder que le texte
                foreach (preg_split('/%[a-z_]+%|\{\{[^}]*\}\}|[{}#]/', $texte) ?: [] as $morceau) {
                    $morceau = trim($morceau, " \t\n.,:;«»()\"'");
                    if (mb_strlen($morceau) >= 12 && str_contains($morceau, ' ') && !str_contains($morceau, 'plural,')) {
                        $morceaux[] = $morceau;
                    }
                }
            }
        }

        return array_values(array_unique($morceaux));
    }

    /** La clé existe-t-elle dans les deux langues (dans un des domaines), ou est-ce le début d'une clé existante ? */
    private function existe(string $cle): bool
    {
        foreach (self::DOMAINES as $domaine) {
            $fr = $this->catalogue($domaine, 'fr');
            $en = $this->catalogue($domaine, 'en');
            if (isset($fr[$cle], $en[$cle])) {
                return true;
            }
            // Début de clé, complété dans un gabarit (ex. 'email.activation' ~ '.subject')
            foreach (array_keys($fr) as $complete) {
                if (str_starts_with($complete, $cle.'.') && isset($en[$complete])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Toutes les traductions d'un domaine dans une langue : le fichier classique et, s'il existe, le fichier ICU
     * des pluriels (domaine+intl-icu), que Symfony réunit dans le même domaine.
     *
     * @return array<string, string> clé « a.b.c » => texte
     */
    private function catalogue(string $domaine, string $langue): array
    {
        static $cache = [];

        return $cache[$domaine.$langue] ??= $this->fichier("$domaine.$langue.yaml") + $this->fichier("$domaine+intl-icu.$langue.yaml");
    }

    /** @return array<string, string> clé « a.b.c » => texte ; tableau vide si le fichier n'existe pas */
    private function fichier(string $nom): array
    {
        $chemin = \dirname(__DIR__, 2).'/translations/'.$nom;

        return is_file($chemin) ? self::aplatir(Yaml::parseFile($chemin) ?? []) : [];
    }

    /** @return array<string, string> */
    private static function aplatir(array $arbre, string $prefixe = ''): array
    {
        $resultat = [];
        foreach ($arbre as $cle => $valeur) {
            $complete = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            $resultat += \is_array($valeur) ? self::aplatir($valeur, $complete) : [$complete => (string) $valeur];
        }

        return $resultat;
    }
}
