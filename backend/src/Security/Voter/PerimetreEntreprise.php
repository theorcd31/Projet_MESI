<?php

namespace App\Security\Voter;

use App\Entity\Role;
use App\Entity\Utilisateur;

/**
 * RG07 : un client entreprise ne voit que les apprenants rattachés à SON entreprise.
 */
final class PerimetreEntreprise
{
    public static function couvre(Utilisateur $client, Utilisateur $cible): bool
    {
        return $client->hasRole(Role::CLIENT)
            && null !== $client->getEntreprise()
            && null !== $cible->getEntreprise()
            && $client->getEntreprise()->getId() === $cible->getEntreprise()->getId();
    }
}
