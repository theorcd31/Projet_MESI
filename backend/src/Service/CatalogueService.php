<?php

namespace App\Service;

use App\Entity\Competence;
use App\Entity\Formation;
use App\Entity\Session;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Repository\CompetenceRepository;
use App\Repository\FormationRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Gestion du catalogue (formations, sessions) et des transitions du cycle de vie des sessions.
 */
class CatalogueService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FormationRepository $formations,
        private readonly CompetenceRepository $competences,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly ValidatorInterface $validator,
        private readonly WorkflowInterface $sessionStateMachine,
        private readonly AuditLogger $audit,
    ) {
    }

    // --- Formations ----------------------------------------------------------

    public function enregistrerFormation(Formation $f, array $data, bool $creation): Formation
    {
        $violations = [];
        foreach (['intitule', 'description', 'modalite', 'prerequis', 'statut', 'categorie'] as $champ) {
            if (\array_key_exists($champ, $data)) {
                if (null !== $data[$champ] && !\is_string($data[$champ])) {
                    $violations[] = ['propertyPath' => $champ, 'message' => 'Valeur texte attendue.'];
                    continue;
                }
                $setter = 'set'.ucfirst($champ);
                'prerequis' === $champ ? $f->setPrerequis($data[$champ]) : $f->$setter((string) $data[$champ]);
            }
        }
        if (\array_key_exists('dureeHeures', $data)) {
            is_numeric($data['dureeHeures']) ? $f->setDureeHeures((int) $data['dureeHeures']) : $violations[] = ['propertyPath' => 'dureeHeures', 'message' => 'Nombre entier attendu.'];
        }
        if (\array_key_exists('prixHt', $data)) {
            is_numeric($data['prixHt']) ? $f->setPrixHt($data['prixHt']) : $violations[] = ['propertyPath' => 'prixHt', 'message' => 'Montant numérique attendu.'];
        }
        if (\array_key_exists('competences', $data)) {
            if (!\is_array($data['competences'])) {
                $violations[] = ['propertyPath' => 'competences', 'message' => 'Liste de compétences attendue.'];
            } else {
                $f->clearCompetences();
                foreach ($data['competences'] as $k => $ref) {
                    $c = ($id = self::id($ref)) ? $this->competences->find($id) : null;
                    $c instanceof Competence ? $f->addCompetence($c) : $violations[] = ['propertyPath' => "competences[$k]", 'message' => 'Compétence inconnue.'];
                }
            }
        }
        $this->validerOuEchouer($f, $violations);
        if ($creation) {
            $this->em->persist($f);
        }
        $this->em->flush();

        return $f;
    }

    // --- Sessions ------------------------------------------------------------

    public function enregistrerSession(Session $s, array $data, bool $creation): Session
    {
        $violations = [];
        if (\array_key_exists('formation', $data)) {
            $f = ($id = self::id($data['formation'])) ? $this->formations->find($id) : null;
            $f ? $s->setFormation($f) : $violations[] = ['propertyPath' => 'formation', 'message' => 'Formation inconnue.'];
        }
        foreach (['dateDebut', 'dateFin'] as $champ) {
            if (\array_key_exists($champ, $data)) {
                $d = \is_string($data[$champ]) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($data[$champ], 0, 10)) : false;
                $d ? $s->{'set'.ucfirst($champ)}($d) : $violations[] = ['propertyPath' => $champ, 'message' => 'Date invalide (format attendu AAAA-MM-JJ).'];
            }
        }
        if (\array_key_exists('capacite', $data)) {
            if (!is_numeric($data['capacite'])) {
                $violations[] = ['propertyPath' => 'capacite', 'message' => 'Nombre entier attendu.'];
            } elseif (!$creation && (int) $data['capacite'] < $s->getNbInscrits()) {
                $violations[] = ['propertyPath' => 'capacite', 'message' => sprintf('La capacité ne peut pas être inférieure au nombre d\'inscrits (%d).', $s->getNbInscrits())];
            } else {
                $s->setCapacite((int) $data['capacite']);
            }
        }
        foreach (['lieu', 'modalite'] as $champ) {
            if (\array_key_exists($champ, $data)) {
                \is_string($data[$champ]) ? $s->{'set'.ucfirst($champ)}($data[$champ]) : $violations[] = ['propertyPath' => $champ, 'message' => 'Valeur texte attendue.'];
            }
        }
        if (\array_key_exists('formateurs', $data)) {
            if (!\is_array($data['formateurs'])) {
                $violations[] = ['propertyPath' => 'formateurs', 'message' => 'Liste de formateurs attendue.'];
            } else {
                $s->clearFormateurs();
                foreach ($data['formateurs'] as $k => $ref) {
                    $u = ($id = self::id($ref)) ? $this->utilisateurs->find($id) : null;
                    $u instanceof Utilisateur ? $s->addFormateur($u) : $violations[] = ['propertyPath' => "formateurs[$k]", 'message' => 'Utilisateur inconnu.'];
                }
            }
        }
        if (\array_key_exists('statut', $data) && $data['statut'] !== $s->getStatut() && !$creation) {
            throw ApiProblemException::conflit('Le statut se modifie via POST /sessions/{id}/transitions/{transition}.');
        }
        if (!$creation && \in_array($s->getStatut(), [Session::ARCHIVEE, Session::ANNULEE], true)) {
            throw ApiProblemException::conflit('Une session archivée ou annulée n\'est plus modifiable.');
        }

        $this->validerOuEchouer($s, $violations);
        if ($creation) {
            $s->setStatut(Session::BROUILLON);
            $this->em->persist($s);
        }
        $this->em->flush();

        return $s;
    }

    /** Applique une transition du workflow ; 409 si elle est impossible (avec la raison). */
    public function appliquerTransition(Session $s, string $transition): Session
    {
        $definition = $this->sessionStateMachine->getDefinition();
        $noms = array_unique(array_map(fn ($t) => $t->getName(), $definition->getTransitions()));
        if (!\in_array($transition, $noms, true)) {
            throw ApiProblemException::introuvable(sprintf('Transition inconnue « %s » (attendu : %s).', $transition, implode(', ', $noms)));
        }
        $blocage = $this->sessionStateMachine->buildTransitionBlockerList($s, $transition);
        if (!$blocage->isEmpty()) {
            $raisons = [];
            foreach ($blocage as $b) {
                $raisons[] = str_contains($b->getMessage(), 'marking') ? sprintf('Transition « %s » impossible depuis le statut %s.', $transition, $s->getStatut()) : $b->getMessage();
            }
            throw ApiProblemException::conflit(implode(' ', array_unique($raisons)));
        }
        $avant = $s->getStatut();
        $this->sessionStateMachine->apply($s, $transition);
        $this->em->flush();
        $this->audit->log(AuditLogger::TRANSITION_SESSION, ['session' => $s->getId(), 'transition' => $transition, 'de' => $avant, 'vers' => $s->getStatut()]);

        return $s;
    }

    private function validerOuEchouer(object $entite, array $violations): void
    {
        foreach ($this->validator->validate($entite) as $v) {
            $violations[] = ['propertyPath' => $v->getPropertyPath(), 'message' => (string) $v->getMessage()];
        }
        if ($violations) {
            $this->em->clear(); // abandonne les modifications en mémoire
            throw ApiProblemException::validation($violations, implode("\n", array_map(fn ($v) => $v['propertyPath'].': '.$v['message'], $violations)));
        }
    }

    private static function id(mixed $valeur): ?int
    {
        if (\is_int($valeur)) {
            return $valeur;
        }
        if (\is_array($valeur) && isset($valeur['id'])) {
            return (int) $valeur['id'];
        }
        if (\is_string($valeur) && preg_match('#(\d+)$#', $valeur, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
