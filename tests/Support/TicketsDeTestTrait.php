<?php

namespace App\Tests\Support;

use App\Entity\Categorie;
use App\Entity\Equipement;
use App\Entity\PieceJointe;
use App\Entity\Salle;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\Impact;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Ticket\GestionTickets;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Outils des tests sur les tickets : créer une salle, déclarer un ticket, l'amener à un statut donné.
 * Tout passe par le vrai service GestionTickets : les tickets de test ont donc un historique réel.
 */
trait TicketsDeTestTrait
{
    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function gestion(): GestionTickets
    {
        return static::getContainer()->get(GestionTickets::class);
    }

    protected function creerSalle(string $batiment = 'Bâtiment A', string $nom = 'A101', ?string $equipement = null): Salle
    {
        $salle = new Salle($batiment, $nom);
        $this->em()->persist($salle);
        if (null !== $equipement) {
            $this->em()->persist(new Equipement($salle, $equipement));
        }
        $this->em()->flush();

        return $salle;
    }

    /** Première catégorie des données initiales du MPD (« Matériel informatique »). */
    protected function categorie(): Categorie
    {
        return $this->em()->getRepository(Categorie::class)->findOneBy([], ['id' => 'ASC']);
    }

    /** Le compte relu dans le conteneur courant (le noyau redémarre entre deux requêtes du navigateur de test). */
    protected function compte(Utilisateur|string $compte): Utilisateur
    {
        $email = $compte instanceof Utilisateur ? $compte->getEmail() : $compte;

        return $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
    }

    protected function ticket(Ticket|int $ticket): Ticket
    {
        return $this->em()->find(Ticket::class, $ticket instanceof Ticket ? $ticket->getId() : $ticket);
    }

    protected function declarerTicket(
        Utilisateur $declarant,
        string $titre = 'Vidéoprojecteur en panne',
        Impact $impact = Impact::Salle,
        Urgence $urgence = Urgence::Genant,
        ?Salle $salle = null,
    ): Ticket {
        $salle ??= $this->em()->getRepository(Salle::class)->findOneBy([]) ?? $this->creerSalle();

        return $this->gestion()->declarer(
            $this->compte($declarant),
            $titre,
            'L\'image ne s\'affiche plus depuis ce matin.',
            $salle,
            $this->categorie(),
            $impact,
            $urgence,
        );
    }

    /**
     * Amène un ticket au statut voulu en suivant les vraies transitions du CdC §3.1.
     * Pour « Rejeté », « Annulé » et « Clôturé », on part du chemin le plus court.
     */
    protected function ticketAuStatut(StatutTicket $statut, Utilisateur $declarant, Utilisateur $technicien): Ticket
    {
        $ticket = $this->declarerTicket($declarant);
        $declarant = $this->compte($declarant);
        $technicien = $this->compte($technicien);
        $gestion = $this->gestion();

        if (StatutTicket::Nouveau === $statut) {
            return $ticket;
        }
        if (StatutTicket::Annule === $statut) {
            $gestion->annuler($ticket, $declarant, 'Déclaration faite par erreur');

            return $ticket;
        }
        if (StatutTicket::Rejete === $statut) {
            $gestion->changerStatut($ticket, $technicien, StatutTicket::Rejete, 'Doublon du ticket précédent');

            return $ticket;
        }

        $gestion->prendre($ticket, $technicien);
        if (StatutTicket::Assigne === $statut) {
            return $ticket;
        }
        $gestion->changerStatut($ticket, $technicien, StatutTicket::EnCours, 'Je passe en salle');
        if (StatutTicket::EnCours === $statut) {
            return $ticket;
        }
        if (StatutTicket::EnAttente === $statut) {
            $gestion->changerStatut($ticket, $technicien, StatutTicket::EnAttente, 'Quelle est la référence de l\'appareil ?');

            return $ticket;
        }
        $gestion->changerStatut($ticket, $technicien, StatutTicket::Resolu, 'Câble HDMI remplacé');
        if (StatutTicket::Resolu === $statut) {
            return $ticket;
        }
        $gestion->confirmer($ticket, $declarant);

        return $ticket;
    }

    /**
     * Une photo déjà enregistrée sur un ticket, sans passer par l'envoi (pas besoin de GD) :
     * un petit PNG valide écrit dans le dossier des pièces jointes de test.
     */
    protected function creerPiece(Ticket $ticket): PieceJointe
    {
        $contenu = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $nom = bin2hex(random_bytes(32)).'.png';
        $dossier = \dirname(__DIR__, 2).'/var/test-uploads';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0750, true);
        }
        file_put_contents($dossier.'/'.$nom, $contenu);

        $piece = new PieceJointe($this->ticket($ticket), $this->ticket($ticket)->getDeclarant(), 'photo.png', PieceJointe::TYPE_PNG, \strlen($contenu), $nom, hash('sha256', $contenu));
        $this->em()->persist($piece);
        $this->em()->flush();

        return $piece;
    }

    /** @return array<string, mixed> la ligne du ticket, lue directement en base */
    protected function ticketEnBase(int $id): array
    {
        $ligne = $this->connexionSql()->fetchAssociative('SELECT * FROM ticket WHERE id_ticket = ?', [$id]);
        self::assertIsArray($ligne);

        return $ligne;
    }

    /** @return list<array<string, mixed>> historique d'un ticket, du plus ancien au plus récent */
    protected function historiqueEnBase(int $id): array
    {
        return $this->connexionSql()->fetchAllAssociative(
            'SELECT ancien_statut, nouveau_statut, motif, id_auteur FROM historique_statut WHERE id_ticket = ? ORDER BY id_histo',
            [$id],
        );
    }
}
