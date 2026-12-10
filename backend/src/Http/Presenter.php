<?php

namespace App\Http;

use App\Entity\Certification;
use App\Entity\Competence;
use App\Entity\Entreprise;
use App\Entity\Evaluation;
use App\Entity\Formation;
use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Satisfaction;
use App\Entity\Session;
use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Construit les représentations JSON exposées par l'API (contrat PROJET.md § 6).
 * Centraliser ici évite toute fuite de champ interne (hash, jetons, chemins de stockage…).
 */
class Presenter
{
    public function __construct(
        private readonly WorkflowInterface $sessionStateMachine,
        private readonly Security $security,
    ) {
    }

    public static function date(?\DateTimeInterface $d): ?string
    {
        return $d?->format('Y-m-d');
    }

    public static function dateHeure(?\DateTimeInterface $d): ?string
    {
        return $d?->format(\DateTimeInterface::ATOM);
    }

    public function utilisateur(Utilisateur $u): array
    {
        return [
            'id' => $u->getId(),
            'nom' => $u->getNom(),
            'prenom' => $u->getPrenom(),
            'email' => $u->getEmail(),
            'role' => $u->getRoleCode(),
            'roleLibelle' => $u->getRole()?->getLibelle(),
            'telephone' => $u->getTelephone(),
            'dateNaissance' => self::date($u->getDateNaissance()),
            'entreprise' => $u->getEntreprise() ? $this->entrepriseResume($u->getEntreprise()) : null,
        ];
    }

    /** Vue administrateur : ajoute l'état du compte. */
    public function utilisateurAdmin(Utilisateur $u): array
    {
        return $this->utilisateur($u) + [
            'actif' => $u->isActif(),
            'anonymise' => $u->isAnonymise(),
            'verrouille' => $u->isVerrouille(),
            'tentativesEchouees' => $u->getTentativesEchouees(),
            'dateCreation' => self::dateHeure($u->getDateCreation()),
            'dateDerniereConnexion' => self::dateHeure($u->getDateDerniereConnexion()),
        ];
    }

    public function utilisateurResume(Utilisateur $u): array
    {
        return ['id' => $u->getId(), 'nom' => $u->getNom(), 'prenom' => $u->getPrenom(), 'email' => $u->getEmail()];
    }

    public function entrepriseResume(Entreprise $e): array
    {
        return ['id' => $e->getId(), 'raisonSociale' => $e->getRaisonSociale()];
    }

    public function competence(Competence $c): array
    {
        return [
            'id' => $c->getId(),
            'code' => $c->getCode(),
            'libelle' => $c->getLibelle(),
            'description' => $c->getDescription(),
            'typeReferentiel' => $c->getTypeReferentiel(),
        ];
    }

    public function formationResume(Formation $f): array
    {
        return [
            'id' => $f->getId(),
            'intitule' => $f->getIntitule(),
            'categorie' => $f->getCategorie(),
            'dureeHeures' => $f->getDureeHeures(),
            'modalite' => $f->getModalite(),
            'prixHt' => (float) $f->getPrixHt(),
        ];
    }

    public function formation(Formation $f): array
    {
        return $this->formationResume($f) + [
            'description' => $f->getDescription(),
            'prerequis' => $f->getPrerequis(),
            'statut' => $f->getStatut(),
            'dateCreation' => self::dateHeure($f->getDateCreation()),
            'competences' => array_values(array_map($this->competence(...), $f->getCompetences()->toArray())),
        ];
    }

    /** Élément du catalogue : formation + prochaine session ouverte. */
    public function formationCatalogue(Formation $f): array
    {
        $prochaine = self::prochaineSession($f);

        return $this->formation($f) + [
            'prochaineSession' => $prochaine ? $this->sessionResume($prochaine, false) : null,
            'nbSessionsOuvertes' => \count(self::sessionsOuvertes($f)),
        ];
    }

    /** Détail : formation + compétences + sessions ouvertes. */
    public function formationDetail(Formation $f): array
    {
        return $this->formationCatalogue($f) + [
            'sessions' => array_map(fn (Session $s) => $this->sessionResume($s, false), self::sessionsOuvertes($f)),
        ];
    }

    /** @return list<Session> sessions à venir ouvertes à l'inscription (ou complètes). */
    public static function sessionsOuvertes(Formation $f): array
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $liste = array_filter(
            $f->getSessions()->toArray(),
            fn (Session $s) => \in_array($s->getStatut(), [Session::OUVERTE, Session::COMPLETE], true) && $s->getDateDebut() >= $aujourdhui,
        );
        usort($liste, fn (Session $a, Session $b) => $a->getDateDebut() <=> $b->getDateDebut());

