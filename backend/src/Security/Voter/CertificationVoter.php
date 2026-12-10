<?php

namespace App\Security\Voter;

use App\Entity\Certification;
use App\Entity\Role;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Matrice § 1.9 — Attestations et certificats : l'apprenant (les siens), la gestion,
 * le formateur (ses sessions) et le client (périmètre RG07).
 */
final class CertificationVoter extends Voter
{
    public const TELECHARGER = 'CERTIFICATION_TELECHARGER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::TELECHARGER === $attribute && $subject instanceof Certification;
    }

    /** @param Certification $subject */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur) {
            return false;
        }
        $inscription = $subject->getInscription();

        return $inscription->getUtilisateur()->getId() === $u->getId()
            || $u->hasRole(Role::RESPONSABLE)
            || $u->hasRole(Role::ADMIN)
            || ($u->hasRole(Role::FORMATEUR) && $inscription->getSession()->isAnimeePar($u))
            || PerimetreEntreprise::couvre($u, $inscription->getUtilisateur());
    }
}
