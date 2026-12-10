<?php

namespace App\Security\Voter;

use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Matrice § 1.9 — Inscriptions et enquêtes de satisfaction.
 */
final class InscriptionVoter extends Voter
{
    public const VOIR = 'INSCRIPTION_VOIR';
    public const ANNULER = 'INSCRIPTION_ANNULER';
    public const REPONDRE_SATISFACTION = 'SATISFACTION_REPONDRE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::ANNULER, self::REPONDRE_SATISFACTION], true) && $subject instanceof Inscription;
    }

    /** @param Inscription $subject */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur) {
            return false;
        }
        $proprietaire = $subject->getUtilisateur()->getId() === $u->getId();
        $gestion = $u->hasRole(Role::ADMIN) || $u->hasRole(Role::RESPONSABLE);

        return match ($attribute) {
            self::VOIR => $gestion || $proprietaire
                || ($u->hasRole(Role::FORMATEUR) && $subject->getSession()->isAnimeePar($u))
                || (PerimetreEntreprise::couvre($u, $subject->getUtilisateur())),
            self::ANNULER => $gestion || ($proprietaire && $u->hasRole(Role::APPRENANT)),
            self::REPONDRE_SATISFACTION => $proprietaire && $u->hasRole(Role::APPRENANT),
            default => false,
        };
    }
}
