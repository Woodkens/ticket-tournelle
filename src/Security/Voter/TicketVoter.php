<?php

namespace App\Security\Voter;

use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Ticket\ReglesTickets;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Contrôle d'accès aux tickets (CdC §2.1, R1 §3.2, D-27).
 *
 * Être connecté ne suffit pas : pour chaque demande, on vérifie le droit de CE compte sur CE ticket.
 * C'est la protection contre l'IDOR : changer le numéro dans l'adresse (/tickets/42 -> /tickets/43)
 * ne donne rien, car la vérification est faite ici, côté serveur, et pas dans les liens affichés.
 *
 * Le Voter ne contient aucune règle : il pose la question à ReglesTickets. Tout ce qui n'est pas
 * explicitement permis est refusé (Symfony renvoie alors une erreur 403, journalisée).
 *
 * @extends Voter<string, Ticket|null>
 */
final class TicketVoter extends Voter
{
    // Sans ticket
    public const DECLARER = 'TICKET_DECLARER';
    public const FILE = 'TICKET_FILE';
    // Sur un ticket précis
    public const VOIR = 'TICKET_VOIR';
    public const COMMENTER = 'TICKET_COMMENTER';
    public const COMMENTER_EN_INTERNE = 'TICKET_COMMENTER_EN_INTERNE';
    public const JOINDRE = 'TICKET_JOINDRE';
    public const PRENDRE = 'TICKET_PRENDRE';
    public const REPRENDRE = 'TICKET_REPRENDRE';
    public const AFFECTER = 'TICKET_AFFECTER';
    public const CHANGER_STATUT = 'TICKET_CHANGER_STATUT';
    public const CHANGER_PRIORITE = 'TICKET_CHANGER_PRIORITE';
    public const ANNULER = 'TICKET_ANNULER';
    public const CONFIRMER = 'TICKET_CONFIRMER';
    public const ROUVRIR = 'TICKET_ROUVRIR';

    private const SANS_TICKET = [self::DECLARER, self::FILE];
    private const SUR_UN_TICKET = [
        self::VOIR, self::COMMENTER, self::COMMENTER_EN_INTERNE, self::JOINDRE, self::PRENDRE, self::REPRENDRE, self::AFFECTER,
        self::CHANGER_STATUT, self::CHANGER_PRIORITE, self::ANNULER, self::CONFIRMER, self::ROUVRIR,
    ];

    public function __construct(
        private readonly ReglesTickets $regles,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (null === $subject && \in_array($attribute, self::SANS_TICKET, true))
            || ($subject instanceof Ticket && \in_array($attribute, self::SUR_UN_TICKET, true));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $compte = $token->getUser();

        // Personne de connecté, compte désactivé, code TOTP pas encore saisi, ou administrateur
        // qui n'a pas terminé son enrôlement : aucun droit sur les tickets.
        if (!$compte instanceof Utilisateur
            || $token instanceof TwoFactorTokenInterface
            || !$compte->isActif()
            || $compte->doitEnrolerTotp()
        ) {
            return false;
        }

        if (null === $subject) {
            return match ($attribute) {
                self::DECLARER => $this->regles->peutDeclarer($compte),
                self::FILE => $this->regles->peutVoirLaFile($compte),
                default => false,
            };
        }

        return match ($attribute) {
            self::VOIR => $this->regles->peutVoir($compte, $subject),
            self::COMMENTER => $this->regles->peutCommenter($compte, $subject),
            self::COMMENTER_EN_INTERNE => $this->regles->peutCommenterEnInterne($compte, $subject),
            // Ajouter une photo : même règle qu'un commentaire public (voir le ticket, ticket pas terminé)
            self::JOINDRE => $this->regles->peutCommenter($compte, $subject),
            self::PRENDRE => $this->regles->peutPrendre($compte, $subject),
            self::REPRENDRE => $this->regles->peutReprendre($compte, $subject),
            self::AFFECTER => $this->regles->peutAffecter($compte, $subject),
            self::CHANGER_STATUT => [] !== $this->regles->statutsPossibles($compte, $subject),
            self::CHANGER_PRIORITE => $this->regles->peutChangerLaPriorite($compte, $subject),
            self::ANNULER => $this->regles->peutAnnuler($compte, $subject),
            self::CONFIRMER => $this->regles->peutConfirmer($compte, $subject),
            self::ROUVRIR => $this->regles->peutRouvrir($compte, $subject),
            default => false,
        };
    }
}
