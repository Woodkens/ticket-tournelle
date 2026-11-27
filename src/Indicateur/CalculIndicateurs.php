<?php

namespace App\Indicateur;

use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\Ticket\EcheanceTicket;

/**
 * Calcul des indicateurs de pilotage (US07, CdC §3.1 et §4.2, H1, D-38). Une fonction PURE : elle reçoit des
 * tickets et leur historique, et rend des nombres. Elle ne lit pas la base, ce qui permet de la tester
 * sur un jeu de tickets inventé, dont on connaît d'avance chaque résultat.
 *
 * Définitions (affichées aussi sous le tableau de bord) :
 *  - TICKETS DÉCLARÉS : tickets créés pendant la période, quel que soit leur statut.
 *  - DÉLAI MOYEN DE RÉSOLUTION : pour les tickets de la période qui sont passés à « Résolu », temps entre la
 *    création et le DERNIER passage à « Résolu », moins le temps passé « En attente » (le compteur est gelé
 *    pendant qu'on attend le déclarant, CdC §3.1). En heures, temps réel.
 *  - PRISE EN CHARGE DANS LES DÉLAIS : le délai cible du CdC §4.2 porte sur la PRISE EN CHARGE. On compare la
 *    première affectation à l'échéance de la priorité (2 h, puis 1, 3 ou 10 jours ouvrés). Un ticket encore
 *    libre dont l'échéance est passée compte comme hors délai ; un ticket libre dont l'échéance n'est pas
 *    encore atteinte, ou rejeté ou annulé sans avoir été pris, n'est pas mesuré.
 *  - TAUX DE RÉCURRENCE : part des tickets de la période pour lesquels un AUTRE ticket avait déjà été déclaré
 *    dans la même salle et la même catégorie pendant les 30 jours précédents. Il repère les pannes qui reviennent.
 */
final class CalculIndicateurs
{
    public const JOURS_RECURRENCE = 30;

    /**
     * @param list<DonneesTicket> $tickets tickets créés de ($du - 30 jours) à $au : les plus anciens ne servent
     *                                     qu'à la récurrence
     */
    public function calculer(array $tickets, \DateTimeImmutable $du, \DateTimeImmutable $auExclu, \DateTimeImmutable $maintenant): Indicateurs
    {
        usort($tickets, static fn (DonneesTicket $a, DonneesTicket $b): int => [$a->dateCreation, $a->id] <=> [$b->dateCreation, $b->id]);

        $dansLaPeriode = array_values(array_filter(
            $tickets,
            static fn (DonneesTicket $t): bool => $t->dateCreation >= $du && $t->dateCreation < $auExclu,
        ));

        $parCategorie = [];
        $parMois = $this->moisVides($du, $auExclu);
        $parPriorite = [];
        foreach (Priorite::cases() as $priorite) {
            $parPriorite[$priorite->value] = ['tickets' => 0, 'mesures' => 0, 'dans_les_delais' => 0, 'taux' => null];
        }

        $durees = [];
        $mesurees = 0;
        $dansLesDelais = 0;
        $recurrents = 0;
        $paris = new \DateTimeZone('Europe/Paris');

        foreach ($dansLaPeriode as $ticket) {
            $parCategorie[$ticket->idCategorie] = ($parCategorie[$ticket->idCategorie] ?? 0) + 1;
            $mois = $ticket->dateCreation->setTimezone($paris)->format('Y-m');
            $parMois[$mois] = ($parMois[$mois] ?? 0) + 1;
            ++$parPriorite[$ticket->priorite->value]['tickets'];

            $duree = $this->dureeDeResolution($ticket);
            if (null !== $duree) {
                $durees[] = $duree;
            }

            $respect = $this->priseEnChargeDansLeDelai($ticket, $maintenant);
            if (null !== $respect) {
                ++$mesurees;
                ++$parPriorite[$ticket->priorite->value]['mesures'];
                if ($respect) {
                    ++$dansLesDelais;
                    ++$parPriorite[$ticket->priorite->value]['dans_les_delais'];
                }
            }

            if ($this->estRecurrent($ticket, $tickets)) {
                ++$recurrents;
            }
        }

        foreach ($parPriorite as $valeur => $ligne) {
            $parPriorite[$valeur]['taux'] = Indicateurs::pourcentage($ligne['dans_les_delais'], $ligne['mesures']);
        }
        arsort($parCategorie);

        return new Indicateurs(
            $du,
            $auExclu,
            \count($dansLaPeriode),
            \count($durees),
            [] === $durees ? null : round(array_sum($durees) / \count($durees) / 3600, 1),
            $mesurees,
            $dansLesDelais,
            $recurrents,
            $parCategorie,
            $parMois,
            $parPriorite,
        );
    }

