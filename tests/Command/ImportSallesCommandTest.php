<?php

namespace App\Tests\Command;

use App\Tests\Support\BaseDeTestTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Import des salles et des équipements depuis un fichier CSV (H10, D-31).
 */
final class ImportSallesCommandTest extends KernelTestCase
{
    use BaseDeTestTrait;

    private CommandTester $commande;
    /** @var list<string> */
    private array $fichiers = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->viderLaBase();
        $this->commande = new CommandTester((new Application(self::$kernel))->find('app:import-salles'));
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->fichiers, 'is_file'));
        parent::tearDown();
    }

    public function testImportDuFichierDExemple(): void
    {
        $exemple = \dirname(__DIR__, 2).'/docs/exemples/import-salles-exemple.csv';

        self::assertSame(0, $this->commande->execute(['fichier' => $exemple]));

        self::assertSame(7, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM salle'));
        self::assertSame(7, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM equipement'));
        // Deux équipements dans la même salle, accents conservés
        self::assertSame(2, (int) $this->connexionSql()->fetchOne("SELECT COUNT(*) FROM equipement e JOIN salle s ON s.id_salle = e.id_salle WHERE s.nom = 'A101'"));
        self::assertSame('Bâtiment B', $this->connexionSql()->fetchOne("SELECT batiment FROM salle WHERE nom = 'B201'"));
        self::assertSame('ROOMS_IMPORTED', $this->journal()[0]['action']);

        // Relancer la commande ne crée aucun doublon
        self::assertSame(0, $this->commande->execute(['fichier' => $exemple]));
        self::assertStringContainsString('0 salle(s) et 0 équipement(s)', $this->commande->getDisplay());
        self::assertSame(7, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM salle'));
    }

    public function testUneLigneInvalideEtRienNEstEcrit(): void
    {
        $fichier = $this->fichier("batiment;salle\nBâtiment A;A101\n;A102\nBâtiment A;".str_repeat('x', 51)."\n");

        self::assertSame(1, $this->commande->execute(['fichier' => $fichier]));

        $affichage = (string) preg_replace('/\s+/', ' ', $this->commande->getDisplay());
        self::assertStringContainsString('Ligne 3 : bâtiment manquant', $affichage);
        self::assertStringContainsString('Ligne 4 : salle manquante ou trop longue', $affichage);
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM salle'));
    }

    public function testEnTeteIncorrectOuFichierAbsent(): void
    {
        self::assertSame(1, $this->commande->execute(['fichier' => $this->fichier("nom;etage\nA101;1\n")]));
        self::assertSame(1, $this->commande->execute(['fichier' => '/chemin/qui/n-existe/pas.csv']));
        self::assertSame(0, (int) $this->connexionSql()->fetchOne('SELECT COUNT(*) FROM salle'));
    }

    private function fichier(string $contenu): string
    {
        $chemin = sys_get_temp_dir().'/tt-salles-'.bin2hex(random_bytes(6)).'.csv';
        file_put_contents($chemin, $contenu);
        $this->fichiers[] = $chemin;

        return $chemin;
    }
}
