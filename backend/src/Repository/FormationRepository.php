<?php

namespace App\Repository;

use App\Entity\Formation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Formation>
 */
class FormationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Formation::class);
    }

    /**
     * Catalogue paginé filtré (catégorie, modalité, recherche plein texte simple).
     *
     * @param array{categorie?: ?string, modalite?: ?string, q?: ?string, statuts?: list<string>} $filtres
     *
     * @return array{0: list<Formation>, 1: int}
     */
    public function rechercher(array $filtres, int $offset, int $limite): array
    {
        $qb = $this->createQueryBuilder('f');
        if (!empty($filtres['statuts'])) {
            $qb->andWhere('f.statut IN (:statuts)')->setParameter('statuts', $filtres['statuts']);
        }
        if (!empty($filtres['categorie'])) {
            $qb->andWhere('f.categorie = :categorie')->setParameter('categorie', $filtres['categorie']);
        }
        if (!empty($filtres['modalite'])) {
            $qb->andWhere('f.modalite = :modalite')->setParameter('modalite', $filtres['modalite']);
        }
        if (!empty($filtres['q'])) {
            $qb->andWhere('LOWER(f.intitule) LIKE :q OR LOWER(f.description) LIKE :q OR LOWER(f.categorie) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($filtres['q'])).'%');
        }
        $qb->orderBy('f.intitule', 'ASC')->setFirstResult($offset)->setMaxResults($limite);
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return [iterator_to_array($paginator->getIterator(), false), \count($paginator)];
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_column($this->createQueryBuilder('f')->select('DISTINCT f.categorie')->orderBy('f.categorie')->getQuery()->getArrayResult(), 'categorie');
    }
}
