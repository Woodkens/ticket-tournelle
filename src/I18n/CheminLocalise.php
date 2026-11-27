<?php

namespace App\I18n;

use App\Enum\Langue;

/**
 * Remplace la langue au début d'une adresse du site : « /fr/tickets/3 » devient « /en/tickets/3 » (US03, D-45).
 *
 * Seules les adresses du site qui commencent par /fr ou /en sont acceptées. Tout le reste (une autre adresse,
 * « //exemple.org », une barre oblique inversée, une espace) donne null : on ne peut donc pas s'en servir pour
 * renvoyer quelqu'un vers un autre site (redirection ouverte).
 */
final class CheminLocalise
{
    /** « /fr » ou « /en », puis rien, ou « / » ou « ? » suivi de caractères sans espace ni « \ ». */
    private const CHEMIN = '#^/(?:fr|en)((?:[/?][^\s\\\\]*)?)$#D';

    /** Pour un chemin envoyé par le navigateur (champ caché du sélecteur de langue). */
    public static function pourChemin(string $chemin, Langue $langue): ?string
    {
        if (1 !== preg_match(self::CHEMIN, $chemin, $morceaux)) {
            return null;
        }

        return '/'.$langue->value.$morceaux[1];
    }

    /**
     * Pour l'adresse complète que Symfony a gardée avant la connexion (« https://localhost/fr/tickets/3 »).
     * Le début (https://localhost) est conservé tel quel, seule la langue du chemin change.
     */
    public static function pourAdresse(string $adresse, Langue $langue): ?string
    {
        if (1 !== preg_match('#^(https?://[^/?\#\s]+)?(/.*)$#Ds', $adresse, $morceaux)) {
            return null;
        }
        $chemin = self::pourChemin($morceaux[2], $langue);

        return null === $chemin ? null : $morceaux[1].$chemin;
    }
}
