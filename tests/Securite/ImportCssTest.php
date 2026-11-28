<?php

namespace App\Tests\Securite;

use App\Tests\Support\FonctionnelTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Les feuilles de style sont chargées par des balises <link>, jamais par un « import » JavaScript (D-50).
 *
 * Quand un module JavaScript importe un fichier CSS, AssetMapper associe cet import, dans la table d'import, à un
 * module vide « data:application/javascript, ». Notre CSP (script-src 'self' + jeton, D-41) bloque à juste titre ce
 * module : en production, le navigateur affichait une violation de CSP et le script de la page ne se chargeait pas.
 * Défaut trouvé sur la VM le 28/11/2026 : docs/recette/defauts-vm.md.
 */
final class ImportCssTest extends FonctionnelTestCase
{
    private const ASSETS = __DIR__.'/../../assets';

    /** Module vide qu'AssetMapper associe à un fichier CSS importé par le JavaScript de la page. */
    private const MODULE_VIDE = 'data:application/javascript,';

    public function testAucunModuleJavaScriptNImporteDeFeuilleDeStyle(): void
    {
        $modules = $this->modulesDuProjet();
        self::assertNotEmpty($modules);

        foreach ($modules as $module) {
            $code = (string) file_get_contents($module);
            // import 'x.css'; · import x from "x.css"; · import('x.css')
            self::assertDoesNotMatchRegularExpression(
                '/\bimport\b[^;]*?[\'"][^\'"]+\.css[\'"]/',
                $code,
                sprintf('%s importe une feuille de style : la charger par une balise <link> dans base.html.twig.', substr($module, \strlen(self::ASSETS) + 1)),
            );
        }
    }

    public function testLesPagesChargentLeursStylesParDesBalisesLink(): void
    {
        foreach ($this->pages() as $nom => $page) {
            $feuilles = $page->filter('link[rel="stylesheet"]')->extract(['href']);

            self::assertCount(2, $feuilles, $nom);
            self::assertMatchesRegularExpression('#^/assets/vendor/bootstrap/dist/css/bootstrap\.min-[\w-]+\.css$#', $feuilles[0], $nom.' : Bootstrap en premier');
            self::assertMatchesRegularExpression('#^/assets/styles/app-[\w-]+\.css$#', $feuilles[1], $nom.' : nos styles ensuite');
        }
    }

    public function testLaTableDImportNeContientAucunModuleBloqueParLaCsp(): void
    {
        foreach ($this->pages() as $nom => $page) {
            $modules = json_decode($page->filter('script[type="importmap"]')->text(), true, flags: \JSON_THROW_ON_ERROR)['imports'];

            // Le module vide n'apparaît que pour un CSS importé par le JavaScript de la page : il serait chargé, et bloqué
            self::assertNotContains(self::MODULE_VIDE, $modules, $nom.' : un fichier CSS est importé par un module JavaScript.');

            // Les autres adresses « data: » sont des chargeurs qu'aucun module n'importe (le CSS de Bootstrap reste dans
            // importmap.php pour être téléchargé par importmap:install) : on vérifie qu'ils ne sont jamais importés.
            foreach ($modules as $nomImport => $adresse) {
                if (str_starts_with($adresse, 'data:')) {
                    foreach ($this->modulesDuProjet() as $module) {
                        self::assertStringNotContainsString("'{$nomImport}'", (string) file_get_contents($module), $nom);
                        self::assertStringNotContainsString("\"{$nomImport}\"", (string) file_get_contents($module), $nom);
                    }
                }
            }

            // Et la CSP n'a jamais besoin d'autoriser « data: » pour les scripts
            $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
            self::assertMatchesRegularExpression('/script-src [^;]*/', $csp);
            preg_match('/script-src [^;]*/', $csp, $scriptSrc);
            self::assertStringNotContainsString('data:', $scriptSrc[0], $nom);
        }
    }

    /** @return iterable<string, Crawler> une page publique, puis une page connectée */
    private function pages(): iterable
    {
        yield 'connexion' => $this->client->request('GET', '/fr/login');

        $motDePasse = $this->motDePasseAleatoire();
        $this->creerUtilisateur('camille.durand@latournelle.example', $motDePasse);
        $this->seConnecter('camille.durand@latournelle.example', $motDePasse);

        yield 'déclaration' => $this->client->request('GET', '/fr/tickets/declarer');
    }

    /** @return list<string> les modules JavaScript du projet (hors bibliothèques téléchargées dans assets/vendor) */
    private function modulesDuProjet(): array
    {
        $modules = [];
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ASSETS, \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            $chemin = $fichier->getPathname();
            if (str_ends_with($chemin, '.js') && !str_starts_with($chemin, self::ASSETS.'/vendor/')) {
                $modules[] = $chemin;
            }
        }
        sort($modules);

        return $modules;
    }
}
