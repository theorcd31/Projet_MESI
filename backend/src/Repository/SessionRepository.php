<?php

namespace App\Repository;

use App\Entity\Session;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Session>
 */
class SessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Session::class);
    }

    /**
     * Recherche paginée.
     *
     * @param array{statuts?: list<string>, formation?: int, formateur?: Utilisateur, exclureBrouillons?: bool, ordre?: string} $criteres
     *
     * @return array{0: list<Session>, 1: int}
     */
    public function rechercher(array $criteres, int $offset, int $limite): array
    {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('f')
            ->join('s.formation', 'f');

        if (!empty($criteres['statuts'])) {
            $qb->andWhere('s.statut IN (:statuts)')->setParameter('statuts', $criteres['statuts']);
        }
        if (!empty($criteres['formation'])) {
            $qb->andWhere('f.id = :formation')->setParameter('formation', $criteres['formation']);
        }
        if (!empty($criteres['formateur'])) {
            $qb->andWhere(':formateur MEMBER OF s.formateurs')->setParameter('formateur', $criteres['formateur']);
        }
        if (!empty($criteres['exclureBrouillons'])) {
            $qb->andWhere('s.statut != :brouillon')->setParameter('brouillon', Session::BROUILLON);
        }
        if (!empty($criteres['aVenir'])) {
            $qb->andWhere('s.dateFin >= :aujourdhui')->setParameter('aujourdhui', new \DateTimeImmutable('today'), 'date_immutable');
        }
        $qb->orderBy('s.dateDebut', 'desc' === ($criteres['ordre'] ?? 'asc') ? 'DESC' : 'ASC')->addOrderBy('s.id', 'ASC');
        $qb->setFirstResult($offset)->setMaxResults($limite);

        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return [iterator_to_array($paginator->getIterator(), false), \count($paginator)];
    }

    /** @return list<Session> sessions à venir ouvertes ou complètes. */
    public function aVenir(int $limite): array
    {
        return $this->createQueryBuilder('s')
            ->addSelect('f')->join('s.formation', 'f')
            ->where('s.dateDebut >= :aujourdhui')
            ->andWhere('s.statut IN (:statuts)')
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'), 'date_immutable')
            ->setParameter('statuts', [Session::OUVERTE, Session::COMPLETE])
            ->orderBy('s.dateDebut', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()->getResult();
    }

    /** @return list<Session> */
    public function animeesPar(Utilisateur $formateur): array
    {
        return $this->createQueryBuilder('s')
            ->addSelect('f')->join('s.formation', 'f')
            ->where(':u MEMBER OF s.formateurs')->setParameter('u', $formateur)
            ->orderBy('s.dateDebut', 'ASC')
            ->getQuery()->getResult();
    }
}