    /** Secondes entre la création et le dernier passage à « Résolu », sans le temps passé « En attente ». */
    private function dureeDeResolution(DonneesTicket $ticket): ?int
    {
        $derniereResolution = null;
        foreach ($ticket->transitions as $transition) {
            if (StatutTicket::Resolu === $transition['nouveau']) {
                $derniereResolution = $transition['date'];
            }
        }
        if (null === $derniereResolution) {
            return null;
        }

        // Temps « En attente » avant cette résolution : de chaque entrée en attente à la sortie suivante
        $attente = 0;
        $debutAttente = null;
        foreach ($ticket->transitions as $transition) {
            if ($transition['date'] > $derniereResolution) {
                break;
            }
            if (StatutTicket::EnAttente === $transition['nouveau'] && null === $debutAttente) {
                $debutAttente = $transition['date'];
            } elseif (null !== $debutAttente && StatutTicket::EnAttente !== $transition['nouveau']) {
                $attente += $transition['date']->getTimestamp() - $debutAttente->getTimestamp();
                $debutAttente = null;
            }
        }

        return max(0, $derniereResolution->getTimestamp() - $ticket->dateCreation->getTimestamp() - $attente);
    }

    /** VRAI ou FAUX si la prise en charge est mesurable, NULL sinon (voir la définition en tête de classe). */
    private function priseEnChargeDansLeDelai(DonneesTicket $ticket, \DateTimeImmutable $maintenant): ?bool
    {
        $echeance = EcheanceTicket::calculer($ticket->dateCreation, $ticket->priorite);

        foreach ($ticket->transitions as $transition) {
            if (StatutTicket::Assigne === $transition['nouveau']) {
                return $transition['date'] <= $echeance;
            }
        }

        // Jamais pris : rejeté ou annulé sans prise en charge, ou encore libre avant son échéance -> pas mesuré
        if (StatutTicket::Nouveau !== $ticket->statut) {
            return null;
        }

        return $echeance < $maintenant ? false : null;
    }

    /** @param list<DonneesTicket> $tous */
    private function estRecurrent(DonneesTicket $ticket, array $tous): bool
    {
        $debut = $ticket->dateCreation->modify(sprintf('-%d days', self::JOURS_RECURRENCE));

        foreach ($tous as $autre) {
            if ($autre->id !== $ticket->id
                && $autre->idSalle === $ticket->idSalle
                && $autre->idCategorie === $ticket->idCategorie
                && $autre->dateCreation >= $debut
                && ($autre->dateCreation < $ticket->dateCreation || ($autre->dateCreation == $ticket->dateCreation && $autre->id < $ticket->id))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tous les mois de la période, même sans ticket, pour que le tableau n'ait pas de trou.
     *
     * @return array<string, int>
     */
    private function moisVides(\DateTimeImmutable $du, \DateTimeImmutable $auExclu): array
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $mois = $du->setTimezone($paris)->modify('first day of this month')->setTime(0, 0);
        $fin = $auExclu->setTimezone($paris)->modify('-1 second');
        $resultat = [];
        while ($mois <= $fin) {
            $resultat[$mois->format('Y-m')] = 0;
            $mois = $mois->modify('+1 month');
        }

        return $resultat;
    }
}
