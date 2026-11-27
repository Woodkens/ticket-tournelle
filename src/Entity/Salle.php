<?php

namespace App\Entity;

use App\Repository\SalleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Salle du lycée. Mapping aligné sur la table `salle` du MPD.
 * Pas deux fois la même salle dans un même bâtiment (contrainte uq_salle).
 * Une salle n'est jamais supprimée : elle est désactivée (US18) et disparaît des formulaires,
 * mais reste affichée sur les tickets qui la citent.
 */
#[ORM\Entity(repositoryClass: SalleRepository::class)]
#[ORM\Table(name: 'salle')]
#[ORM\UniqueConstraint(name: 'uq_salle', columns: ['batiment', 'nom'])]
class Salle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_salle', type: Types::SMALLINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private string $nom;

    #[ORM\Column(length: 50)]
    private string $batiment;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $batiment, string $nom)
    {
        $this->batiment = trim($batiment);
        $this->nom = trim($nom);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getBatiment(): string
    {
        return $this->batiment;
    }

    public function renommer(string $batiment, string $nom): void
    {
        $this->batiment = trim($batiment);
        $this->nom = trim($nom);
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): void
    {
        $this->actif = $actif;
    }
}
