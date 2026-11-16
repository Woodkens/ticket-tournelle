<?php

namespace App\Ticket;

use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\Role;
use App\Enum\StatutTicket;

/**
 * QUI a le droit de faire QUOI sur un ticket. Tout est écrit ici, une seule fois :
 *  - la matrice des droits du CdC §2.1, complétée par H15 (D-27, D-32) ;
 *  - les transitions du cycle de vie du CdC §3.1 (D-28).
 *
 * Deux utilisateurs de cette classe :
 *  - TicketVoter, appelé sur CHAQUE route qui reçoit un numéro de ticket (protection IDOR, R1 §3.2) ;
 *  - GestionTickets, qui revérifie la règle une fois le ticket verrouillé, juste avant d'écrire.
 *
 * Rappels :
 *  - le DÉCLARANT d'un ticket, quel que soit son rôle, voit son ticket, le commente, l'annule tant qu'il
 *    est « Nouveau », le confirme ou le rouvre quand il est « Résolu » (H15) ;
 *  - le TECHNICIEN voit tous les tickets ; seul le technicien ASSIGNÉ change le statut ;
 *  - l'ADMINISTRATEUR voit tout et peut tout arbitrer, mais ne déclare pas de ticket et n'est jamais assigné ;
 *  - la DIRECTION ne voit que les tickets qu'elle a elle-même déclarés.
 */
final class ReglesTickets
{
    /** Créer un ticket : tout le monde sauf le compte administrateur, réservé à l'administration (C5). */
    public function peutDeclarer(Utilisateur $compte): bool
    {
        return !$compte->estAdmin();
    }

    /** Voir la file de tous les tickets (tableau de bord). */
    public function peutVoirLaFile(Utilisateur $compte): bool
    {
        return $this->estTechnicien($compte) || $compte->estAdmin();
    }

    /** « Les siens » pour le déclarant, « Tous » pour le technicien et l'administrateur (CdC §2.1). */
    public function peutVoir(Utilisateur $compte, Ticket $ticket): bool
    {
        return $ticket->estDeclarePar($compte) || $this->peutVoirLaFile($compte);
    }

    /** Commentaire public : toute personne qui voit le ticket, tant qu'il n'est pas terminé. */
    public function peutCommenter(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->peutVoir($compte, $ticket) && !$ticket->getStatut()->estFinal();
    }

    /** Commentaire interne : entre techniciens et administrateurs, jamais montré au déclarant (US17). */
    public function peutCommenterEnInterne(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->peutVoirLaFile($compte) && !$ticket->getStatut()->estFinal();
    }

    /** Lire les commentaires internes : même règle, y compris sur un ticket terminé. */
    public function peutLireLesCommentairesInternes(Utilisateur $compte): bool
    {
        return $this->peutVoirLaFile($compte);
    }

    /** « Prendre » : un technicien s'affecte un ticket encore libre (US15). En un clic, sans justification. */
    public function peutPrendre(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->estTechnicien($compte)
            && StatutTicket::Nouveau === $ticket->getStatut()
            && null === $ticket->getAssigne();
    }

    /** « Reprendre » : un autre technicien devient le responsable d'un ticket déjà pris. Justification obligatoire. */
    public function peutReprendre(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->estTechnicien($compte)
            && $this->estEnCoursDeTraitement($ticket)
            && !$ticket->estAssigneA($compte);
    }

    /** Affectation manuelle par l'administrateur (CdC §2), à un technicien : jamais à lui-même (C5). */
    public function peutAffecter(Utilisateur $compte, Ticket $ticket): bool
    {
        return $compte->estAdmin()
            && (StatutTicket::Nouveau === $ticket->getStatut() || $this->estEnCoursDeTraitement($ticket));
    }

    /** Qui peut recevoir un ticket : un technicien actif. */
    public function peutEtreAssigne(Utilisateur $compte): bool
    {
        return $this->estTechnicien($compte) && $compte->isActif();
    }

    /**
     * Les statuts que CE compte peut donner à CE ticket avec la carte « Changer le statut » (CdC §3.1).
     * Une liste vide = aucun changement possible. Tout ce qui n'est pas dans cette liste est refusé.
     *
     * @return list<StatutTicket>
     */
    public function statutsPossibles(Utilisateur $compte, Ticket $ticket): array
    {
        $statut = $ticket->getStatut();
        $responsable = $compte->estAdmin() || ($this->estTechnicien($compte) && $ticket->estAssigneA($compte));

        // Un ticket « Nouveau » n'a pas encore de responsable : tout technicien peut le rejeter (doublon, hors périmètre)
        if (StatutTicket::Nouveau === $statut) {
            return $this->peutVoirLaFile($compte) ? [StatutTicket::Rejete] : [];
        }
        if (!$responsable) {
            return [];
        }

        return match ($statut) {
            StatutTicket::Assigne => [StatutTicket::EnCours, StatutTicket::Rejete],
            StatutTicket::EnCours => [StatutTicket::EnAttente, StatutTicket::Resolu],
            StatutTicket::EnAttente => [StatutTicket::EnCours],
            default => [], // Résolu : la suite appartient au déclarant ; Clôturé, Rejeté, Annulé : définitifs
        };
    }

    /** Ajuster la priorité suggérée (CdC §4.2) : technicien ou administrateur, tant que le ticket est ouvert. */
    public function peutChangerLaPriorite(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->peutVoirLaFile($compte) && \in_array($ticket->getStatut(), StatutTicket::ouverts(), true);
    }

    /** Annuler : le déclarant, et seulement tant que le ticket est « Nouveau » (US14). */
    public function peutAnnuler(Utilisateur $compte, Ticket $ticket): bool
    {
        return $ticket->estDeclarePar($compte) && StatutTicket::Nouveau === $ticket->getStatut();
    }

    /** Confirmer la résolution (le ticket devient « Clôturé ») : le déclarant d'un ticket « Résolu » (US13). */
    public function peutConfirmer(Utilisateur $compte, Ticket $ticket): bool
    {
        return $ticket->estDeclarePar($compte) && StatutTicket::Resolu === $ticket->getStatut();
    }

    /** Rouvrir (retour à « En cours ») : même condition que confirmer. */
    public function peutRouvrir(Utilisateur $compte, Ticket $ticket): bool
    {
        return $this->peutConfirmer($compte, $ticket);
    }

    private function estTechnicien(Utilisateur $compte): bool
    {
        return Role::Technicien === $compte->getRole();
    }

    /** Ticket pris en charge et pas encore résolu. */
    private function estEnCoursDeTraitement(Ticket $ticket): bool
    {
        return \in_array($ticket->getStatut(), [StatutTicket::Assigne, StatutTicket::EnCours, StatutTicket::EnAttente], true);
    }
}
