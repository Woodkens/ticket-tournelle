<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S7 — reproduit à l'identique les deux retouches faites dans le MPD (source de vérité, D-06) :
 *  - notification.evenement : ce qui s'est passé (statut, critique, commentaire, affectation), pour
 *    que la cloche de l'en-tête puisse dire autre chose que « Ticket n° … » (D-30) ;
 *  - fk_equipement_salle : « ON UPDATE CASCADE » retiré (D-31). Un id_salle ne change jamais, et cette
 *    option empêchait doctrine:schema:validate de couvrir tout le schéma.
 *
 * À lancer avec le compte tt_migrate. Aucune table n'est créée : les droits de tt_app ne changent pas.
 */
final class Version20261116090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'S7 : notification.evenement, fk_equipement_salle sans ON UPDATE CASCADE';
    }

    public function up(Schema $schema): void
    {
        // La table notification est vide avant la S7 : une colonne NOT NULL peut être ajoutée sans valeur par défaut
        $this->addSql("ALTER TABLE notification ADD evenement ENUM('statut','critique','commentaire','affectation') NOT NULL AFTER canal");

        $this->addSql('ALTER TABLE equipement DROP FOREIGN KEY fk_equipement_salle');
        $this->addSql('ALTER TABLE equipement ADD CONSTRAINT fk_equipement_salle FOREIGN KEY (id_salle) REFERENCES salle (id_salle) ON DELETE RESTRICT');
    }

    /** Pas de retour arrière automatique : il supprimerait la colonne evenement et son contenu (CdC §2.1). */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('La migration S7 ne se défait pas : elle supprimerait des données.');
    }

    /** MariaDB valide chaque ALTER immédiatement : une transaction autour n'aurait aucun effet. */
    public function isTransactional(): bool
    {
        return false;
    }
}
