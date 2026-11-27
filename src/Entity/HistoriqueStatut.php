<?php

namespace App\Entity;

use App\Enum\StatutTicket;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de l'historique d'un ticket (CdC §3.1). Mapping aligné sur `historique_statut` (MPD).
 *
 * AJOUT SEUL : la classe n'a aucun setter, et le compte SQL tt_app n'a ni UPDATE ni DELETE sur cette table.
 *  - ancien statut NULL            = création du ticket ;
 *  - ancien statut = nouveau statut = changement de responsable, sans changement de statut ;
 *  - auteur NULL                    = action du système : clôture automatique après 5 jours ouvrés (D-03).
 */
#[ORM\Entity]
#[ORM\Table(name: 'historique_statut')]
#[ORM\Index(name: 'idx_histo_ticket', columns: ['id_ticket', 'date_changement'])]
#[ORM\Index(name: 'idx_histo_auteur', columns: ['id_auteur'])]
class HistoriqueStatut
{
    public const MOTIF_MAX = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_histo', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(type: Types::ENUM, enumType: StatutTicket::class, nullable: true)]
    private ?StatutTicket $ancienStatut;

    #[ORM\Column(type: Types::ENUM, enumType: StatutTicket::class)]
    private StatutTicket $nouveauStatut;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $dateChangement;

    /** Justification saisie par l'auteur ; obligatoire en base pour « Rejeté » (contrainte ck_histo_rejet). */
    #[ORM\Column(length: self::MOTIF_MAX, nullable: true)]
    private ?string $motif;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'id_ticket', referencedColumnName: 'id_ticket', nullable: false, onDelete: 'RESTRICT')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_auteur', referencedColumnName: 'id_utilisateur', nullable: true, onDelete: 'RESTRICT')]
    private ?Utilisateur $auteur;

    public function __construct(Ticket $ticket, ?StatutTicket $ancienStatut, StatutTicket $nouveauStatut, ?Utilisateur $auteur, ?string $motif = null)
    {
        $this->ticket = $ticket;
        $this->ancienStatut = $ancienStatut;
        $this->nouveauStatut = $nouveauStatut;
        $this->auteur = $auteur;
        $this->motif = null !== $motif && '' !== trim($motif) ? mb_substr(trim($motif), 0, self::MOTIF_MAX) : null;
        $this->dateChangement = new \DateTimeImmutable();
    }

    public function getAncienStatut(): ?StatutTicket
    {
        return $this->ancienStatut;
    }

    public function getNouveauStatut(): StatutTicket
    {
        return $this->nouveauStatut;
    }

    public function getDateChangement(): \DateTimeImmutable
    {
        return $this->dateChangement;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function getAuteur(): ?Utilisateur
    {
        return $this->auteur;
    }

    /** Changement de responsable seulement : le statut est resté le même. */
    public function estUneReaffectation(): bool
    {
        return $this->ancienStatut === $this->nouveauStatut;
    }
}
