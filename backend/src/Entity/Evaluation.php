<?php

namespace App\Entity;

use App\Repository\EvaluationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Évaluation d'une compétence pour une inscription, saisie par un formateur (association SAISIR).
 */
#[ORM\Entity(repositoryClass: EvaluationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_evaluation_inscription_competence', columns: ['inscription_id', 'competence_id'])]
class Evaluation
{
    public const NON_ACQUIS = 'NON_ACQUIS';
    public const EN_COURS = 'EN_COURS';
    public const ACQUIS = 'ACQUIS';
    public const NIVEAUX = [self::NON_ACQUIS, self::EN_COURS, self::ACQUIS];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'evaluations')]
    #[ORM\JoinColumn(nullable: false)]
    private Inscription $inscription;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Competence $competence;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $formateur;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 2, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $niveauAcquis = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $commentaire = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateEvaluation;

    #[ORM\Column]
    private bool $validee = false;

    #[ORM\Column]
    private bool $absent = false;

    public function __construct(Inscription $inscription, Competence $competence, Utilisateur $formateur)
    {
        $this->inscription = $inscription;
        $this->competence = $competence;
        $this->formateur = $formateur;
        $this->dateEvaluation = new \DateTimeImmutable();
        $inscription->getEvaluations()->add($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getInscription(): Inscription { return $this->inscription; }
    public function getCompetence(): Competence { return $this->competence; }
    public function getFormateur(): Utilisateur { return $this->formateur; }
    public function setFormateur(Utilisateur $v): static { $this->formateur = $v; return $this; }
    public function getNote(): ?float { return null === $this->note ? null : (float) $this->note; }
    public function setNote(?float $v): static { $this->note = null === $v ? null : number_format($v, 2, '.', ''); return $this; }
    public function getNiveauAcquis(): ?string { return $this->niveauAcquis; }
    public function setNiveauAcquis(?string $v): static { $this->niveauAcquis = $v; return $this; }
    public function getCommentaire(): ?string { return $this->commentaire; }
    public function setCommentaire(?string $v): static { $this->commentaire = $v; return $this; }
    public function getDateEvaluation(): \DateTimeImmutable { return $this->dateEvaluation; }
    public function setDateEvaluation(\DateTimeImmutable $v): static { $this->dateEvaluation = $v; return $this; }
    public function isValidee(): bool { return $this->validee; }
    public function setValidee(bool $v): static { $this->validee = $v; return $this; }
    public function isAbsent(): bool { return $this->absent; }
    public function setAbsent(bool $v): static { $this->absent = $v; return $this; }
}
