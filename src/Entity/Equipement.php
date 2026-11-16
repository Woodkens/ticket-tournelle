<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Équipement installé dans une salle (vidéoprojecteur, imprimante…). Mapping aligné sur `equipement` (MPD).
 */
#[ORM\Entity]
#[ORM\Table(name: 'equipement')]
#[ORM\Index(name: 'idx_equipement_salle', columns: ['id_salle'])]
class Equipement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_equipement', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $type;

    #[ORM\ManyToOne(targetEntity: Salle::class)]
    #[ORM\JoinColumn(name: 'id_salle', referencedColumnName: 'id_salle', nullable: false, onDelete: 'RESTRICT')]
    private Salle $salle;

    public function __construct(Salle $salle, string $type)
    {
        $this->salle = $salle;
        $this->type = trim($type);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSalle(): Salle
    {
        return $this->salle;
    }
}
