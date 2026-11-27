<?php

namespace App\Enum;

/**
 * Les 8 statuts d'un ticket (CdC §3). Valeurs identiques à l'ENUM `statut` du MPD.
 */
enum StatutTicket: string
{
    case Nouveau = 'nouveau';
    case Assigne = 'assigne';
    case EnCours = 'en_cours';
    case EnAttente = 'en_attente';
    case Resolu = 'resolu';
    case Cloture = 'cloture';
    case Rejete = 'rejete';
    case Annule = 'annule';

    /** Statuts définitifs : le ticket est en lecture seule (CdC §3.1, « un ticket clôturé ne se rouvre pas »). */
    public function estFinal(): bool
    {
        return \in_array($this, [self::Cloture, self::Rejete, self::Annule], true);
    }

    /**
     * Tickets « ouverts » : ceux que les techniciens ont encore à traiter (file du tableau de bord).
     *
     * @return list<self>
     */
    public static function ouverts(): array
    {
        return [self::Nouveau, self::Assigne, self::EnCours, self::EnAttente];
    }
}
