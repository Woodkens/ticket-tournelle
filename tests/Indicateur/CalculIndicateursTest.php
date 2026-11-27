<?php

namespace App\Tests\Indicateur;

use App\Enum\Priorite;
use App\Enum\StatutTicket as S;
use App\Indicateur\CalculIndicateurs;
use App\Indicateur\DonneesTicket;
use App\Indicateur\Indicateurs;
use PHPUnit\Framework\TestCase;

/**
 * Indicateurs (US07, D-38) calculés sur un jeu de tickets INVENTÉ, dont chaque résultat est connu d'avance.
 * Période : la semaine du lundi 2 au dimanche 8 novembre 2026. « Maintenant » : le vendredi 20 novembre.
 * Les heures sont en UTC (Paris = UTC + 1 en novembre).
 *
 *  T1 haute,    salle 1, cat. 1 : pris 2 h après (délai 1 jour ouvré : à l'heure), 4 h « En attente », résolu 12 h après -> 8 h
 *  T2 critique, salle 1, cat. 1 : pris 3 h après (délai 2 h : en retard), résolu, rouvert, résolu à nouveau -> 52 h ; récurrent (T1)
 *  T3 basse,    salle 1, cat. 2 : jamais pris, échéance (18/11) dépassée -> hors délai ; récurrent (T5, 15 jours avant)
 *  T4 moyenne,  salle 2, cat. 2 : annulé sans prise en charge -> pas mesuré, pas récurrent
 *  T5 (20/10) et T6 (10/11) : hors période ; T5 ne sert qu'à la récurrence de T3
 */
final class CalculIndicateursTest extends TestCase
{
    private Indicateurs $resultat;

    protected function setUp(): void
    {
        $tickets = [
            $this->ticket(1, '2026-11-02 08:00', Priorite::Haute, S::Resolu, 1, 1, [
                ['2026-11-02 08:00', null, S::Nouveau],
                ['2026-11-02 10:00', S::Nouveau, S::Assigne],
                ['2026-11-02 11:00', S::Assigne, S::EnCours],
                ['2026-11-02 12:00', S::EnCours, S::EnAttente],
                ['2026-11-02 16:00', S::EnAttente, S::EnCours],
                ['2026-11-02 20:00', S::EnCours, S::Resolu],
            ]),
            $this->ticket(2, '2026-11-03 09:00', Priorite::Critique, S::Resolu, 1, 1, [
                ['2026-11-03 09:00', null, S::Nouveau],
                ['2026-11-03 12:00', S::Nouveau, S::Assigne],
                ['2026-11-03 12:30', S::Assigne, S::EnCours],
                ['2026-11-04 09:00', S::EnCours, S::Resolu],
                ['2026-11-05 09:00', S::Resolu, S::EnCours],
                ['2026-11-05 13:00', S::EnCours, S::Resolu],
            ]),
            $this->ticket(3, '2026-11-04 10:00', Priorite::Basse, S::Nouveau, 2, 1, [
                ['2026-11-04 10:00', null, S::Nouveau],
            ]),
            $this->ticket(4, '2026-11-05 10:00', Priorite::Moyenne, S::Annule, 2, 2, [
                ['2026-11-05 10:00', null, S::Nouveau],
                ['2026-11-05 10:30', S::Nouveau, S::Annule],
            ]),
            $this->ticket(5, '2026-10-20 10:00', Priorite::Basse, S::Cloture, 2, 1, []),
            $this->ticket(6, '2026-11-10 10:00', Priorite::Critique, S::Nouveau, 1, 1, []),
        ];

        $this->resultat = (new CalculIndicateurs())->calculer($tickets, $this->date('2026-11-02 00:00'), $this->date('2026-11-09 00:00'), $this->date('2026-11-20 12:00'));
    }

    public function testTicketsDeclaresDansLaPeriode(): void
    {
        self::assertSame(4, $this->resultat->declares); // T1 à T4 ; ni T5 (avant), ni T6 (après)
    }

