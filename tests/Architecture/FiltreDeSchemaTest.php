<?php

namespace App\Tests\Architecture;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le réglage « schema_filter » de config/packages/doctrine.yaml dit à Doctrine quelles tables il a le droit
 * de voir (D-16, D-34). Une table oubliée dans ce filtre devient INVISIBLE pour Doctrine, même si elle existe.
 *
 * Bug rencontré en S7 : la table doctrine_migration_versions (le carnet des migrations déjà passées) n'était
 * pas dans le filtre. Doctrine ne la voyait pas, croyait qu'aucune migration n'avait été jouée et tentait de
 * la recréer : « Table 'doctrine_migration_versions' already exists ». La première migration (S6) était passée
 * parce que la table n'existait pas encore. Ce test aurait échoué dès la S6.
 */
final class FiltreDeSchemaTest extends KernelTestCase
{
    public function testLaTableDesMigrationsEstVisible(): void
    {
        self::bootKernel();

        // Le nom de la table est lu dans la configuration des migrations, pas recopié ici
        $stockage = static::getContainer()->get('doctrine.migrations.dependency_factory')->getConfiguration()->getMetadataStorageConfiguration();
        self::assertInstanceOf(TableMetadataStorageConfiguration::class, $stockage);
        $table = $stockage->getTableName();

        self::assertTrue(
            $this->estVisible($table),
            sprintf('La table « %s » est cachée par schema_filter : la prochaine migration échouera avec « already exists ».', $table),
        );
    }

    public function testChaqueTableDUneEntiteEstVisible(): void
    {
        self::bootKernel();
        $metadonnees = static::getContainer()->get(EntityManagerInterface::class)->getMetadataFactory()->getAllMetadata();
        self::assertNotEmpty($metadonnees);

        foreach ($metadonnees as $entite) {
            self::assertTrue(
                $this->estVisible($entite->getTableName()),
                sprintf('La table « %s » de %s manque dans schema_filter : doctrine:schema:validate ne la contrôle plus.', $entite->getTableName(), $entite->getName()),
            );
        }
    }

    public function testUneTableSansEntiteResteCachee(): void
    {
        self::bootKernel();

        // piece_jointe existe dans le MPD mais n'a pas encore d'entité (S8) : la montrer à Doctrine ferait
        // proposer sa SUPPRESSION par doctrine:schema:validate. Ce test devra changer quand l'entité existera.
        self::assertFalse($this->estVisible('piece_jointe'));
        // Le filtre est une liste fermée : une table quelconque n'est pas visible
        self::assertFalse($this->estVisible('une_autre_table'));
        self::assertFalse($this->estVisible('utilisateur_copie'));
    }

    /** Applique le filtre réellement utilisé par Doctrine (celui de la connexion). */
    private function estVisible(string $table): bool
    {
        $connexion = static::getContainer()->get('doctrine')->getConnection();
        \assert($connexion instanceof Connection);
        $filtre = $connexion->getConfiguration()->getSchemaAssetsFilter();

        return $filtre($table);
    }
}
