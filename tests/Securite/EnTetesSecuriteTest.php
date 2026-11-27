<?php

namespace App\Tests\Securite;

use App\Enum\Role;
use App\Tests\Support\FonctionnelTestCase;
use App\Tests\Support\TicketsDeTestTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * En-têtes de sécurité (ENF-29, R1 §2, D-41) : posés par Symfony sur toutes les réponses de l'application.
 * HSTS est ajouté par Nginx en production (vérifié à la main, voir docs/exploitation.md).
 */
final class EnTetesSecuriteTest extends FonctionnelTestCase
{
    use TicketsDeTestTrait;

    public function testEnTetesSurUnePagePublique(): void
    {
        $page = $this->client->request('GET', '/fr/login');

        $this->assertEnTetesStricts();
        $this->assertScriptsAutorisesParLeJeton($page);
    }

    public function testEnTetesSurLesPagesConnecteesEtLesErreurs(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerSalle();
        $this->creerUtilisateur('user@latournelle.example', $motDePasse);
        $this->creerUtilisateur('tech@latournelle.example', $motDePasse, Role::Technicien);
        $ticket = $this->declarerTicket($this->compte('user@latournelle.example'));
        $this->seConnecter('tech@latournelle.example', $motDePasse);

        foreach (['/fr/tickets/file', '/fr/tickets/'.$ticket->getId(), '/fr/indicateurs', '/fr/notifications'] as $adresse) {
            $page = $this->client->request('GET', $adresse);
            self::assertResponseIsSuccessful($adresse);
            $this->assertEnTetesStricts();
            $this->assertScriptsAutorisesParLeJeton($page);
        }
    }

    public function testEnTetesSurLesPagesDErreur(): void
    {
        // Noyau SANS debug, comme en production : en mode debug, la barre de Symfony retire exprès la CSP
        // de ses pages d'exception pour pouvoir les afficher (WebProfilerBundle, développement seulement)
        static::ensureKernelShutdown();
        $this->client = static::createClient(['debug' => false], ['HTTPS' => 'on', 'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur('tech@latournelle.example', $motDePasse, Role::Technicien);
        $this->seConnecter('tech@latournelle.example', $motDePasse);

        $this->client->request('GET', '/fr/admin/comptes');
        self::assertResponseStatusCodeSame(403);
        $this->assertEnTetesStricts();
        $this->client->request('GET', '/fr/nexiste/pas');
        self::assertResponseStatusCodeSame(404);
        $this->assertEnTetesStricts();
    }

    public function testLeJetonChangeAChaqueRequete(): void
    {
        $jetons = [];
        for ($i = 0; $i < 3; ++$i) {
            $this->client->request('GET', '/fr/login');
            $jetons[] = $this->jeton();
        }

        self::assertCount(3, array_unique($jetons));
        foreach ($jetons as $jeton) {
            self::assertGreaterThanOrEqual(24, \strlen($jeton)); // 18 octets aléatoires, en base64
        }
    }

    public function testUnePhotoGardeSaPolitiqueSandbox(): void
    {
        $motDePasse = $this->motDePasseAleatoire();
        $this->creerSalle();
        $this->creerUtilisateur('user@latournelle.example', $motDePasse);
        $ticket = $this->declarerTicket($this->compte('user@latournelle.example'));
        $piece = $this->creerPiece($ticket);
        $this->seConnecter('user@latournelle.example', $motDePasse);

        $this->client->request('GET', sprintf('/fr/tickets/%d/pieces/%d', $ticket->getId(), $piece->getId()));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; sandbox");
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
    }

    public function testAucunStyleNiScriptEcritDansLesGabarits(): void
    {
        // La CSP interdit les attributs style="…" et onclick="…" : aucun gabarit de page ne doit en contenir
        // (les e-mails ne sont pas concernés : ils ne sont pas affichés par le navigateur sous notre CSP)
        $fautifs = [];
        $gabarits = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/templates'));
        foreach ($gabarits as $fichier) {
            if (!$fichier->isFile() || str_contains($fichier->getPathname(), '/emails/')) {
                continue;
            }
            $contenu = (string) file_get_contents($fichier->getPathname());
            if (preg_match('/\sstyle\s*=|\son[a-z]+\s*=\s*["\']|javascript:/i', $contenu)) {
                $fautifs[] = basename($fichier->getPathname());
            }
        }

        self::assertSame([], $fautifs);
    }

    private function assertEnTetesStricts(): void
    {
        $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');

        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]{24}'(;|$)/", $csp);
        self::assertStringContainsString("style-src 'self'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("base-uri 'none'", $csp);
        self::assertStringContainsString("form-action 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringNotContainsString('unsafe-inline', $csp);
        self::assertStringNotContainsString('unsafe-eval', $csp);
        self::assertStringNotContainsString('*', $csp);

        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
        self::assertStringContainsString('geolocation=()', (string) $this->client->getResponse()->headers->get('Permissions-Policy'));
        // HSTS est l'affaire de Nginx en production : Symfony ne le pose pas (il bloquerait « localhost » en dev)
        self::assertFalse($this->client->getResponse()->headers->has('Strict-Transport-Security'));
    }

    /** Chaque script écrit dans la page porte LE jeton de la réponse ; aucun script externe à un autre site. */
    private function assertScriptsAutorisesParLeJeton(Crawler $page): void
    {
        $jeton = $this->jeton();
        $enLigne = $page->filter('script:not([src])');
        self::assertGreaterThan(0, $enLigne->count());
        foreach ($enLigne as $script) {
            self::assertSame($jeton, $script->getAttribute('nonce'));
        }
        foreach ($page->filter('script[src]')->extract(['src']) as $source) {
            self::assertStringStartsWith('/', $source);
        }
    }

    private function jeton(): string
    {
        preg_match("/'nonce-([^']+)'/", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'), $trouve);

        return $trouve[1] ?? '';
    }
}
