<?php

namespace App\Entity;

use App\Repository\InscriptionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * RG08 : une seule inscription par (utilisateur, session), garantie en base.
 */
#[ORM\Entity(repositoryClass: InscriptionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_inscription_utilisateur_session', columns: ['utilisateur_id', 'session_id'])]
#[ORM\Index(columns: ['statut'])]
#[UniqueEntity(fields: ['utilisateur', 'session'], message: 'Cet apprenant est déjà inscrit à cette session (RG08).')]
class Inscription
{
    public const CONFIRMEE = 'CONFIRMEE';
    public const EN_ATTENTE_VALIDATION = 'EN_ATTENTE_VALIDATION';
    public const ANNULEE = 'ANNULEE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $utilisateur;

    #[ORM\ManyToOne(inversedBy: 'inscriptions')]
    #[ORM\JoinColumn(nullable: false)]
    private Session $session;

    #[ORM\Column]
    private \DateTimeImmutable $dateInscription;

    #[ORM\Column(length: 30)]
    private string $statut = self::CONFIRMEE;

    /** Pourcentage 0–100. */
    #[ORM\Column]
    private int $tauxCompletion = 0;

    /** null = non renseignée, true = présent, false = absent. */
    #[ORM\Column(nullable: true)]
    private ?bool $presence = null;

    #[ORM\OneToMany(targetEntity: Evaluation::class, mappedBy: 'inscription')]
    private Collection $evaluations;

    #[ORM\OneToMany(targetEntity: Certification::class, mappedBy: 'inscription')]
    private Collection $certifications;

    #[ORM\OneToOne(targetEntity: Satisfaction::class, mappedBy: 'inscription')]
    private ?Satisfaction $satisfaction = null;

    public function __construct(Utilisateur $utilisateur, Session $session)
    {
        $this->utilisateur = $utilisateur;
        $this->session = $session;
        $this->dateInscription = new \DateTimeImmutable();
        $this->evaluations = new ArrayCollection();
        $this->certifications = new ArrayCollection();
        $session->getInscriptions()->add($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getSession(): Session { return $this->session; }
    public function getDateInscription(): \DateTimeImmutable { return $this->dateInscription; }
    public function setDateInscription(\DateTimeImmutable $v): static { $this->dateInscription = $v; return $this; }
    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $v): static { $this->statut = $v; return $this; }
    public function getTauxCompletion(): int { return $this->tauxCompletion; }
    public function setTauxCompletion(int $v): static { $this->tauxCompletion = max(0, min(100, $v)); return $this; }
    public function getPresence(): ?bool { return $this->presence; }
    public function setPresence(?bool $v): static { $this->presence = $v; return $this; }

    /** @return Collection<int, Evaluation> */
    public function getEvaluations(): Collection { return $this->evaluations; }

    /** @return Collection<int, Certification> */
    public function getCertifications(): Collection { return $this->certifications; }

    public function getCertificationValide(): ?Certification
    {
        foreach ($this->certifications as $c) {
            if (Certification::VALIDE === $c->getStatut()) {
                return $c;
            }
        }
        return null;
    }

    public function getSatisfaction(): ?Satisfaction { return $this->satisfaction; }

    public function getEvaluationPour(Competence $competence): ?Evaluation
    {
        foreach ($this->evaluations as $e) {
            if ($e->getCompetence()->getId() === $competence->getId()) {
                return $e;
            }
        }
        return null;
    }
}
