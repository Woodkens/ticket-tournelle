<?php

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Le test de restauration ne laisse jamais la copie en clair de l'archive sur le disque (D-49, ENF-19).
 *
 * restauration.sh demande root et une vraie base : on lance ici une COPIE du script, dont seul le dossier
 * d'extraction change (dossier temporaire du test). Les commandes « id » et « mariadb » sont remplacées par deux
 * petites commandes d'essai, en tête du PATH : le script se croit root et parle à une fausse base.
 */
final class RestaurationSansCopieEnClairTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';
    private const NOM = 'tickettournelle-20261127-230000';

    private string $dossier;

    protected function setUp(): void
    {
        foreach (['age', 'age-keygen', 'tar', 'sha256sum'] as $commande) {
            if ('' === trim((string) shell_exec('command -v '.$commande))) {
                self::markTestSkipped($commande.' absent sur ce poste.');
            }
        }

        $this->dossier = sys_get_temp_dir().'/tt-restauration-'.bin2hex(random_bytes(6));
        mkdir($this->dossier.'/bin', 0700, true);
        mkdir($this->dossier.'/extraction', 0700);
        file_put_contents($this->dossier.'/bin/id', "#!/bin/sh\nif [ \"\$1\" = \"-u\" ]; then echo 0; else exec /usr/bin/id \"\$@\"; fi\n");
        file_put_contents($this->dossier.'/bin/mariadb', "#!/bin/sh\necho 0\n");
        chmod($this->dossier.'/bin/id', 0700);
        chmod($this->dossier.'/bin/mariadb', 0700);

        $script = (string) file_get_contents(self::RACINE.'/deploy/commun/restauration.sh');
        $copie = preg_replace('/^RACINE_EXTRACTION=.*$/m', 'RACINE_EXTRACTION='.$this->dossier.'/extraction', $script, 1, $remplacements);
        self::assertSame(1, $remplacements, 'restauration.sh doit définir RACINE_EXTRACTION sur une ligne.');
        file_put_contents($this->dossier.'/restauration.sh', $copie);
        chmod($this->dossier.'/restauration.sh', 0700);

        (new Process(['age-keygen', '-o', $this->dossier.'/cle.txt']))->mustRun();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    /** @return iterable<string, array{string, bool, bool}> manifeste en plus, clé correcte, DROP rappelé */
    public static function situations(): iterable
    {
        yield 'restauration complète' => ['', true, true];
        yield 'manifeste piégé (arrêt avant la base)' => ["tickets=\$(touch PIEGE)\n", true, false];
        yield 'mauvaise clé (arrêt au déchiffrement)' => ['', false, false];
    }

    #[DataProvider('situations')]
    public function testLaCopieEnClairEstToujoursEffacee(string $ligneEnPlus, bool $bonneCle, bool $dropRappele): void
    {
        $archive = $this->archiveChiffree($ligneEnPlus);
        $cle = $this->dossier.'/cle.txt';
        if (!$bonneCle) {
            $cle = $this->dossier.'/autre-cle.txt';
            (new Process(['age-keygen', '-o', $cle]))->mustRun();
        }

        $sortie = $this->restaurer($archive, $cle);

        self::assertSame([], $this->restesEnClair(), 'Une copie en clair est restée sur le disque.');
        self::assertStringContainsString("Copie en clair de l'archive effacée", $sortie);
        self::assertSame($dropRappele, str_contains($sortie, 'DROP DATABASE IF EXISTS'));
    }

    public function testLesRestesDUnTestCoupeBrutalementSontEffaces(): void
    {
        mkdir($this->dossier.'/extraction/tickettournelle-restauration/vieux', 0700, true);
        mkdir($this->dossier.'/extraction/tickettournelle-restauration.AbC123', 0700);

        $sortie = $this->restaurer($this->archiveChiffree(''), $this->dossier.'/cle.txt');

        self::assertSame([], $this->restesEnClair());
        self::assertSame(2, substr_count($sortie, 'laissée par un test précédent, effacée'));
    }

    private function restaurer(string $archive, string $cle): string
    {
        $restauration = new Process(
            [$this->dossier.'/restauration.sh', $archive, $cle],
            $this->dossier,
            ['PATH' => $this->dossier.'/bin:'.getenv('PATH')],
        );
        $restauration->run();

        return $restauration->getOutput().$restauration->getErrorOutput();
    }

    /** Archive au format de sauvegarde.sh, chiffrée avec la clé publique d'essai, et son empreinte. */
    private function archiveChiffree(string $ligneEnPlus): string
    {
        $sauvegarde = $this->dossier.'/travail/'.self::NOM;
        (new Filesystem())->remove($this->dossier.'/travail');
        mkdir($sauvegarde.'/pieces', 0700, true);
        file_put_contents($sauvegarde.'/base.sql', "-- copie d'essai\n");
        file_put_contents($sauvegarde.'/empreintes.sha256', hash_file('sha256', $sauvegarde.'/base.sql')."  ./base.sql\n");
        file_put_contents($sauvegarde.'/manifeste.txt', "date=20261127-230000\nbase=tickettournelle\ntickets=0\nutilisateurs=0\npieces_jointes=0\njournal_audit=0\n".$ligneEnPlus);

        $publique = trim((new Process(['age-keygen', '-y', $this->dossier.'/cle.txt']))->mustRun()->getOutput());
        $archive = $this->dossier.'/'.self::NOM.'.tar.age';
        Process::fromShellCommandline('tar -C "$TRAVAIL" -cf - "$NOM" | age -r "$PUBLIQUE" -o "$ARCHIVE"')
            ->mustRun(null, ['TRAVAIL' => $this->dossier.'/travail', 'NOM' => self::NOM, 'PUBLIQUE' => $publique, 'ARCHIVE' => $archive]);
        file_put_contents($archive.'.sha256', hash_file('sha256', $archive).'  '.basename($archive)."\n");

        return $archive;
    }

    /** @return list<string> */
    private function restesEnClair(): array
    {
        return array_values(array_diff(scandir($this->dossier.'/extraction') ?: [], ['.', '..']));
    }
}
