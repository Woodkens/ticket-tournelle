<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S8 — reproduit à l'identique les ajouts faits dans le MPD (source de vérité, D-06) :
 *  - salle.actif et equipement.actif : une salle ou un équipement se désactive, il ne se supprime pas (US18) ;
 *  - piece_jointe.empreinte : SHA-256 du fichier enregistré, pour vérifier son intégrité, notamment
 *    après une restauration de sauvegarde (D-37, D-43).
 *
 * À lancer avec le compte tt_migrate. Aucune table n'est créée : les droits de tt_app ne changent pas.
 */
final class Version20261127120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'S8 : salle.actif, equipement.actif, piece_jointe.empreinte';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE salle ADD actif BOOLEAN NOT NULL DEFAULT TRUE AFTER batiment');
        $this->addSql('ALTER TABLE equipement ADD actif BOOLEAN NOT NULL DEFAULT TRUE AFTER id_salle');
        // La table piece_jointe est vide avant la S8 : une colonne NOT NULL s'ajoute sans valeur par défaut
        $this->addSql('ALTER TABLE piece_jointe ADD empreinte CHAR(64) NOT NULL AFTER chemin');
    }

    /** Pas de retour arrière automatique : il supprimerait des colonnes et leur contenu (CdC §2.1). */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('La migration S8 ne se défait pas : elle supprimerait des données.');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
