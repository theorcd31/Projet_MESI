<?php

namespace App\Service;

use App\Entity\Competence;
use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Entity\Session;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Http\Presenter;
use App\Message\GenererCertificationMessage;
use App\Repository\InscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * CU-03 : grille d'évaluation, brouillon et validation (RG04, RG05, RG12, RG15).
 * Les contrôles d'autorisation (voter) sont faits en amont par le contrôleur.
 */
class EvaluationService
{
    public const DELAI_CORRECTION = '+30 days';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InscriptionRepository $inscriptions,
        private readonly Presenter $presenter,
        private readonly MessageBusInterface $bus,
        private readonly AuditLogger $audit,
    ) {
    }

    public function grille(Session $session): array
    {
        $competences = $session->getFormation()->getCompetences()->toArray();
        $lignes = [];
        $toutesValidees = true;
        $auMoinsUne = false;
        $premiereValidation = null;

        foreach ($this->inscriptions->confirmeesDeSession($session) as $inscription) {
            $evaluations = [];
            $absent = false === $inscription->getPresence();
            foreach ($competences as $c) {
                $e = $inscription->getEvaluationPour($c);
                if (null !== $e) {
                    $auMoinsUne = true;
                    $evaluations[] = $this->presenter->evaluation($e);
                    $absent = $absent || $e->isAbsent();
                    if ($e->isValidee()) {
                        $premiereValidation = null === $premiereValidation ? $e->getDateEvaluation() : min($premiereValidation, $e->getDateEvaluation());
                    }
                }
                if (null === $e || !$e->isValidee()) {
                    $toutesValidees = false;
                }
            }
            $lignes[] = [
                'inscription' => [
                    'id' => $inscription->getId(),
                    'statut' => $inscription->getStatut(),
                    'presence' => $inscription->getPresence(),
                    'tauxCompletion' => $inscription->getTauxCompletion(),
                ],
                'apprenant' => $this->presenter->utilisateurResume($inscription->getUtilisateur()),
                'absent' => $absent,
                'evaluations' => $evaluations,
                'certification' => $inscription->getCertificationValide() ? $this->presenter->certificationResume($inscription->getCertificationValide()) : null,
            ];
            if (!$competences) {
                $toutesValidees = false;
            }
        }

        $validee = $auMoinsUne && $toutesValidees && [] !== $lignes;

        return [
            'session' => $this->presenter->sessionResume($session),
            'competences' => array_values(array_map($this->presenter->competence(...), $competences)),
            'niveaux' => Evaluation::NIVEAUX,
            'validee' => $validee,
            'modifiableJusqua' => $validee && $premiereValidation ? Presenter::dateHeure($premiereValidation->modify(self::DELAI_CORRECTION)) : null,
            'lignes' => $lignes,
        ];
    }

    /**
     * Enregistre la grille. brouillon=true : sauvegarde sans traitement (contrôle des bornes seulement).
     * brouillon=false : contrôle de complétude, validation, taux de complétion, génération des documents.
     */
    public function enregistrer(Session $session, Utilisateur $formateur, array $payload): array
    {
        $brouillon = filter_var($payload['brouillon'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        $lignesRecues = $payload['lignes'] ?? null;
        if (!\is_array($lignesRecues)) {
            throw ApiProblemException::validation([['propertyPath' => 'lignes', 'message' => 'Le champ « lignes » doit être un tableau.']]);
        }

        $competences = [];
        foreach ($session->getFormation()->getCompetences() as $c) {
            $competences[$c->getId()] = $c;
        }
        $inscriptions = [];
        foreach ($this->inscriptions->confirmeesDeSession($session) as $i) {
            $inscriptions[$i->getId()] = $i;
        }

        $dejaValidee = $this->estValidee($inscriptions, $competences);
        if ($dejaValidee) {
            if ($brouillon) {
                throw ApiProblemException::conflit('Les évaluations de cette session sont déjà validées : une correction doit être enregistrée avec brouillon=false.');
            }
            $limite = $this->premiereValidation($inscriptions)?->modify(self::DELAI_CORRECTION);
            if (null !== $limite && $limite < new \DateTimeImmutable()) {
                throw ApiProblemException::interdit('La période de correction de 30 jours après validation est expirée.');
            }
        }

        // 1. Contrôle de forme, détaillé par champ (422).
        $violations = [];
        $saisie = []; // inscriptionId => ['absent' => bool, 'evaluations' => [competenceId => [...]]]
        foreach (array_values($lignesRecues) as $i => $ligne) {
            $chemin = "lignes[$i]";
            $idInscription = \is_array($ligne) ? ($ligne['inscriptionId'] ?? null) : null;
            if (!is_numeric($idInscription) || !isset($inscriptions[(int) $idInscription])) {
                $violations[] = ['propertyPath' => "$chemin.inscriptionId", 'message' => 'Inscription inconnue pour cette session.'];
                continue;
            }
            $absent = filter_var($ligne['absent'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $evals = [];
            foreach (array_values(\is_array($ligne['evaluations'] ?? null) ? $ligne['evaluations'] : []) as $j => $ev) {
                $cheminEv = "$chemin.evaluations[$j]";
                $idCompetence = \is_array($ev) ? ($ev['competenceId'] ?? null) : null;
                if (!is_numeric($idCompetence) || !isset($competences[(int) $idCompetence])) {
                    $violations[] = ['propertyPath' => "$cheminEv.competenceId", 'message' => 'Compétence non visée par cette formation.'];
                    continue;
                }
                $note = $ev['note'] ?? null;
                if ('' === $note) {
                    $note = null;
                }
                if (null !== $note && (!is_numeric($note) || (float) $note < 0 || (float) $note > 20)) {
                    $violations[] = ['propertyPath' => "$cheminEv.note", 'message' => 'La note doit être comprise entre 0 et 20.'];
                }
                $niveau = $ev['niveauAcquis'] ?? null;
                if ('' === $niveau) {
                    $niveau = null;
                }
                if (null !== $niveau && !\in_array($niveau, Evaluation::NIVEAUX, true)) {
                    $violations[] = ['propertyPath' => "$cheminEv.niveauAcquis", 'message' => 'Niveau inconnu (NON_ACQUIS, EN_COURS ou ACQUIS).'];
                }
                $commentaire = $ev['commentaire'] ?? null;
                if (null !== $commentaire && (!\is_string($commentaire) || mb_strlen($commentaire) > 1000)) {
                    $violations[] = ['propertyPath' => "$cheminEv.commentaire", 'message' => 'Commentaire invalide (1000 caractères maximum).'];
                }
                $evals[(int) $idCompetence] = [
                    'note' => is_numeric($note) ? (float) $note : null,
                    'niveauAcquis' => $niveau,
                    'commentaire' => \is_string($commentaire) && '' !== trim($commentaire) ? trim($commentaire) : null,
                    'chemin' => $cheminEv,
                ];
            }
            $saisie[(int) $idInscription] = ['absent' => $absent, 'evaluations' => $evals, 'chemin' => $chemin];
        }

        // 2. Complétude exigée à la validation (CU-03 étape 6).
        if (!$brouillon) {
            foreach ($inscriptions as $id => $inscription) {
                $ligne = $saisie[$id] ?? null;
                $absent = $ligne ? $ligne['absent'] : (false === $inscription->getPresence());
                if ($absent) {
                    continue;
                }
                foreach ($competences as $cid => $competence) {
                    $ev = $ligne['evaluations'][$cid] ?? null;
                    $existante = $inscription->getEvaluationPour($competence);
                    $note = $ev ? $ev['note'] : $existante?->getNote();
                    $niveau = $ev ? $ev['niveauAcquis'] : $existante?->getNiveauAcquis();
                    $base = $ev['chemin'] ?? sprintf('lignes[inscription=%d].evaluations[competence=%d]', $id, $cid);
                    if (null === $note) {
                        $violations[] = ['propertyPath' => "$base.note", 'message' => sprintf('Note manquante pour %s (%s).', $inscription->getUtilisateur()->getNomComplet(), $competence->getCode())];
                    }
                    if (null === $niveau) {
                        $violations[] = ['propertyPath' => "$base.niveauAcquis", 'message' => sprintf('Niveau manquant pour %s (%s).', $inscription->getUtilisateur()->getNomComplet(), $competence->getCode())];
                    }
                }
            }
        }

        if ($violations) {
            throw ApiProblemException::validation($violations, \count($violations).' erreur(s) dans la grille d\'évaluation.');
        }

        // 3. Écriture.
        $maintenant = new \DateTimeImmutable();
        foreach ($saisie as $id => $ligne) {
            $inscription = $inscriptions[$id];
            $inscription->setPresence(!$ligne['absent']);
            foreach ($competences as $cid => $competence) {
                $ev = $ligne['evaluations'][$cid] ?? null;
                $evaluation = $inscription->getEvaluationPour($competence);
                if (null === $ev && null === $evaluation && !$ligne['absent']) {
                    continue;
                }
                if (null === $evaluation) {
                    $evaluation = new Evaluation($inscription, $competence, $formateur);
                    $this->em->persist($evaluation);
                }
                $evaluation->setFormateur($formateur)->setAbsent($ligne['absent'])->setDateEvaluation($maintenant);
                if ($ligne['absent']) {
                    $evaluation->setNote(null)->setNiveauAcquis(null);
                } elseif (null !== $ev) {
                    $evaluation->setNote($ev['note'])->setNiveauAcquis($ev['niveauAcquis'])->setCommentaire($ev['commentaire']);
                }
            }
        }

        if (!$brouillon) {
            foreach ($inscriptions as $inscription) {
                $absent = false === $inscription->getPresence();
                if (!isset($saisie[$inscription->getId()]) && null === $inscription->getPresence()) {
                    $inscription->setPresence(true);
                }
                foreach ($competences as $competence) {
                    $evaluation = $inscription->getEvaluationPour($competence);
                    if (null === $evaluation) {
                        $evaluation = new Evaluation($inscription, $competence, $formateur);
                        $evaluation->setAbsent(true);
                        $this->em->persist($evaluation);
                    }
                    $evaluation->setValidee(true);
                    if ($absent) {
                        $evaluation->setAbsent(true)->setNote(null)->setNiveauAcquis(null);
                    }
                }
                $inscription->setTauxCompletion($absent ? 0 : 100);
            }
        }
        $this->em->flush();

        $this->audit->log(
            $brouillon ? AuditLogger::EVALUATION_BROUILLON : ($dejaValidee ? AuditLogger::EVALUATION_MODIFICATION : AuditLogger::EVALUATION_VALIDATION),
            ['session' => $session->getId(), 'lignes' => \count($saisie)],
            $formateur,
        );

        // 4. Génération des documents (asynchrone si un transport est configuré).
        if (!$brouillon) {
            foreach ($inscriptions as $inscription) {
                $this->bus->dispatch(new GenererCertificationMessage($inscription->getId()));
            }
        }

        return $this->grille($session);
    }

    /** @param array<int, Inscription> $inscriptions @param array<int, Competence> $competences */
    private function estValidee(array $inscriptions, array $competences): bool
    {
        if (!$inscriptions || !$competences) {
            return false;
        }
        foreach ($inscriptions as $inscription) {
            foreach ($competences as $c) {
                if (!$inscription->getEvaluationPour($c)?->isValidee()) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param array<int, Inscription> $inscriptions */
    private function premiereValidation(array $inscriptions): ?\DateTimeImmutable
    {
        $min = null;
        foreach ($inscriptions as $inscription) {
            foreach ($inscription->getEvaluations() as $e) {
                if ($e->isValidee()) {
                    $min = null === $min ? $e->getDateEvaluation() : min($min, $e->getDateEvaluation());
                }
            }
        }

        return $min;
    }
}
