<?php

namespace App\Enum;

/**
 * Priorité d'un ticket (CdC §4.2). Valeurs et ORDRE identiques à l'ENUM `priorite` du MPD :
 * MariaDB trie un ENUM dans l'ordre de sa déclaration, donc « ORDER BY priorite » met les critiques en premier.
 */
enum Priorite: string
{
    case Critique = 'critique';
    case Haute = 'haute';
    case Moyenne = 'moyenne';
    case Basse = 'basse';

    /** Délai cible de prise en charge (CdC §4.2, à valider par le MOA : H5). */
    public function delaiCible(): string
    {
        return match ($this) {
            self::Critique => '2h',
            self::Haute => '1j',
            self::Moyenne => '3j',
            self::Basse => '10j',
        };
    }
}
