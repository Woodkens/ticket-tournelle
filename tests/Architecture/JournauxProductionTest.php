<?php

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Journal de sécurité en production (ENF-16, ENF-17, D-42) : vérifie les FICHIERS DE CONFIGURATION,
 * puisque les tests ne tournent pas sur le serveur.
 *  - l'application n'écrit jamais elle-même un fichier de /var/log : elle passe par syslog ;
 *  - rsyslog écrit le fichier en root:adm, 640 ; logrotate le garde 6 mois.
 */
final class JournauxProductionTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    public function testEnProductionLAuditPasseParSyslog(): void
    {
        $prod = Yaml::parseFile(self::RACINE.'/config/packages/monolog.yaml')['when@prod']['monolog']['handlers'];

        $audit = array_filter($prod, static fn (array $h): bool => \in_array('audit', $h['channels'] ?? [], true));
        self::assertCount(1, $audit, 'Un seul gestionnaire pour le canal « audit » en production.');
        $audit = array_values($audit)[0];
        self::assertSame('syslog', $audit['type']);
        self::assertSame('tickettournelle', $audit['ident']);
        self::assertSame('local3', $audit['facility']);

        // Aucun gestionnaire de production n'écrit directement un fichier de /var/log
        foreach ($prod as $nom => $gestionnaire) {
            self::assertStringStartsNotWith('/var/log', (string) ($gestionnaire['path'] ?? ''), "Le gestionnaire « $nom » écrit lui-même dans /var/log.");
        }
    }

    public function testRsyslogEcritLeFichierEnRootAdm(): void
    {
        $regle = (string) file_get_contents(self::RACINE.'/deploy/commun/rsyslog-tickettournelle.conf');

        self::assertStringContainsString("\$programname == 'tickettournelle'", $regle);
        self::assertStringContainsString("\$syslogfacility-text == 'local3'", $regle);
        self::assertStringContainsString('file="/var/log/tickettournelle/security.log"', $regle);
        self::assertStringContainsString('fileOwner="root"', $regle);
        self::assertStringContainsString('fileGroup="adm"', $regle);
        self::assertStringContainsString('fileCreateMode="0640"', $regle);
        self::assertMatchesRegularExpression('/^\s*stop\s*$/m', $regle);
    }

    public function testLogrotateGardeSixMois(): void
    {
        $rotation = (string) file_get_contents(self::RACINE.'/deploy/commun/logrotate-tickettournelle');

        self::assertStringContainsString('/var/log/tickettournelle/security.log', $rotation);
        self::assertMatchesRegularExpression('/^\s*monthly$/m', $rotation);
        self::assertMatchesRegularExpression('/^\s*rotate 6$/m', $rotation);
        self::assertMatchesRegularExpression('/^\s*create 0640 root adm$/m', $rotation);
    }
}
