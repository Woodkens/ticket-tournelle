<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Correctif de la démonstration — reproduit à l'identique l'ajout fait dans le MPD (source de vérité, D-06) :
 * notification.statut_notifie, le statut du ticket au moment où la notification a été créée (D-54).
 * Avant, la cloche affichait le statut ACTUEL du ticket : trois notifications « Assigné », « En cours » puis
 * « Résolu » affichaient toutes « Résolu ».
 *
 * La colonne accepte NULL : les notifications déjà enregistrées gardent NULL et s'affichent « statut modifié ».
 * À lancer avec le compte tt_migrate. Aucune table n'est créée : les droits de tt_app (SELECT, INSERT, UPDATE sur
 * toute la table notification) couvrent la nouvelle colonne, sans GRANT à refaire.
 */
final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Correctif démo : notification.statut_notifie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE notification ADD statut_notifie ENUM('nouveau','assigne','en_cours','en_attente','resolu','cloture','rejete','annule') NULL AFTER evenement");
    }

    /** Pas de retour arrière automatique : il supprimerait la colonne et les statuts enregistrés (CdC §2.1). */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Cette migration ne se défait pas : elle supprimerait des données.');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
