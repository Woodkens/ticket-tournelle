<?php

namespace App\Entity;

use App\Enum\VisibiliteCommentaire;
use App\Repository\CommentaireRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commentaire d'un ticket (US12, US17). Mapping aligné sur la table `commentaire` du MPD.
 * Aucun setter : un commentaire écrit ne se modifie pas et ne se supprime pas.
 */
#[ORM\Entity(repositoryClass: CommentaireRepository::class)]
#[ORM\Table(name: 'commentaire')]
#[ORM\Index(name: 'idx_commentaire_ticket', columns: ['id_ticket', 'date_creation'])]
#[ORM\Index(name: 'idx_commentaire_auteur', columns: ['id_auteur'])]
class Commentaire
{
    public const CONTENU_MAX = 5000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_commentaire', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT, length: 65535)]
    private string $contenu;

    #[ORM\Column(type: Types::ENUM, enumType: VisibiliteCommentaire::class, options: ['default' => 'public'])]
    private VisibiliteCommentaire $visibilite;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $dateCreation;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'id_ticket', referencedColumnName: 'id_ticket', nullable: false, onDelete: 'RESTRICT')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_auteur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'RESTRICT')]
    private Utilisateur $auteur;

    public function __construct(Ticket $ticket, Utilisateur $auteur, string $contenu, VisibiliteCommentaire $visibilite)
    {
        $this->ticket = $ticket;
        $this->auteur = $auteur;
        $this->contenu = trim($contenu);
        $this->visibilite = $visibilite;
        $this->dateCreation = new \DateTimeImmutable();
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function getVisibilite(): VisibiliteCommentaire
    {
        return $this->visibilite;
    }

    public function estInterne(): bool
    {
        return VisibiliteCommentaire::Interne === $this->visibilite;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getAuteur(): Utilisateur
    {
        return $this->auteur;
    }
}