        return array_values($liste);
    }

    public static function prochaineSession(Formation $f): ?Session
    {
        $ouvertes = self::sessionsOuvertes($f);
        foreach ($ouvertes as $s) {
            if (Session::OUVERTE === $s->getStatut()) {
                return $s;
            }
        }

        return $ouvertes[0] ?? null;
    }

    public function sessionResume(Session $s, bool $avecFormation = true): array
    {
        $data = [
            'id' => $s->getId(),
            'dateDebut' => self::date($s->getDateDebut()),
            'dateFin' => self::date($s->getDateFin()),
            'capacite' => $s->getCapacite(),
            'placesRestantes' => $s->getPlacesRestantes(),
            'nbInscrits' => $s->getNbInscrits(),
            'lieu' => $s->getLieu(),
            'modalite' => $s->getModalite(),
            'statut' => $s->getStatut(),
            'formateurs' => array_values(array_map(
                fn (Utilisateur $u) => ['id' => $u->getId(), 'nom' => $u->getNom(), 'prenom' => $u->getPrenom()],
                $s->getFormateurs()->toArray(),
            )),
        ];
        if ($avecFormation) {
            $data = ['id' => $s->getId(), 'formation' => $this->formationResume($s->getFormation())] + $data;
        }

        return $data;
    }

    public function sessionDetail(Session $s): array
    {
        $data = $this->sessionResume($s);
        $data['formation'] = $this->formation($s->getFormation());
        if ($this->security->isGranted(Role::ADMIN) || $this->security->isGranted(Role::RESPONSABLE)) {
            $data['transitionsDisponibles'] = $this->transitions($s);
        }

        return $data;
    }

    /** @return list<string> transitions du workflow actuellement applicables (gardes comprises). */
    public function transitions(Session $s): array
    {
        return array_values(array_unique(array_map(fn ($t) => $t->getName(), $this->sessionStateMachine->getEnabledTransitions($s))));
    }

    public function satisfaction(Satisfaction $s): array
    {
        return [
            'id' => $s->getId(),
            'note' => $s->getNote(),
            'commentaire' => $s->getCommentaire(),
            'dateReponse' => self::dateHeure($s->getDateReponse()),
        ];
    }

    public function inscription(Inscription $i): array
    {
        $certif = $i->getCertificationValide();

        return [
            'id' => $i->getId(),
            'dateInscription' => self::dateHeure($i->getDateInscription()),
            'statut' => $i->getStatut(),
            'tauxCompletion' => $i->getTauxCompletion(),
            'presence' => $i->getPresence(),
            'session' => $this->sessionResume($i->getSession()),
            'apprenant' => $this->utilisateurResume($i->getUtilisateur()),
            'satisfaction' => $i->getSatisfaction() ? $this->satisfaction($i->getSatisfaction()) : null,
            'certification' => $certif ? $this->certificationResume($certif) : null,
        ];
    }

    public function certificationResume(Certification $c): array
    {
        return [
            'id' => $c->getId(),
            'numero' => $c->getNumero(),
            'typeDocument' => $c->getTypeDocument(),
            'dateObtention' => self::date($c->getDateObtention()),
            'dateExpiration' => self::date($c->getDateExpiration()),
            'statut' => $c->getStatut(),
        ];
    }

    public function certification(Certification $c): array
    {
        $i = $c->getInscription();
        $s = $i->getSession();

        return $this->certificationResume($c) + [
            'inscriptionId' => $i->getId(),
            'apprenant' => ['id' => $i->getUtilisateur()->getId(), 'nom' => $i->getUtilisateur()->getNom(), 'prenom' => $i->getUtilisateur()->getPrenom()],
            'formation' => $this->formationResume($s->getFormation()),
            'session' => ['id' => $s->getId(), 'dateDebut' => self::date($s->getDateDebut()), 'dateFin' => self::date($s->getDateFin()), 'lieu' => $s->getLieu()],
        ];
    }

    public function evaluation(Evaluation $e): array
    {
        return [
            'id' => $e->getId(),
            'competenceId' => $e->getCompetence()->getId(),
            'note' => $e->getNote(),
            'niveauAcquis' => $e->getNiveauAcquis(),
            'commentaire' => $e->getCommentaire(),
            'dateEvaluation' => self::dateHeure($e->getDateEvaluation()),
            'validee' => $e->isValidee(),
            'absent' => $e->isAbsent(),
            'formateur' => ['id' => $e->getFormateur()->getId(), 'nom' => $e->getFormateur()->getNom(), 'prenom' => $e->getFormateur()->getPrenom()],
        ];
    }
}
