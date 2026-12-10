<?php

namespace App\Security\Voter;

use App\Entity\Role;
use App\Entity\Session;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Matrice § 1.9 — Sessions : CRUD admin/responsable, lecture pour les autres selon le périmètre.
 */
final class SessionVoter extends Voter
{
    public const VOIR = 'SESSION_VOIR';
    public const GERER = 'SESSION_GERER';
    public const INSCRIRE = 'SESSION_INSCRIRE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::GERER, self::INSCRIRE], true)
            && (null === $subject || $subject instanceof Session);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur) {
            return false;
        }
        $gestion = $u->hasRole(Role::ADMIN) || $u->hasRole(Role::RESPONSABLE);

        return match ($attribute) {
            self::GERER => $gestion,
            // Les brouillons ne sont visibles que par la gestion et les formateurs affectés.
            self::VOIR => $gestion || !$subject instanceof Session || Session::BROUILLON !== $subject->getStatut() || $subject->isAnimeePar($u),
            self::INSCRIRE => $gestion || $u->hasRole(Role::APPRENANT) || $u->hasRole(Role::CLIENT),
            default => false,
        };
    }
}
