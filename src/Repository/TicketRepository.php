<?php

namespace App\Repository;

use App\Entity\HistoriqueStatut;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Lecture des tickets. Toutes les requêtes passent par Doctrine, avec des PARAMÈTRES :
 * le texte saisi dans une recherche n'est jamais collé dans la requête SQL.
 *
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 25;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * « Mes tickets » (US02) : uniquement ceux que ce compte a déclarés, le plus récent en premier.
     * Le filtre sur le déclarant est dans la requête elle-même : la liste ne peut pas contenir le ticket d'un autre.
     *
     * @param list<StatutTicket> $statuts liste vide = tous les statuts
     *
     * @return Paginator<Ticket>
     */
    public function declaresPar(Utilisateur $declarant, array $statuts, int $page): Paginator
    {
        $requete = $this->avecReferentiels()
            ->andWhere('t.declarant = :declarant')
            ->setParameter('declarant', $declarant)
            ->orderBy('t.dateCreation', 'DESC');

        if ([] !== $statuts) {
            $requete->andWhere('t.statut IN (:statuts)')->setParameter('statuts', $statuts);
        }

        return $this->paginer($requete, $page);
    }

    /**
     * File des techniciens (US04) : triée par priorité (critique d'abord) puis par ancienneté.
     * MariaDB trie la colonne ENUM `priorite` dans l'ordre de sa déclaration : critique, haute, moyenne, basse.
     *
     * @param list<StatutTicket> $statuts
     *
     * @return Paginator<Ticket>
     */
    public function file(array $statuts, ?int $idCategorie, ?Priorite $priorite, ?string $recherche, int $page): Paginator
    {
        $requete = $this->avecReferentiels()
            ->andWhere('t.statut IN (:statuts)')
            ->setParameter('statuts', $statuts)
            ->orderBy('t.priorite', 'ASC')
            ->addOrderBy('t.dateCreation', 'ASC');

        if (null !== $idCategorie) {
            $requete->andWhere('c.id = :categorie')->setParameter('categorie', $idCategorie);
        }
        if (null !== $priorite) {
            $requete->andWhere('t.priorite = :priorite')->setParameter('priorite', $priorite);
        }

        $recherche = trim((string) $recherche);
        if ('' !== $recherche) {
            // % et _ sont des jokers de LIKE : on les neutralise pour chercher le texte tel quel
            $motif = '%'.addcslashes(mb_strtolower($recherche), '%_\\').'%';
            $conditions = 'LOWER(t.titre) LIKE :motif OR LOWER(s.nom) LIKE :motif OR LOWER(s.batiment) LIKE :motif';
            $requete->setParameter('motif', $motif);

            // « 12 » ou « #12 » : recherche aussi par numéro de ticket
            if (1 === preg_match('/^#?(\d{1,9})$/', $recherche, $trouve)) {
                $conditions .= ' OR t.id = :numero';
                $requete->setParameter('numero', (int) $trouve[1]);
            }
            $requete->andWhere($conditions);
        }

        return $this->paginer($requete, $page);
    }

    /**
     * Les 4 compteurs du tableau de bord technicien.
     *
     * @return array{non_assignes: int, en_cours: int, en_attente: int, critiques: int}
     */
    public function compteurs(): array
    {
        // Une requête : nombre de tickets par statut
        $parStatut = [];
        $lignes = $this->createQueryBuilder('t')
            ->select('t.statut AS statut', 'COUNT(t.id) AS nombre')
            ->groupBy('t.statut')
            ->getQuery()
            ->getArrayResult();
        foreach ($lignes as $ligne) {
            $statut = $ligne['statut'] instanceof StatutTicket ? $ligne['statut']->value : (string) $ligne['statut'];
            $parStatut[$statut] = (int) $ligne['nombre'];
        }

        // Une requête : tickets critiques encore ouverts
        $critiques = (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.priorite = :priorite')
            ->andWhere('t.statut IN (:ouverts)')
            ->setParameter('priorite', Priorite::Critique)
            ->setParameter('ouverts', StatutTicket::ouverts())
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'non_assignes' => $parStatut[StatutTicket::Nouveau->value] ?? 0,
            'en_cours' => $parStatut[StatutTicket::EnCours->value] ?? 0,
            'en_attente' => $parStatut[StatutTicket::EnAttente->value] ?? 0,
            'critiques' => $critiques,
        ];
    }

    /** Le plus ancien ticket critique que personne n'a encore pris : c'est le bandeau rouge du tableau de bord. */
    public function critiqueNonAssigne(): ?Ticket
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.priorite = :priorite')
            ->andWhere('t.statut = :statut')
            ->setParameter('priorite', Priorite::Critique)
            ->setParameter('statut', StatutTicket::Nouveau)
            ->orderBy('t.dateCreation', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Tickets « Résolu » dont la résolution date d'avant la limite : candidats à la clôture automatique.
     *
     * @return list<Ticket>
     */
    public function resolusAvant(\DateTimeImmutable $limite): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.statut = :statut')
            ->andWhere('t.dateResolution <= :limite')
            ->setParameter('statut', StatutTicket::Resolu)
            ->setParameter('limite', $limite)
            ->orderBy('t.dateResolution', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Historique d'un ticket, du plus ancien au plus récent.
     *
     * @return list<HistoriqueStatut>
     */
    public function historique(Ticket $ticket): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('h', 'a')
            ->from(HistoriqueStatut::class, 'h')
            ->leftJoin('h.auteur', 'a')
            ->andWhere('h.ticket = :ticket')
            ->setParameter('ticket', $ticket)
            ->orderBy('h.dateChangement', 'ASC')
            ->addOrderBy('h.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Date du dernier changement de chaque ticket (colonne « Dernière mise à jour »), lue dans l'historique.
     *
     * @param list<int> $ids
     *
     * @return array<int, \DateTimeImmutable> numéro du ticket => date
     */
    public function dernieresMisesAJour(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $lignes = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(h.ticket) AS id', 'MAX(h.dateChangement) AS derniere')
            ->from(HistoriqueStatut::class, 'h')
            ->andWhere('h.ticket IN (:ids)')
            ->groupBy('h.ticket')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getArrayResult();

        $dates = [];
        foreach ($lignes as $ligne) {
            $dates[(int) $ligne['id']] = new \DateTimeImmutable((string) $ligne['derniere']);
        }

        return $dates;
    }

    /** Ticket avec sa salle, sa catégorie et son responsable chargés en une seule requête. */
    private function avecReferentiels(): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->addSelect('s', 'c', 'a')
            ->join('t.salle', 's')
            ->join('t.categorie', 'c')
            ->leftJoin('t.assigne', 'a');
    }

    /** @return Paginator<Ticket> */
    private function paginer(QueryBuilder $requete, int $page): Paginator
    {
        $requete->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE);

        return new Paginator($requete->getQuery());
    }
}
