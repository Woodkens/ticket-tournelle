<?php

namespace App\Repository;

use App\Entity\JournalAudit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Lecture du journal d'audit (US19). LECTURE SEULE : aucune méthode n'écrit ni ne modifie une ligne
 * (l'écriture passe uniquement par JournalAuditLogger, et tt_app n'a ni UPDATE ni DELETE sur la table).
 *
 * @extends ServiceEntityRepository<JournalAudit>
 */
class JournalAuditRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;
    public const EXPORT_MAX = 10000;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JournalAudit::class);
    }

    /** @return Paginator<JournalAudit> */
    public function rechercher(?string $action, ?string $acteur, ?\DateTimeImmutable $du, ?\DateTimeImmutable $auExclu, int $page): Paginator
    {
        $requete = $this->filtrer($action, $acteur, $du, $auExclu)
            ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE);

        return new Paginator($requete->getQuery());
    }

    /** @return list<JournalAudit> les lignes filtrées, des plus récentes aux plus anciennes, 10 000 au plus */
    public function pourExport(?string $action, ?string $acteur, ?\DateTimeImmutable $du, ?\DateTimeImmutable $auExclu): array
    {
        return $this->filtrer($action, $acteur, $du, $auExclu)->setMaxResults(self::EXPORT_MAX)->getQuery()->getResult();
    }

    /** @return list<string> actions présentes dans le journal, pour la liste du filtre */
    public function actionsPresentes(): array
    {
        return array_column($this->createQueryBuilder('j')->select('DISTINCT j.action AS action')->orderBy('j.action')->getQuery()->getArrayResult(), 'action');
    }

    private function filtrer(?string $action, ?string $acteur, ?\DateTimeImmutable $du, ?\DateTimeImmutable $auExclu): QueryBuilder
    {
        $requete = $this->createQueryBuilder('j')
            ->addSelect('a')
            ->leftJoin('j.acteur', 'a')
            ->orderBy('j.dateAction', 'DESC')
            ->addOrderBy('j.id', 'DESC');

        if (null !== $action && '' !== $action) {
            $requete->andWhere('j.action = :action')->setParameter('action', $action);
        }
        if (null !== $acteur && '' !== trim($acteur)) {
            // Recherche dans l'e-mail, le nom ou le prénom de l'acteur ; texte passé en PARAMÈTRE, jokers neutralisés
            $motif = '%'.addcslashes(mb_strtolower(trim($acteur)), '%_\\').'%';
            $requete->andWhere('a.email LIKE :acteur OR LOWER(a.nom) LIKE :acteur OR LOWER(a.prenom) LIKE :acteur')->setParameter('acteur', $motif);
        }
        if (null !== $du) {
            $requete->andWhere('j.dateAction >= :du')->setParameter('du', $du);
        }
        if (null !== $auExclu) {
            $requete->andWhere('j.dateAction < :au')->setParameter('au', $auExclu);
        }

        return $requete;
    }
}
