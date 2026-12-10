<?php

namespace App\Security\Voter;

use App\Entity\Role;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * RG16 : export autorisé selon la matrice ; le périmètre est ensuite appliqué par ExportService.
 * Sujet = type d'export ('inscriptions' ou 'salaries').
 */
final class ExportVoter extends Voter
{
    public const EXPORTER = 'EXPORTER';

    private const DROITS = [
        'inscriptions' => [Role::ADMIN, Role::RESPONSABLE, Role::FORMATEUR, Role::CLIENT],
        'salaries' => [Role::ADMIN, Role::RESPONSABLE, Role::CLIENT],
    ];

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EXPORTER === $attribute && \is_string($subject);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $u = $token->getUser();
        if (!$u instanceof Utilisateur || !isset(self::DROITS[$subject])) {
            return false;
        }
        if ($u->hasRole(Role::CLIENT) && null === $u->getEntreprise()) {
            return false;
        }

        return \in_array($u->getRoleCode(), self::DROITS[$subject], true);
    }
}
