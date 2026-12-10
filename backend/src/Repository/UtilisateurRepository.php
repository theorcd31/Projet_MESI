<?php

namespace App\Repository;

use App\Entity\Entreprise;
use App\Entity\Role;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    /** RG07 : apprenants rattachés à l'entreprise. @return list<Utilisateur> */
    public function salaries(Entreprise $e): array
    {
        return $this->createQueryBuilder('u')
            ->join('u.role', 'r')
            ->where('u.entreprise = :e')->andWhere('r.code = :apprenant')->andWhere('u.anonymise = false')
            ->setParameter('e', $e)->setParameter('apprenant', Role::APPRENANT)
            ->orderBy('u.nom', 'ASC')->addOrderBy('u.prenom', 'ASC')
            ->getQuery()->getResult();
    }

    public function compterSalaries(Entreprise $e): int
    {
        return \count($this->salaries($e));
    }

    /** @return list<Utilisateur> */
    public function apprenants(): array
    {
        return $this->createQueryBuilder('u')
            ->join('u.role', 'r')
            ->where('r.code = :apprenant')->andWhere('u.anonymise = false')
            ->setParameter('apprenant', Role::APPRENANT)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Liste d'administration paginée.
     *
     * @return array{0: list<Utilisateur>, 1: int}
     */
    public function rechercher(?string $q, ?string $role, ?int $entreprise, int $offset, int $limite): array
    {
        $qb = $this->createQueryBuilder('u')->addSelect('r')->join('u.role', 'r')->leftJoin('u.entreprise', 'e')->addSelect('e');
        if ($q) {
            $qb->andWhere('LOWER(u.nom) LIKE :q OR LOWER(u.prenom) LIKE :q OR LOWER(u.email) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }
        if ($role) {
            $qb->andWhere('r.code = :role')->setParameter('role', $role);
        }
        if ($entreprise) {
            $qb->andWhere('e.id = :ent')->setParameter('ent', $entreprise);
        }
        $qb->orderBy('u.nom', 'ASC')->addOrderBy('u.prenom', 'ASC')->setFirstResult($offset)->setMaxResults($limite);
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return [iterator_to_array($paginator->getIterator(), false), \count($paginator)];
    }
}
