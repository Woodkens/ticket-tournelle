<?php

namespace App\Tests\I18n;

use App\Enum\Langue;
use App\I18n\CheminLocalise;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Changement de langue dans une adresse du site, sans jamais produire une adresse vers un autre site (D-45).
 */
final class CheminLocaliseTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function chemins(): iterable
    {
        yield 'accueil' => ['/fr', '/en'];
        yield 'page' => ['/fr/tickets/3', '/en/tickets/3'];
        yield 'déjà en anglais' => ['/en/tickets', '/en/tickets'];
        yield 'avec filtres' => ['/fr/tickets/file?page=2&statut=nouveau', '/en/tickets/file?page=2&statut=nouveau'];
        yield 'adresse complète' => ['https://evil.example/fr/', null];
        yield 'deux barres' => ['//evil.example/fr', null];
        yield 'barre inversée' => ['/fr\\evil.example', null];
        yield 'espace' => ['/fr/ tickets', null];
        yield 'retour à la ligne' => ["/fr/tickets\n", null];
        yield 'autre langue' => ['/de/tickets', null];
        yield 'mot qui commence par fr' => ['/francais', null];
        yield 'vide' => ['', null];
        yield 'relatif' => ['fr/tickets', null];
    }

    #[DataProvider('chemins')]
    public function testPourChemin(string $chemin, ?string $attendu): void
    {
        self::assertSame($attendu, CheminLocalise::pourChemin($chemin, Langue::En));
    }

    public function testPourAdresseGardeLeDebutDeLAdresse(): void
    {
        self::assertSame('https://localhost/en/tickets/3', CheminLocalise::pourAdresse('https://localhost/fr/tickets/3', Langue::En));
        self::assertSame('/fr/notifications', CheminLocalise::pourAdresse('/en/notifications', Langue::Fr));
        self::assertNull(CheminLocalise::pourAdresse('https://localhost/2fa', Langue::En));
        self::assertNull(CheminLocalise::pourAdresse('https://localhost', Langue::En));
    }
}
