<?php

namespace App\PieceJointe;

use App\Entity\PieceJointe;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Enum\ActionAudit;
use App\Repository\PieceJointeRepository;
use App\Security\JournalAuditLogger;
use App\Ticket\ActionTicketRefusee;
use App\Ticket\ReglesTickets;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Ajout et lecture des pièces jointes (US11, ENF-30, R1 §3.4, D-37).
 *
 * Le dossier de stockage est HORS de public/ : Nginx ne peut pas servir ces fichiers, même si l'on devine
 * leur nom. En développement : uploads/ à la racine du projet ; en production : /var/lib/tickettournelle/uploads
 * (variable UPLOAD_DIR). Les fichiers y sont créés sans droit d'exécution.
 */
final class GestionPiecesJointes
{
    public const MAX_PAR_TICKET = 5;

    public function __construct(
        private readonly VerificationImage $verification,
        private readonly ReencodageImage $reencodage,
        private readonly PieceJointeRepository $piecesJointes,
        private readonly ReglesTickets $regles,
        private readonly EntityManagerInterface $entityManager,
        private readonly JournalAuditLogger $journal,
        #[Autowire('%env(resolve:UPLOAD_DIR)%')]
        private readonly string $dossier,
    ) {
    }

    /**
     * Contrôle un fichier SANS l'enregistrer (formulaire de déclaration : le ticket n'existe pas encore).
     * Un refus est journalisé (ENF-14) puis relancé.
     *
     * @throws RefusPieceJointe
     */
    public function controler(UploadedFile $fichier, Utilisateur $auteur, ?Ticket $ticket = null): string
    {
        try {
            if (null !== $ticket && $this->piecesJointes->compterPourTicket($ticket) >= self::MAX_PAR_TICKET) {
                throw new RefusPieceJointe(RefusPieceJointe::LIMITE);
            }

            return $this->verification->verifier($fichier);
        } catch (RefusPieceJointe $refus) {
            $this->journal->tracer(
                ActionAudit::UploadRefuse,
                $auteur,
                null !== $ticket ? 'ticket' : null,
                $ticket?->getId(),
                trim($refus->motif.' '.$refus->detail),
            );

            throw $refus;
        }
    }

    /**
     * Contrôle, ré-encode et enregistre une photo sur un ticket.
     *
     * @throws RefusPieceJointe     fichier refusé (journalisé)
     * @throws ActionTicketRefusee  le compte n'a pas le droit d'ajouter une photo à ce ticket
     */
    public function ajouter(Ticket $ticket, Utilisateur $auteur, UploadedFile $fichier): PieceJointe
    {
        // Même règle que pour commenter : voir le ticket, et le ticket n'est pas terminé
        if (!$this->regles->peutCommenter($auteur, $ticket)) {
            throw new ActionTicketRefusee('ticket.error.forbidden');
        }

        $type = $this->controler($fichier, $auteur, $ticket);

        try {
            $contenu = $this->reencodage->reencoder($fichier->getPathname(), $type);
            if (\strlen($contenu) > VerificationImage::TAILLE_MAX) {
                throw new RefusPieceJointe(RefusPieceJointe::TAILLE, 'après ré-encodage');
            }
        } catch (RefusPieceJointe $refus) {
            $this->journal->tracer(ActionAudit::UploadRefuse, $auteur, 'ticket', $ticket->getId(), trim($refus->motif.' '.$refus->detail));

            throw $refus;
        }

        // Nom aléatoire (256 bits) : impossible à deviner, et le nom d'origine n'est jamais utilisé sur le disque
        $nom = bin2hex(random_bytes(32)).(PieceJointe::TYPE_PNG === $type ? '.png' : '.jpg');
        $this->ecrire($nom, $contenu);

        $piece = new PieceJointe(
            $ticket,
            $auteur,
            $this->nomAffichable($fichier->getClientOriginalName()),
            $type,
            \strlen($contenu),
            $nom,
            hash('sha256', $contenu),
        );
        $this->entityManager->persist($piece);
        $this->entityManager->flush();

        $this->journal->tracer(ActionAudit::PieceJointeAjoutee, $auteur, 'ticket', $ticket->getId(), sprintf('pièce %d, %s, %d octets', $piece->getId(), $type, $piece->getTaille()));

        return $piece;
    }

    /** Chemin complet du fichier sur le disque, à partir du nom aléatoire enregistré en base. */
    public function cheminDe(PieceJointe $piece): string
    {
        // Le nom vient de la base, mais on vérifie quand même sa forme : jamais de « ../ » possible
        if (1 !== preg_match('/^[a-f0-9]{64}\.(jpg|png)$/', $piece->getChemin())) {
            throw new \RuntimeException('Nom de pièce jointe invalide.');
        }

        return rtrim($this->dossier, '/').'/'.$piece->getChemin();
    }

    private function ecrire(string $nom, string $contenu): void
    {
        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0750, true) && !is_dir($this->dossier)) {
            throw new \RuntimeException('Dossier des pièces jointes impossible à créer.');
        }

        $destination = rtrim($this->dossier, '/').'/'.$nom;
        if (false === file_put_contents($destination, $contenu, \LOCK_EX)) {
            throw new \RuntimeException('Pièce jointe impossible à enregistrer.');
        }
        chmod($destination, 0640); // lisible par le service, jamais exécutable
    }

    /** Nom d'origine, gardé pour l'affichage seulement : sans chemin, sans caractère de contrôle, 255 caractères au plus. */
    private function nomAffichable(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $nom);

        return '' === trim($nom) ? 'photo' : mb_substr($nom, 0, 255);
    }
}
