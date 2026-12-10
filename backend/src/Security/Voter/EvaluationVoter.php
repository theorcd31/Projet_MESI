<?php

namespace App\Security\Voter;

use App\Entity\Role;
use App\Entity\Session;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * RG04 / RG11 / RG12 : seule une personne ayant le rôle Formateur ET affectée à la session
 * peut saisir des évaluations, et uniquement après la date de fin de la session.
 * Aucune hiérarchie : l'administrateur ne peut pas saisir d'évaluation.
 */
final class EvaluationVoter extends Voter
{
    /** Formateur affecté à la session (RG11/RG12). */
    public const AFFECTE = 'EVALUATION_AFFECTE';
    /** Saisie autorisée : affecté + session terminée (RG04). */
    public const SAISIR = 'EVALUATION_SAISIR';
    /** Consultation de la grille (formateur affecté, responsable, admin). */
    public const CONSULTER = 'EVALUATION_CONSULTER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::AFFECTE, self::SAISIR, self::CONSULTER], true) && $subject instanceof Session;
    }

    /** @param Session $subject */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur) {
            return false;
        }
        $affecte = $u->hasRole(Role::FORMATEUR) && $subject->isAnimeePar($u);

        return match ($attribute) {
            self::AFFECTE => $affecte,
            self::SAISIR => $affecte && $subject->isTerminee() && \in_array($subject->getStatut(), [Session::EN_COURS, Session::CLOTUREE], true),
            self::CONSULTER => $affecte || $u->hasRole(Role::ADMIN) || $u->hasRole(Role::RESPONSABLE),
            default => false,
        };
    }
}
