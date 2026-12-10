<?php

namespace App\ApiPlatform;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Entreprise;
use App\Entity\Role;
use App\Entity\Utilisateur;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * RG07 : filtre Doctrine appliqué à la collection /entreprises — un client entreprise
 * ne voit que la sienne.
 */
final class EntreprisePerimetreExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (Entreprise::class !== $resourceClass) {
            return;
        }
        $u = $this->security->getUser();
        if ($u instanceof Utilisateur && $u->hasRole(Role::CLIENT)) {
            $alias = $queryBuilder->getRootAliases()[0];
            $param = $queryNameGenerator->generateParameterName('entreprise');
            $queryBuilder->andWhere(sprintf('%s.id = :%s', $alias, $param))->setParameter($param, $u->getEntreprise()?->getId() ?? 0);
        }
    }
}
