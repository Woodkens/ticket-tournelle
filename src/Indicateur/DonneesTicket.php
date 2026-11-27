<?php

namespace App\Indicateur;

use App\Enum\Priorite;
use App\Enum\StatutTicket;

/**
 * Ce dont les indicateurs ont besoin pour un ticket : rien d'autre (ni titre, ni description, ni nom).
 * Toutes les dates sont en UTC.
 */
final class DonneesTicket
{
    /**
     * @param list<array{date: \DateTimeImmutable, ancien: ?StatutTicket, nouveau: StatutTicket}> $transitions
     *                                                                                             historique, du plus ancien au plus récent
     */
    public function __construct(
        public readonly int $id,
        public readonly \DateTimeImmutable $dateCreation,
        public readonly Priorite $priorite,
        public readonly StatutTicket $statut,
        public readonly int $idCategorie,
        public readonly int $idSalle,
        public readonly array $transitions,
    ) {
    }
}
