<?php

namespace App\Service;

use App\Entity\Certification;
use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Session;
use App\Entity\Utilisateur;
use App\Http\Presenter;
use App\Repository\InscriptionRepository;
use App\Repository\SessionRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Indicateurs du tableau de bord, adaptés au rôle de l'appelant (contrat § 6 « Payload GET /dashboard »).
 */
class DashboardService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InscriptionRepository $inscriptions,
        private readonly SessionRepository $sessions,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly Presenter $presenter,
    ) {
    }

    public function pour(Utilisateur $u): array
    {
        return ['role' => $u->getRoleCode()] + match ($u->getRoleCode()) {
            Role::APPRENANT => $this->apprenant($u),
            Role::FORMATEUR => $this->formateur($u),
            Role::CLIENT => $this->client($u),
            default => $this->gestion(),
        };
    }

    private function apprenant(Utilisateur $u): array
    {
        $inscriptions = array_filter($this->inscriptions->pourApprenant($u), fn (Inscription $i) => Inscription::ANNULEE !== $i->getStatut());
        $aujourdhui = new \DateTimeImmutable('today');

        // Progression par compétence : meilleur niveau validé obtenu.
        $progression = [];
        foreach ($inscriptions as $i) {
            foreach ($i->getSession()->getFormation()->getCompetences() as $c) {
                $e = $i->getEvaluationPour($c);
                $pourcentage = 0;
                if ($e && $e->isValidee() && !$e->isAbsent()) {
                    $pourcentage = match ($e->getNiveauAcquis()) {
                        Evaluation::ACQUIS => 100,
                        Evaluation::EN_COURS => 50,
                        default => 10,
                    };
                }
                $cle = $c->getId();
                if (!isset($progression[$cle]) || $progression[$cle]['pourcentage'] < $pourcentage) {
                    $progression[$cle] = ['competenceId' => $c->getId(), 'competence' => $c->getLibelle(), 'code' => $c->getCode(), 'pourcentage' => $pourcentage];
                }
            }
        }
        $acquises = \count(array_filter($progression, fn ($p) => 100 === $p['pourcentage']));
        $attestations = 0;
        foreach ($inscriptions as $i) {
            if ($i->getCertificationValide()) {
                ++$attestations;
            }
        }
        $prochaines = array_filter($inscriptions, fn (Inscription $i) => $i->getSession()->getDateFin() >= $aujourdhui && Inscription::CONFIRMEE === $i->getStatut()
            && !\in_array($i->getSession()->getStatut(), [Session::ANNULEE, Session::CLOTUREE, Session::ARCHIVEE], true));
        usort($prochaines, fn ($a, $b) => $a->getSession()->getDateDebut() <=> $b->getSession()->getDateDebut());

        return [
            'formationsSuivies' => \count($inscriptions),
            'tauxCompletion' => $this->moyenne(array_map(fn (Inscription $i) => $i->getTauxCompletion(), $inscriptions)),
            'competencesAcquises' => $acquises,
            'competencesTotal' => \count($progression),
            'attestations' => $attestations,
            'progression' => array_values($progression),
            'prochainesSessions' => array_values(array_map(fn (Inscription $i) => $this->presenter->sessionResume($i->getSession()) + ['inscriptionId' => $i->getId()], $prochaines)),
        ];
    }

    private function gestion(): array
    {
        $toutes = $this->inscriptions->toutes();
        $terminees = array_filter($toutes, fn (Inscription $i) => Inscription::CONFIRMEE === $i->getStatut()
            && \in_array($i->getSession()->getStatut(), [Session::CLOTUREE, Session::ARCHIVEE], true));
        $evaluees = array_filter($terminees, fn (Inscription $i) => null !== $i->getPresence());
        $presents = array_filter($evaluees, fn (Inscription $i) => true === $i->getPresence());
        $certifies = array_filter($presents, fn (Inscription $i) => Certification::CERTIFICAT === $i->getCertificationValide()?->getTypeDocument());

        $satisfaction = $this->em->createQuery('SELECT AVG(s.note) FROM App\Entity\Satisfaction s')->getSingleScalarResult();
        $aVenir = $this->sessions->aVenir(8);

        return [
            'tauxReussite' => $presents ? round(\count($certifies) * 100 / \count($presents), 1) : 0,
            'tauxCompletion' => $this->moyenne(array_map(fn (Inscription $i) => $i->getTauxCompletion(), $terminees)),
            'satisfactionMoyenne' => null !== $satisfaction ? round((float) $satisfaction, 2) : null,
            'sessionsEnCours' => $this->sessions->count(['statut' => Session::EN_COURS]),
            'sessionsOuvertes' => $this->sessions->count(['statut' => Session::OUVERTE]),
            'inscriptionsParMois' => $this->inscriptions->parMois((new \DateTimeImmutable('first day of this month'))->modify('-5 months')->setTime(0, 0)),
            'sessionsAVenir' => array_map(fn (Session $s) => $this->presenter->sessionResume($s) + [
                'tauxRemplissage' => $s->getCapacite() ? (int) round($s->getNbInscrits() * 100 / $s->getCapacite()) : 0,
            ], $aVenir),
        ];
    }

    private function formateur(Utilisateur $u): array
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $sessions = $this->sessions->animeesPar($u);
        $aVenir = array_filter($sessions, fn (Session $s) => $s->getDateFin() >= $aujourdhui && !\in_array($s->getStatut(), [Session::ANNULEE, Session::BROUILLON], true));
        usort($aVenir, fn ($a, $b) => $a->getDateDebut() <=> $b->getDateDebut());

        $aEvaluer = [];
        $apprenants = [];
        foreach ($sessions as $s) {
            foreach ($s->getInscriptions() as $i) {
                if (Inscription::CONFIRMEE === $i->getStatut()) {
                    $apprenants[$i->getUtilisateur()->getId()] = true;
                }
            }
            if ($s->isTerminee() && \in_array($s->getStatut(), [Session::EN_COURS, Session::CLOTUREE], true) && !$this->sessionEvaluee($s)) {
                $aEvaluer[] = $this->presenter->sessionResume($s);
            }
        }

        return [
            'sessionsAVenir' => array_values(array_map(fn (Session $s) => $this->presenter->sessionResume($s), $aVenir)),
            'sessionsAEvaluer' => $aEvaluer,
            'nbApprenants' => \count($apprenants),
        ];
    }

    private function client(Utilisateur $u): array
    {
        $entreprise = $u->getEntreprise();
        if (null === $entreprise) {
            return ['salaries' => 0, 'tauxCompletion' => 0, 'competencesValidees' => 0, 'inscriptionsEnCours' => 0];
        }
        $inscriptions = array_filter($this->inscriptions->pourEntreprise($entreprise), fn (Inscription $i) => Inscription::ANNULEE !== $i->getStatut());
        $validees = 0;
        foreach ($inscriptions as $i) {
            foreach ($i->getEvaluations() as $e) {
                if ($e->isValidee() && Evaluation::ACQUIS === $e->getNiveauAcquis()) {
                    ++$validees;
                }
            }
        }
        $terminees = array_filter($inscriptions, fn (Inscription $i) => \in_array($i->getSession()->getStatut(), [Session::CLOTUREE, Session::ARCHIVEE], true));
        $enCours = array_filter($inscriptions, fn (Inscription $i) => \in_array($i->getSession()->getStatut(), [Session::OUVERTE, Session::COMPLETE, Session::EN_COURS], true));

        return [
            'entreprise' => $this->presenter->entrepriseResume($entreprise),
            'salaries' => $this->utilisateurs->compterSalaries($entreprise),
            'tauxCompletion' => $this->moyenne(array_map(fn (Inscription $i) => $i->getTauxCompletion(), $terminees)),
            'competencesValidees' => $validees,
            'inscriptionsEnCours' => \count($enCours),
        ];
    }

    public function sessionEvaluee(Session $s): bool
    {
        $competences = $s->getFormation()->getCompetences();
        $auMoinsUne = false;
        foreach ($s->getInscriptions() as $i) {
            if (Inscription::CONFIRMEE !== $i->getStatut()) {
                continue;
            }
            $auMoinsUne = true;
            foreach ($competences as $c) {
                if (!$i->getEvaluationPour($c)?->isValidee()) {
                    return false;
                }
            }
        }

        return $auMoinsUne;
    }

    private function moyenne(array $valeurs): float
    {
        return $valeurs ? round(array_sum($valeurs) / \count($valeurs), 1) : 0;
    }
}
