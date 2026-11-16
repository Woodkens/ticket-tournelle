<?php

namespace App\Ticket;

use App\Enum\Impact;
use App\Enum\Priorite;
use App\Enum\Urgence;

/**
 * Matrice impact × urgence du CdC §4.2. La priorité ne se choisit pas librement : elle se déduit de deux
 * questions, « Qui est touché ? » et « Pouvez-vous travailler en attendant ? ». C'est la méthode des
 * outils professionnels (GLPI, ServiceNow) : la demande la plus insistante ne passe plus en premier.
 *
 * Le calcul est fait ICI, sur le serveur. Le navigateur affiche la même matrice pendant la saisie,
 * mais la valeur qu'il pourrait envoyer n'est jamais lue.
 */
final class MatricePriorite
{
    public static function suggerer(Impact $impact, Urgence $urgence): Priorite
    {
        return match ($impact) {
            Impact::Etablissement => match ($urgence) {
                Urgence::Bloquant => Priorite::Critique,
                Urgence::Genant => Priorite::Haute,
                Urgence::PeutAttendre => Priorite::Moyenne,
            },
            Impact::Salle => match ($urgence) {
                Urgence::Bloquant => Priorite::Haute,
                Urgence::Genant => Priorite::Moyenne,
                Urgence::PeutAttendre => Priorite::Basse,
            },
            Impact::Personne => match ($urgence) {
                Urgence::Bloquant => Priorite::Moyenne,
                Urgence::Genant, Urgence::PeutAttendre => Priorite::Basse,
            },
        };
    }

    /**
     * La même matrice sous forme de tableau, remise au script d'affichage (une seule source de vérité).
     *
     * @return array<string, array<string, string>> impact => urgence => priorité
     */
    public static function enTableau(): array
    {
        $tableau = [];
        foreach (Impact::cases() as $impact) {
            foreach (Urgence::cases() as $urgence) {
                $tableau[$impact->value][$urgence->value] = self::suggerer($impact, $urgence)->value;
            }
        }

        return $tableau;
    }
}
