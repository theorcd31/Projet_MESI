<?php

namespace App\Service;

use App\Entity\DemandeRgpd;
use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Entity\RefreshToken;
use App\Entity\Role;
use App\Entity\Satisfaction;
use App\Entity\Utilisateur;
use App\Repository\DemandeRgpdRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * RG06 / RG13 : anonymisation irréversible des données directement identifiantes.
 * Les agrégats (inscriptions, notes, taux) sont conservés sans lien avec la personne ;
 * les certifications émises sont conservées au titre de l'obligation légale.
 */
class AnonymisationService
{
    public const DUREE_INACTIVITE = '-3 years';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly DemandeRgpdRepository $demandes,
        private readonly AuditLogger $audit,
    ) {
    }

    public function anonymiser(Utilisateur $u, string $motif): void
    {
        if ($u->isAnonymise()) {
            return;
        }
        $id = $u->getId();
        $u->setNom('Anonyme')
            ->setPrenom('Utilisateur')
            ->setEmail(sprintf('anonyme-%d-%s@anonymise.invalid', $id, bin2hex(random_bytes(6))))
            ->setTelephone(null)
            ->setDateNaissance(null)
            ->setMotDePasseHash(bin2hex(random_bytes(32)))
            ->setActif(false)
            ->setAnonymise(true)
            ->setTentativesEchouees(0)
            ->setVerrouilleJusqua(null);

        // Textes libres susceptibles de contenir des données identifiantes.
        $this->em->createQueryBuilder()->update(Satisfaction::class, 's')->set('s.commentaire', ':vide')
            ->where('s.inscription IN (SELECT i.id FROM '.Inscription::class.' i WHERE i.utilisateur = :u)')
            ->setParameter('vide', null)->setParameter('u', $u)->getQuery()->execute();
        $this->em->createQueryBuilder()->update(Evaluation::class, 'e')->set('e.commentaire', ':vide')
            ->where('e.inscription IN (SELECT i2.id FROM '.Inscription::class.' i2 WHERE i2.utilisateur = :u)')
            ->setParameter('vide', null)->setParameter('u', $u)->getQuery()->execute();
        $this->em->createQueryBuilder()->delete(RefreshToken::class, 'r')->where('r.utilisateur = :u')
            ->setParameter('u', $u)->getQuery()->execute();

        $this->em->flush();
        $this->audit->log(AuditLogger::ANONYMISATION, ['utilisateur' => $id, 'motif' => $motif]);
    }

    /**
     * RG13 : apprenants sans activité depuis 3 ans (dernière connexion, création de compte
     * et dernière session suivie).
     *
     * @return list<Utilisateur>
     */
    public function inactifs(?\DateTimeImmutable $reference = null): array
    {
        $limite = ($reference ?? new \DateTimeImmutable())->modify(self::DUREE_INACTIVITE);

        return $this->utilisateurs->createQueryBuilder('u')
            ->join('u.role', 'r')
            ->where('r.code = :apprenant')->andWhere('u.anonymise = false')
            ->andWhere('u.dateCreation < :limite')
            ->andWhere('u.dateDerniereConnexion IS NULL OR u.dateDerniereConnexion < :limite')
            ->andWhere('NOT EXISTS (SELECT i.id FROM '.Inscription::class.' i JOIN i.session s WHERE i.utilisateur = u AND s.dateFin >= :limite)')
            ->setParameter('apprenant', Role::APPRENANT)
            ->setParameter('limite', $limite)
            ->getQuery()->getResult();
    }

    /**
     * Traite les demandes d'effacement ouvertes. Si des certifications ont été émises, la demande est
     * « partiellement refusée » : les documents sont conservés (obligation légale, 10 ans).
     *
     * @return list<DemandeRgpd>
     */
    public function traiterDemandesEffacement(): array
    {
        $traitees = [];
        foreach ($this->demandes->findBy(['type' => 'EFFACEMENT', 'statut' => DemandeRgpd::OUVERTE]) as $demande) {
            $u = $demande->getUtilisateur();
            $nbCertifications = (int) $this->em->createQuery('SELECT COUNT(c.id) FROM App\Entity\Certification c JOIN c.inscription i WHERE i.utilisateur = :u')
                ->setParameter('u', $u)->getSingleScalarResult();
            $this->anonymiser($u, 'demande_effacement');
            if ($nbCertifications > 0) {
                $demande->setStatut(DemandeRgpd::REFUSEE_PARTIELLEMENT)->setReponse(sprintf(
                    'Vos données d\'identification ont été anonymisées. %d certification(s) émise(s) sont conservées 10 ans au titre de l\'obligation légale de preuve de formation.',
                    $nbCertifications,
                ));
            } else {
                $demande->setStatut(DemandeRgpd::TRAITEE)->setReponse('Vos données personnelles ont été anonymisées de manière irréversible.');
            }
            $traitees[] = $demande;
        }
        $this->em->flush();

        return $traitees;
    }
}
