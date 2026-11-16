<?php

namespace App\Ticket;

/**
 * Calculs en jours ouvrés : du lundi au vendredi, à l'heure de Paris.
 * Hypothèse retenue (H16, à valider par le MOA) : ni jours fériés ni vacances scolaires.
 */
final class JoursOuvres
{
    private const FUSEAU = 'Europe/Paris';

    /** La date obtenue en avançant de N jours ouvrés. */
    public static function ajouter(\DateTimeImmutable $date, int $jours): \DateTimeImmutable
    {
        return self::decaler($date, $jours, '+1 day');
    }

    /** La date obtenue en reculant de N jours ouvrés. */
    public static function retirer(\DateTimeImmutable $date, int $jours): \DateTimeImmutable
    {
        return self::decaler($date, $jours, '-1 day');
    }

    private static function decaler(\DateTimeImmutable $date, int $jours, string $pas): \DateTimeImmutable
    {
        $fuseauDorigine = $date->getTimezone();
        // Le week-end se juge à l'heure du lycée, pas en temps universel
        $date = $date->setTimezone(new \DateTimeZone(self::FUSEAU));

        while ($jours > 0) {
            $date = $date->modify($pas);
            // « N » : 1 = lundi … 6 = samedi, 7 = dimanche
            if ((int) $date->format('N') <= 5) {
                --$jours;
            }
        }

        return $date->setTimezone($fuseauDorigine);
    }
}