    public function testDelaiMoyenDeResolutionSansLeTempsEnAttente(): void
    {
        // T1 : 12 h - 4 h « En attente » = 8 h ; T2 : jusqu'au DERNIER passage à « Résolu » = 52 h ; moyenne = 30 h
        self::assertSame(2, $this->resultat->resolus);
        self::assertSame(30.0, $this->resultat->delaiMoyenHeures);
    }

    public function testPriseEnChargeDansLesDelais(): void
    {
        // Mesurés : T1 (à l'heure), T2 (en retard), T3 (libre après son échéance) ; T4 annulé : non mesuré
        self::assertSame(3, $this->resultat->priseEnChargeMesuree);
        self::assertSame(1, $this->resultat->priseEnChargeDansLesDelais);
        self::assertSame(33.3, $this->resultat->tauxDansLesDelais());

        self::assertSame(['tickets' => 1, 'mesures' => 1, 'dans_les_delais' => 1, 'taux' => 100.0], $this->resultat->parPriorite['haute']);
        self::assertSame(['tickets' => 1, 'mesures' => 1, 'dans_les_delais' => 0, 'taux' => 0.0], $this->resultat->parPriorite['critique']);
        self::assertSame(['tickets' => 1, 'mesures' => 0, 'dans_les_delais' => 0, 'taux' => null], $this->resultat->parPriorite['moyenne']);
        self::assertSame(['tickets' => 1, 'mesures' => 1, 'dans_les_delais' => 0, 'taux' => 0.0], $this->resultat->parPriorite['basse']);
    }

    public function testTauxDeRecurrence(): void
    {
        // T2 (précédé de T1) et T3 (précédé de T5, hors période mais dans les 30 jours) : 2 sur 4
        self::assertSame(2, $this->resultat->recurrents);
        self::assertSame(50.0, $this->resultat->tauxDeRecurrence());
    }

    public function testVolumesParCategorieEtParMois(): void
    {
        self::assertSame([1 => 2, 2 => 2], $this->resultat->parCategorie);
        self::assertSame(['2026-11' => 4], $this->resultat->parMois);
    }

    public function testPeriodeSansTicket(): void
    {
        // Bornes à minuit, heure de Paris, comme les envoie le contrôleur (1er septembre et 1er novembre)
        $vide = (new CalculIndicateurs())->calculer([], $this->date('2026-08-31 22:00'), $this->date('2026-10-31 23:00'), $this->date('2026-11-20 12:00'));

        self::assertSame(0, $vide->declares);
        self::assertNull($vide->delaiMoyenHeures);
        self::assertNull($vide->tauxDansLesDelais());
        self::assertNull($vide->tauxDeRecurrence());
        // Tous les mois de la période apparaissent, même vides
        self::assertSame(['2026-09' => 0, '2026-10' => 0], $vide->parMois);
    }

    public function testUnTicketLibreAvantSonEcheanceNEstPasMesure(): void
    {
        $libre = $this->ticket(7, '2026-11-19 10:00', Priorite::Basse, S::Nouveau, 1, 1, [['2026-11-19 10:00', null, S::Nouveau]]);
        $resultat = (new CalculIndicateurs())->calculer([$libre], $this->date('2026-11-16 00:00'), $this->date('2026-11-21 00:00'), $this->date('2026-11-20 12:00'));

        self::assertSame(1, $resultat->declares);
        self::assertSame(0, $resultat->priseEnChargeMesuree);
    }

    /** @param list<array{0: string, 1: ?S, 2: S}> $transitions */
    private function ticket(int $id, string $creation, Priorite $priorite, S $statut, int $categorie, int $salle, array $transitions): DonneesTicket
    {
        return new DonneesTicket($id, $this->date($creation), $priorite, $statut, $categorie, $salle, array_map(
            fn (array $t): array => ['date' => $this->date($t[0]), 'ancien' => $t[1], 'nouveau' => $t[2]],
            $transitions,
        ));
    }

    private function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
