<?php

namespace App\Security\Voter;

use App\Entity\Entreprise;
use App\Entity\Role;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Matrice § 1.9 — Entreprises clientes : admin/responsable toutes, client la sienne (RG07).
 */
final class EntrepriseVoter extends Voter
{
    public const VOIR = 'ENTREPRISE_VOIR';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VOIR === $attribute && $subject instanceof Entreprise;
    }

    /** @param Entreprise $subject */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur) {
            return false;
        }

        return $u->hasRole(Role::ADMIN) || $u->hasRole(Role::RESPONSABLE)
            || ($u->hasRole(Role::CLIENT) && $u->getEntreprise()?->getId() === $subject->getId());
    }
}
