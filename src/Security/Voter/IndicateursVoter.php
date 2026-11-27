<?php

namespace App\Security\Voter;

use App\Entity\Utilisateur;
use App\Enum\Role;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Tableau de bord des indicateurs (US07, US21), selon la matrice du CdC §2.1, ligne « Tableau de bord et exports » :
 * Technicien « Lecture », Administrateur « Lecture », Direction « Lecture + export », Utilisateur « Non ».
 *
 * @extends Voter<string, null>
 */
final class IndicateursVoter extends Voter
{
    public const VOIR = 'INDICATEURS_VOIR';
    public const EXPORTER = 'INDICATEURS_EXPORTER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return null === $subject && \in_array($attribute, [self::VOIR, self::EXPORTER], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $compte = $token->getUser();
        if (!$compte instanceof Utilisateur || $token instanceof TwoFactorTokenInterface || !$compte->isActif() || $compte->doitEnrolerTotp()) {
            return false;
        }

        return match ($attribute) {
            self::VOIR => \in_array($compte->getRole(), [Role::Technicien, Role::Admin, Role::Direction], true),
            // Seule la Direction exporte (CdC §2.1) : les chiffres quittent alors l'application
            self::EXPORTER => Role::Direction === $compte->getRole(),
            default => false,
        };
    }
}
