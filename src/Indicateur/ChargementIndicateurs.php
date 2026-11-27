<?php

namespace App\Indicateur;

use App\Enum\Priorite;
use App\Enum\StatutTicket;
use Doctrine\DBAL\Connection;

/**
 * Lit en base ce dont CalculIndicateurs a besoin : deux requêtes préparées, en lecture seule, et seulement des
 * numéros, des dates et des statuts (ni titre, ni description, ni nom de personne).
 */
final class ChargementIndicateurs
{
    public function __construct(
        private readonly Connection $connexion,
    ) {
    }

    /** @return list<DonneesTicket> tickets créés de ($du - 30 jours) à $auExclu, avec leur historique */
    public function charger(\DateTimeImmutable $du, \DateTimeImmutable $auExclu): array
    {
        $debut = $du->modify(sprintf('-%d days', CalculIndicateurs::JOURS_RECURRENCE));
        $parametres = ['debut' => $debut->format('Y-m-d H:i:s'), 'fin' => $auExclu->format('Y-m-d H:i:s')];

        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT id_ticket, date_creation, priorite, statut, id_categorie, id_salle
               FROM ticket
              WHERE date_creation >= :debut AND date_creation < :fin',
            $parametres,
        );

        $transitions = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT h.id_ticket, h.date_changement, h.ancien_statut, h.nouveau_statut
               FROM historique_statut h
               JOIN ticket t ON t.id_ticket = h.id_ticket
              WHERE t.date_creation >= :debut AND t.date_creation < :fin
              ORDER BY h.date_changement, h.id_histo',
            $parametres,
        ) as $ligne) {
            $transitions[(int) $ligne['id_ticket']][] = [
                'date' => $this->date($ligne['date_changement']),
                'ancien' => null !== $ligne['ancien_statut'] ? StatutTicket::from($ligne['ancien_statut']) : null,
                'nouveau' => StatutTicket::from($ligne['nouveau_statut']),
            ];
        }

        return array_map(fn (array $ligne): DonneesTicket => new DonneesTicket(
            (int) $ligne['id_ticket'],
            $this->date($ligne['date_creation']),
            Priorite::from($ligne['priorite']),
            StatutTicket::from($ligne['statut']),
            (int) $ligne['id_categorie'],
            (int) $ligne['id_salle'],
            $transitions[(int) $ligne['id_ticket']] ?? [],
        ), $lignes);
    }

    private function date(string $valeur): \DateTimeImmutable
    {
        return new \DateTimeImmutable($valeur, new \DateTimeZone('UTC'));
    }
}
