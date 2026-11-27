<?php

namespace App\Export;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Fabrique un fichier CSV lisible par Excel et LibreOffice, sans danger (D-38, D-39).
 *
 * Injection CSV : une cellule qui commence par « = », « + », « - », « @ », une tabulation ou un retour chariot
 * serait prise pour une FORMULE par le tableur. Un texte saisi par quelqu'un (ex. « =HYPERLINK(...) ») pourrait
 * alors s'exécuter chez la personne qui ouvre l'export. On ajoute une apostrophe devant : le tableur l'affiche
 * comme du texte.
 */
final class CsvSecurise
{
    /** @param list<list<scalar|null>> $lignes */
    public static function reponse(array $lignes, string $nomDeFichier): Response
    {
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, "\xEF\xBB\xBF"); // marque UTF-8 : Excel affiche correctement les accents
        foreach ($lignes as $ligne) {
            fputcsv($flux, array_map(self::cellule(...), $ligne), ';', '"', '');
        }
        rewind($flux);
        $contenu = (string) stream_get_contents($flux);
        fclose($flux);

        $reponse = new Response($contenu, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $reponse->headers->set('Content-Disposition', $reponse->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nomDeFichier));

        return $reponse;
    }

    public static function cellule(mixed $valeur): string
    {
        if (null === $valeur) {
            return '';
        }
        if (\is_float($valeur)) {
            return str_replace('.', ',', (string) $valeur); // virgule décimale, comme dans un tableur français
        }

        $texte = (string) $valeur;
        if (!\is_int($valeur) && '' !== $texte && str_contains("=+-@\t\r", $texte[0])) {
            return "'".$texte;
        }

        return $texte;
    }
}
