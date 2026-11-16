<?php

namespace App\Entity;

use App\Repository\CategorieRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Catégorie d'incident (CdC §4.1). Mapping aligné sur la table `categorie` du MPD.
 * Une catégorie n'est jamais supprimée : elle est désactivée (actif = false).
 */
#[ORM\Entity(repositoryClass: CategorieRepository::class)]
#[ORM\Table(name: 'categorie')]
#[ORM\UniqueConstraint(name: 'uq_categorie_fr', columns: ['libelle_fr'])]
#[ORM\UniqueConstraint(name: 'uq_categorie_en', columns: ['libelle_en'])]
class Categorie
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_categorie', type: Types::SMALLINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $libelleFr;

    #[ORM\Column(length: 80)]
    private string $libelleEn;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $libelleFr, string $libelleEn)
    {
        $this->libelleFr = $libelleFr;
        $this->libelleEn = $libelleEn;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Libellé dans la langue demandée (C2) : les référentiels sont bilingues, eux aussi. */
    public function getLibelle(string $locale): string
    {
        return 'en' === $locale ? $this->libelleEn : $this->libelleFr;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }
}
