<?php

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Le manifeste d'une sauvegarde est LU, jamais exécuté (D-49).
 *
 * Une archive peut être fabriquée par n'importe qui avec la clé publique, qui n'est pas secrète. Si un script de
 * restauration lançait le manifeste comme un script shell (« . manifeste.txt »), une ligne comme
 * « tickets=$(commande) » serait exécutée en root pendant la restauration.
 */
final class ManifesteJamaisExecuteTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';
    private const NOM = 'tickettournelle-20261127-230000';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/tt-manifeste-'.bin2hex(random_bytes(6));
        mkdir($this->dossier.'/'.self::NOM.'/pieces', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testAucunScriptDeDeploiementNExecuteLeManifeste(): void
    {
        $scripts = glob(self::RACINE.'/deploy/*/*.sh') ?: [];
        self::assertNotEmpty($scripts);

        foreach ($scripts as $script) {
            foreach (file($script) ?: [] as $numero => $ligne) {
                self::assertDoesNotMatchRegularExpression(
                    '/^\s*(\.|source)\s+\S*manifeste/',
                    $ligne,
                    sprintf('%s, ligne %d : le manifeste doit être lu, pas exécuté.', basename($script), $numero + 1),
                );
            }
        }
    }

    public function testUnManifestePiegeEstRefuseSansRienExecuter(): void
    {
        $piege = $this->dossier.'/PIEGE';
        $reponse = $this->verifierArchive("tickets=\$(touch {$piege})\n");

        self::assertSame(1, $reponse->getExitCode());
        self::assertStringContainsString('ligne inattendue dans le manifeste', $reponse->getErrorOutput());
        self::assertFileDoesNotExist($piege, 'La commande cachée dans le manifeste a été exécutée.');
    }

    public function testUnManifesteNormalEstAccepte(): void
    {
        $reponse = $this->verifierArchive('');

        self::assertSame(0, $reponse->getExitCode(), $reponse->getErrorOutput());
        self::assertStringContainsString('Archive vérifiée', $reponse->getOutput());
    }

    /**
     * Fabrique une archive au format de sauvegarde.sh (plus une ligne ajoutée au manifeste) et la fait contrôler par
     * restaurer-depuis-flux.sh --verifier-seulement, qui ne demande pas root. Le flux n'est pas chiffré ici :
     * le déchiffrement par age a lieu avant le script.
     */
    private function verifierArchive(string $ligneEnPlus): Process
    {
        if (!is_executable('/usr/bin/tar') || 'tmpfs' !== trim((string) shell_exec('findmnt -n -o FSTYPE --target /dev/shm 2>/dev/null'))) {
            self::markTestSkipped('tar ou /dev/shm (tmpfs) absent sur ce poste.');
        }

        $sauvegarde = $this->dossier.'/'.self::NOM;
        file_put_contents($sauvegarde.'/base.sql', "-- copie d'essai\n");
        $piece = str_repeat('a', 64).'.jpg';
        file_put_contents($sauvegarde.'/pieces/'.$piece, random_bytes(500));
        file_put_contents($sauvegarde.'/empreintes.sha256', sprintf(
            "%s  ./base.sql\n%s  ./pieces/%s\n",
            hash_file('sha256', $sauvegarde.'/base.sql'),
            hash_file('sha256', $sauvegarde.'/pieces/'.$piece),
            $piece,
        ));
        file_put_contents($sauvegarde.'/manifeste.txt', "date=20261127-230000\nbase=tickettournelle\ntickets=3\nutilisateurs=4\npieces_jointes=1\njournal_audit=10\n".$ligneEnPlus);

        $archive = $this->dossier.'/archive.tar';
        (new Process(['tar', '-C', $this->dossier, '-cf', $archive, self::NOM]))->mustRun();

        $verification = new Process([self::RACINE.'/deploy/prod/restaurer-depuis-flux.sh', '--verifier-seulement']);
        $verification->setInput(fopen($archive, 'r'));
        $verification->run();

        return $verification;
    }
}
