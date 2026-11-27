<?php

namespace App\Tests\Ticket;

use App\Enum\Impact;
use App\Enum\Priorite;
use App\Enum\Urgence;
use App\Ticket\MatricePriorite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La matrice impact × urgence du CdC §4.2, case par case.
 */
final class MatricePrioriteTest extends TestCase
{
    /** @return iterable<string, array{Impact, Urgence, Priorite}> */
    public static function cases(): iterable
    {
        yield 'établissement + bloquant' => [Impact::Etablissement, Urgence::Bloquant, Priorite::Critique];
        yield 'établissement + gênant' => [Impact::Etablissement, Urgence::Genant, Priorite::Haute];
        yield 'établissement + peut attendre' => [Impact::Etablissement, Urgence::PeutAttendre, Priorite::Moyenne];
        yield 'salle + bloquant' => [Impact::Salle, Urgence::Bloquant, Priorite::Haute];
        yield 'salle + gênant' => [Impact::Salle, Urgence::Genant, Priorite::Moyenne];
        yield 'salle + peut attendre' => [Impact::Salle, Urgence::PeutAttendre, Priorite::Basse];
        yield 'personne + bloquant' => [Impact::Personne, Urgence::Bloquant, Priorite::Moyenne];
        yield 'personne + gênant' => [Impact::Personne, Urgence::Genant, Priorite::Basse];
        yield 'personne + peut attendre' => [Impact::Personne, Urgence::PeutAttendre, Priorite::Basse];
    }

    #[DataProvider('cases')]
    public function testChaqueCaseDeLaMatrice(Impact $impact, Urgence $urgence, Priorite $attendue): void
    {
        self::assertSame($attendue, MatricePriorite::suggerer($impact, $urgence));
    }

    public function testLeTableauRemisAuScriptEstLaMemeMatrice(): void
    {
        $tableau = MatricePriorite::enTableau();

        self::assertCount(3, $tableau);
        self::assertSame('critique', $tableau['etablissement']['bloquant']);
        self::assertSame('basse', $tableau['personne']['peut_attendre']);
    }
}
