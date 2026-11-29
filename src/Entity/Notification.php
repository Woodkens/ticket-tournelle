<?php

namespace App\Entity;

use App\Enum\CanalNotification;
use App\Enum\EvenementNotification;
use App\Enum\StatutTicket;
use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trace d'une notification (US05, US08). Mapping aligné sur la table `notification` du MPD.
 * Une ligne par canal : « email » pour l'e-mail envoyé, « in_app » pour la cloche de l'en-tête.
 * Elle ne contient aucun texte du ticket : seulement le ticket visé et ce qui s'est passé.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notif_non_lues', columns: ['id_destinataire', 'lue', 'date_envoi'])]
#[ORM\Index(name: 'idx_notif_ticket', columns: ['id_ticket'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_notification', type: Types::INTEGER, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(type: Types::ENUM, enumType: CanalNotification::class)]
    private CanalNotification $canal;

    #[ORM\Column(type: Types::ENUM, enumType: EvenementNotification::class)]
    private EvenementNotification $evenement;

    /**
     * Statut du ticket au moment où la notification a été créée (D-54) : la cloche l'affiche tel qu'il était annoncé,
     * même si le ticket a changé depuis. NULL pour une notification enregistrée avant ce correctif.
     */
    #[ORM\Column(type: Types::ENUM, nullable: true, enumType: StatutTicket::class)]
    private ?StatutTicket $statutNotifie;

    #[ORM\Column(options: ['default' => false])]
    private bool $lue = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $dateEnvoi;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_destinataire', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'RESTRICT')]
    private Utilisateur $destinataire;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'id_ticket', referencedColumnName: 'id_ticket', nullable: true, onDelete: 'RESTRICT')]
    private ?Ticket $ticket;

    public function __construct(Utilisateur $destinataire, CanalNotification $canal, EvenementNotification $evenement, ?Ticket $ticket)
    {
        $this->destinataire = $destinataire;
        $this->canal = $canal;
        $this->evenement = $evenement;
        $this->ticket = $ticket;
        // Photographie du statut à cet instant : les transitions suivantes ne la changent plus
        $this->statutNotifie = $ticket?->getStatut();
        $this->dateEnvoi = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEvenement(): EvenementNotification
    {
        return $this->evenement;
    }

    public function getStatutNotifie(): ?StatutTicket
    {
        return $this->statutNotifie;
    }

    public function isLue(): bool
    {
        return $this->lue;
    }

    public function marquerLue(): void
    {
        $this->lue = true;
    }

    public function getDateEnvoi(): \DateTimeImmutable
    {
        return $this->dateEnvoi;
    }

    public function getDestinataire(): Utilisateur
    {
        return $this->destinataire;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }
}
