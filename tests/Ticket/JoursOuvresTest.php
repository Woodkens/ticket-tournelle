<?php

namespace App\Tests\Ticket;

use App\Ticket\JoursOuvres;
use PHPUnit\Framework\TestCase;

/**
 * Jours ouvrés : du lundi au vendredi (H16). Le 16/11/2026 est un lundi.
 */
final class JoursOuvresTest extends TestCase
{
    public function testAjouterSauteLeWeekEnd(): void
    {
        // Vendredi 20/11 + 1 jour ouvré = lundi 23/11
        self::assertSame('2026-11-23', JoursOuvres::ajouter($this->date('2026-11-20 10:00'), 1)->format('Y-m-d'));
        // Lundi 16/11 + 5 jours ouvrés = lundi 23/11
        self::assertSame('2026-11-23', JoursOuvres::ajouter($this->date('2026-11-16 10:00'), 5)->format('Y-m-d'));
        // Mercredi 18/11 + 10 jours ouvrés = mercredi 02/12
        self::assertSame('2026-12-02', JoursOuvres::ajouter($this->date('2026-11-18 10:00'), 10)->format('Y-m-d'));
    }

    public function testRetirerSauteLeWeekEnd(): void
    {
        // Lundi 23/11 - 5 jours ouvrés = lundi 16/11
        self::assertSame('2026-11-16', JoursOuvres::retirer($this->date('2026-11-23 10:00'), 5)->format('Y-m-d'));
        // Lundi 16/11 - 1 jour ouvré = vendredi 13/11
        self::assertSame('2026-11-13', JoursOuvres::retirer($this->date('2026-11-16 10:00'), 1)->format('Y-m-d'));
    }

    public function testLHeureEtLeFuseauSontConserves(): void
    {
        $resultat = JoursOuvres::ajouter($this->date('2026-11-16 10:30'), 2);

        self::assertSame('2026-11-18 10:30', $resultat->format('Y-m-d H:i'));
        self::assertSame('UTC', $resultat->getTimezone()->getName());
    }

    private function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
