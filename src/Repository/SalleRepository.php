<?php

namespace App\Repository;

use App\Entity\Equipement;
use App\Entity\Salle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Salle>
 */
class SalleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Salle::class);
    }

    public function trouver(string $batiment, string $nom): ?Salle
    {
        return $this->findOneBy(['batiment' => trim($batiment), 'nom' => trim($nom)]);
    }

    public function trouverEquipement(Salle $salle, string $type): ?Equipement
    {
        return $this->getEntityManager()->getRepository(Equipement::class)->findOneBy(['salle' => $salle, 'type' => trim($type)]);
    }
}
