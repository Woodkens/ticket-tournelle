<?php

namespace App\Entity;

use App\Repository\PieceJointeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Photo jointe à un ticket (US11, ENF-30, R1 §3.4). Mapping aligné sur la table `piece_jointe` du MPD.
 *
 * Le fichier n'est jamais servi directement : il est rangé hors de public/ sous un nom aléatoire (`chemin`),
 * et seul PieceJointeController l'envoie, après avoir vérifié le droit de voir le ticket (IDOR).
 * Le nom d'origine n'est gardé que pour l'affichage. Aucun setter : une pièce jointe ne se modifie pas.
 */
#[ORM\Entity(repositoryClass: PieceJointeRepository::class)]
#[ORM\Table(name: 'piece_jointe')]
#[ORM\UniqueConstraint(name: 'uq_piece_chemin', columns: ['chemin'])]
#[ORM\Index(name: 'idx_piece_ticket', columns: ['id_ticket'])]
#[ORM\Index(name: 'idx_piece_auteur', columns: ['id_auteur'])]
class PieceJointe
{
    public const TYPE_JPEG = 'image/jpeg';
    public const TYPE_PNG = 'image/png';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_piece', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    /** Nom du fichier sur le poste de la personne : affiché seulement, jamais utilisé pour lire le disque. */
    #[ORM\Column(length: 255)]
    private string $nomFichier;

    #[ORM\Column(type: Types::ENUM, options: ['values' => [self::TYPE_JPEG, self::TYPE_PNG]])]
    private string $typeMime;

    /** Taille en octets du fichier ENREGISTRÉ (après ré-encodage). La base refuse plus de 5 Mo (ck_piece_taille). */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $taille;

    /** Nom aléatoire du fichier dans le dossier des pièces jointes (64 caractères hexadécimaux + extension). */
    #[ORM\Column(length: 255)]
    private string $chemin;

    /** SHA-256 du fichier enregistré : contrôle d'intégrité, notamment après une restauration (D-43). */
    #[ORM\Column(length: 64, options: ['fixed' => true])]
    private string $empreinte;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $dateDepot;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'id_ticket', referencedColumnName: 'id_ticket', nullable: false, onDelete: 'RESTRICT')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_auteur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'RESTRICT')]
    private Utilisateur $auteur;

    public function __construct(Ticket $ticket, Utilisateur $auteur, string $nomFichier, string $typeMime, int $taille, string $chemin, string $empreinte)
    {
        if (!\in_array($typeMime, [self::TYPE_JPEG, self::TYPE_PNG], true)) {
            throw new \InvalidArgumentException('Type de pièce jointe non autorisé.');
        }

        $this->ticket = $ticket;
        $this->auteur = $auteur;
        $this->nomFichier = $nomFichier;
        $this->typeMime = $typeMime;
        $this->taille = $taille;
        $this->chemin = $chemin;
        $this->empreinte = $empreinte;
        $this->dateDepot = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNomFichier(): string
    {
        return $this->nomFichier;
    }

    public function getTypeMime(): string
    {
        return $this->typeMime;
    }

    public function getTaille(): int
    {
        return $this->taille;
    }

    public function getChemin(): string
    {
        return $this->chemin;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }

    public function getDateDepot(): \DateTimeImmutable
    {
        return $this->dateDepot;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getAuteur(): Utilisateur
    {
        return $this->auteur;
    }
}
