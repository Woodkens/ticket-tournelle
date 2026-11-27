<?php

namespace App\Tests\Export;

use App\Export\CsvSecurise;
use PHPUnit\Framework\TestCase;

/**
 * Injection CSV (D-38) : un texte qui ressemble à une formule ne doit pas s'exécuter à l'ouverture dans un tableur.
 */
final class CsvSecuriseTest extends TestCase
{
    public function testLesFormulesSontNeutralisees(): void
    {
        foreach (['=HYPERLINK("https://evil.example","clic")', '+1+1', '-2+3', '@SUM(A1)', "\t=1", "\r=1"] as $piege) {
            self::assertSame("'".$piege, CsvSecurise::cellule($piege));
        }
    }

    public function testLesValeursOrdinairesSontGardees(): void
    {
        self::assertSame('Vidéoprojecteur', CsvSecurise::cellule('Vidéoprojecteur'));
        self::assertSame('-5', CsvSecurise::cellule(-5));          // un vrai nombre négatif reste un nombre
        self::assertSame('33,3', CsvSecurise::cellule(33.3));      // virgule décimale
        self::assertSame('', CsvSecurise::cellule(null));
    }

    public function testLeFichierEstUnCsvUtf8Telechargeable(): void
    {
        $reponse = CsvSecurise::reponse([['Nom', 'Valeur'], ['=1+1', 3]], 'essai.csv');

        self::assertSame('text/csv; charset=UTF-8', $reponse->headers->get('Content-Type'));
        self::assertStringContainsString('attachment; filename=essai.csv', (string) $reponse->headers->get('Content-Disposition'));
        self::assertSame("\xEF\xBB\xBFNom;Valeur\n'=1+1;3\n", $reponse->getContent());
    }
}
