<?php

namespace App\Repository;

use App\Entity\Commentaire;
use App\Entity\Ticket;
use App\Enum\VisibiliteCommentaire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commentaire>
 */
class CommentaireRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commentaire::class);
    }

    /**
     * Commentaires d'un ticket, du plus ancien au plus récent.
     * Les commentaires internes ne sont lus en base QUE si le lecteur y a droit (US17) :
     * ils ne sont donc jamais envoyés au gabarit d'un déclarant, même cachés.
     *
     * @return list<Commentaire>
     */
    public function pourTicket(Ticket $ticket, bool $avecLesInternes): array
    {
        $requete = $this->createQueryBuilder('c')
            ->addSelect('a')
            ->join('c.auteur', 'a')
            ->andWhere('c.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('c.dateCreation', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        if (!$avecLesInternes) {
            $requete->andWhere('c.visibilite = :public')->setParameter('public', VisibiliteCommentaire::Public);
        }

        return $requete->getQuery()->getResult();
    }
}
