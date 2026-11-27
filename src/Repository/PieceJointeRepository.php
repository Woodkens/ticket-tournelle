<?php

namespace App\Repository;

use App\Entity\PieceJointe;
use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PieceJointe>
 */
class PieceJointeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PieceJointe::class);
    }

    /** @return list<PieceJointe> */
    public function pourTicket(Ticket $ticket): array
    {
        return $this->findBy(['ticket' => $ticket], ['dateDepot' => 'ASC', 'id' => 'ASC']);
    }

    public function compterPourTicket(Ticket $ticket): int
    {
        return $this->count(['ticket' => $ticket]);
    }
}
