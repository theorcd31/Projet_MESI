<?php

namespace App\Repository;

use App\Entity\Entreprise;
use App\Entity\Inscription;
use App\Entity\Session;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Inscription>
 */
class InscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Inscription::class);
    }

    /** Nombre de places occupées, lu en base (après pose du verrou). */
    public function compterPlacesOccupees(Session $session): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.session = :s')->andWhere('i.statut != :annulee')
            ->setParameter('s', $session)->setParameter('annulee', Inscription::ANNULEE)
            ->getQuery()->getSingleScalarResult();
    }

    /** @return list<Inscription> */
    public function pourApprenant(Utilisateur $u): array
    {
        return $this->avecSessionEtFormation()
            ->where('i.utilisateur = :u')->setParameter('u', $u)
            ->orderBy('s.dateDebut', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<Inscription> inscriptions confirmées d'une session, triées par nom. */
    public function confirmeesDeSession(Session $session): array
    {
        return $this->createQueryBuilder('i')
            ->addSelect('u')
            ->join('i.utilisateur', 'u')
            ->where('i.session = :s')->andWhere('i.statut = :c')
            ->setParameter('s', $session)->setParameter('c', Inscription::CONFIRMEE)
            ->orderBy('u.nom', 'ASC')->addOrderBy('u.prenom', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<Inscription> */
    public function pourEntreprise(Entreprise $e): array
    {
        return $this->avecSessionEtFormation()
            ->join('i.utilisateur', 'u')->addSelect('u')
            ->where('u.entreprise = :e')->setParameter('e', $e)
            ->orderBy('s.dateDebut', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<Inscription> */
    public function pourFormateur(Utilisateur $formateur): array
    {
        return $this->avecSessionEtFormation()
            ->join('s.formateurs', 'fo')
            ->where('fo = :f')->setParameter('f', $formateur)
            ->orderBy('s.dateDebut', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<Inscription> */
    public function toutes(): array
    {
        return $this->avecSessionEtFormation()->orderBy('s.dateDebut', 'DESC')->getQuery()->getResult();
    }

    /** @return list<array{mois: string, total: int}> */
    public function parMois(\DateTimeImmutable $depuis): array
    {
        $rows = $this->createQueryBuilder('i')
            ->select('i.dateInscription AS d')
            ->where('i.dateInscription >= :d')->setParameter('d', $depuis)
            ->getQuery()->getArrayResult();
        $parMois = [];
        for ($m = $depuis; $m <= new \DateTimeImmutable(); $m = $m->modify('first day of next month')) {
            $parMois[$m->format('Y-m')] = 0;
        }
        foreach ($rows as $r) {
            $cle = $r['d']->format('Y-m');
            if (isset($parMois[$cle])) {
                ++$parMois[$cle];
            }
        }

        return array_map(fn ($k, $v) => ['mois' => $k, 'total' => $v], array_keys($parMois), array_values($parMois));
    }

    private function avecSessionEtFormation(): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->addSelect('s', 'f')
            ->join('i.session', 's')
            ->join('s.formation', 'f');
    }
}
