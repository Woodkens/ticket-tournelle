<?php

namespace App\Entity;

use App\Enum\Impact;
use App\Enum\Priorite;
use App\Enum\StatutTicket;
use App\Enum\Urgence;
use App\Repository\TicketRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un incident déclaré (US01). Mapping aligné sur la table `ticket` du MPD.
 *
 * Le statut ne se modifie JAMAIS directement : toute transition passe par App\Ticket\GestionTickets,
 * qui vérifie la règle, verrouille le ticket et écrit la ligne d'historique (CdC §3.1).
 * Un ticket n'est jamais supprimé : il finit « Clôturé », « Rejeté » ou « Annulé », en lecture seule.
 */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\Table(name: 'ticket')]
#[ORM\Index(name: 'idx_ticket_file', columns: ['statut', 'priorite', 'date_creation'])]
#[ORM\Index(name: 'idx_ticket_declarant', columns: ['id_declarant', 'date_creation'])]
#[ORM\Index(name: 'idx_ticket_assigne', columns: ['id_assigne'])]
#[ORM\Index(name: 'idx_ticket_categorie', columns: ['id_categorie'])]
#[ORM\Index(name: 'idx_ticket_salle', columns: ['id_salle'])]
#[ORM\Index(name: 'idx_ticket_equipement', columns: ['id_equipement'])]
class Ticket
{
    public const TITRE_MAX = 150;
    /** La colonne est un TEXT (65 535 octets) : on fixe une limite raisonnable, vérifiée par le formulaire. */
    public const DESCRIPTION_MAX = 5000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_ticket', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: self::TITRE_MAX)]
    private string $titre;

    #[ORM\Column(type: Types::TEXT, length: 65535)]
    private string $description;

    #[ORM\Column(type: Types::ENUM, enumType: StatutTicket::class, options: ['default' => 'nouveau'])]
    private StatutTicket $statut = StatutTicket::Nouveau;

    #[ORM\Column(type: Types::ENUM, enumType: Priorite::class)]
    private Priorite $priorite;

    #[ORM\Column(type: Types::ENUM, enumType: Impact::class)]
    private Impact $impact;

    #[ORM\Column(type: Types::ENUM, enumType: Urgence::class)]
    private Urgence $urgence;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateResolution = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateCloture = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_declarant', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'RESTRICT')]
    private Utilisateur $declarant;

    /** Un seul technicien responsable à la fois (CdC §3.1) ; NULL tant que personne n'a pris le ticket. */
    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_assigne', referencedColumnName: 'id_utilisateur', nullable: true, onDelete: 'RESTRICT')]
    private ?Utilisateur $assigne = null;

    #[ORM\ManyToOne(targetEntity: Categorie::class)]
    #[ORM\JoinColumn(name: 'id_categorie', referencedColumnName: 'id_categorie', nullable: false, onDelete: 'RESTRICT')]
    private Categorie $categorie;

    #[ORM\ManyToOne(targetEntity: Salle::class)]
    #[ORM\JoinColumn(name: 'id_salle', referencedColumnName: 'id_salle', nullable: false, onDelete: 'RESTRICT')]
    private Salle $salle;

    #[ORM\ManyToOne(targetEntity: Equipement::class)]
    #[ORM\JoinColumn(name: 'id_equipement', referencedColumnName: 'id_equipement', nullable: true, onDelete: 'RESTRICT')]
    private ?Equipement $equipement;

    public function __construct(
        Utilisateur $declarant,
        string $titre,
        string $description,
        Salle $salle,
        Categorie $categorie,
        Impact $impact,
        Urgence $urgence,
        Priorite $priorite,
        ?Equipement $equipement = null,
    ) {
        $this->declarant = $declarant;
        $this->titre = trim($titre);
        $this->description = trim($description);
        $this->salle = $salle;
        $this->categorie = $categorie;
        $this->impact = $impact;
        $this->urgence = $urgence;
        $this->priorite = $priorite;
        $this->equipement = $equipement;
        $this->dateCreation = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getStatut(): StatutTicket
    {
        return $this->statut;
    }

    public function getPriorite(): Priorite
    {
        return $this->priorite;
    }

    public function setPriorite(Priorite $priorite): void
    {
        $this->priorite = $priorite;
    }

    public function getImpact(): Impact
    {
        return $this->impact;
    }

    public function getUrgence(): Urgence
    {
        return $this->urgence;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateResolution(): ?\DateTimeImmutable
    {
        return $this->dateResolution;
    }

    public function getDateCloture(): ?\DateTimeImmutable
    {
        return $this->dateCloture;
    }

    public function getDeclarant(): Utilisateur
    {
        return $this->declarant;
    }

    public function getAssigne(): ?Utilisateur
    {
        return $this->assigne;
    }

    public function getCategorie(): Categorie
    {
        return $this->categorie;
    }

    public function getSalle(): Salle
    {
        return $this->salle;
    }

    public function getEquipement(): ?Equipement
    {
        return $this->equipement;
    }

    public function estDeclarePar(Utilisateur $compte): bool
    {
        return null !== $compte->getId() && $compte->getId() === $this->declarant->getId();
    }

    public function estAssigneA(Utilisateur $compte): bool
    {
        return null !== $this->assigne && null !== $compte->getId() && $compte->getId() === $this->assigne->getId();
    }

    /**
     * Réservé à App\Ticket\GestionTickets (transition vérifiée, ticket verrouillé, historique écrit).
     * Les dates de résolution et de clôture suivent le statut.
     *
     * @internal
     */
    public function appliquerTransition(StatutTicket $nouveauStatut, ?Utilisateur $assigne): void
    {
        $maintenant = new \DateTimeImmutable();

        if (StatutTicket::Resolu === $nouveauStatut) {
            $this->dateResolution = $maintenant;
        } elseif (StatutTicket::EnCours === $nouveauStatut) {
            $this->dateResolution = null; // ticket rouvert : le délai de 5 jours repartira de la prochaine résolution
        }
        if ($nouveauStatut->estFinal()) {
            $this->dateCloture = $maintenant;
        }

        $this->statut = $nouveauStatut;
        $this->assigne = $assigne;
    }
}
