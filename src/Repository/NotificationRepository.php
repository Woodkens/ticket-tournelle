<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\CanalNotification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Notifications affichées par la cloche de l'en-tête. Toutes les requêtes portent sur UN destinataire :
 * personne ne peut lire ni marquer comme lue la notification d'un autre.
 *
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** Nombre affiché dans le badge rouge (index idx_notif_non_lues). */
    public function compterNonLues(Utilisateur $destinataire): int
    {
        return $this->count(['destinataire' => $destinataire, 'canal' => CanalNotification::Application, 'lue' => false]);
    }

    /**
     * @return list<Notification> les 50 plus récentes, non lues d'abord
     */
    public function dernieres(Utilisateur $destinataire): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('t')
            ->leftJoin('n.ticket', 't')
            ->andWhere('n.destinataire = :destinataire')
            ->andWhere('n.canal = :canal')
            ->setParameter('destinataire', $destinataire)
            ->setParameter('canal', CanalNotification::Application)
            ->orderBy('n.lue', 'ASC')
            ->addOrderBy('n.dateEnvoi', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults(50)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Notification>
     */
    public function nonLues(Utilisateur $destinataire): array
    {
        return $this->findBy(['destinataire' => $destinataire, 'canal' => CanalNotification::Application, 'lue' => false]);
    }
}
