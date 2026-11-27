<?php

namespace App\Indicateur;

/**
 * Résultat du calcul des indicateurs pour une période. Ce ne sont que des nombres : aucune donnée personnelle.
 */
final class Indicateurs
{
    /**
     * @param array<int, int>                                                                     $parCategorie id de catégorie => nombre de tickets
     * @param array<string, int>                                                                  $parMois      « 2026-11 » => nombre de tickets
     * @param array<string, array{tickets: int, mesures: int, dans_les_delais: int, taux: ?float}> $parPriorite  valeur de priorité => respect des délais
     */
    public function __construct(
        public readonly \DateTimeImmutable $du,
        public readonly \DateTimeImmutable $au,
        public readonly int $declares,
        public readonly int $resolus,
        public readonly ?float $delaiMoyenHeures,
        public readonly int $priseEnChargeMesuree,
        public readonly int $priseEnChargeDansLesDelais,
        public readonly int $recurrents,
        public readonly array $parCategorie,
        public readonly array $parMois,
        public readonly array $parPriorite,
    ) {
    }

    /** Part des prises en charge faites dans le délai cible, en % ; NULL si rien n'est encore mesurable. */
    public function tauxDansLesDelais(): ?float
    {
        return self::pourcentage($this->priseEnChargeDansLesDelais, $this->priseEnChargeMesuree);
    }

    public function tauxDeRecurrence(): ?float
    {
        return self::pourcentage($this->recurrents, $this->declares);
    }

    public static function pourcentage(int $partie, int $total): ?float
    {
        return $total > 0 ? round(100 * $partie / $total, 1) : null;
    }
}
