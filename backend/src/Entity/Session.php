<?php

namespace App\Entity;

use App\Repository\SessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Session de formation ; son statut est piloté par le workflow « session » (§ 1.8).
 */
#[ORM\Entity(repositoryClass: SessionRepository::class)]
#[ORM\Table(name: 'session')]
#[ORM\Index(columns: ['date_debut', 'statut'])]
class Session
{
    public const BROUILLON = 'BROUILLON';
    public const OUVERTE = 'OUVERTE';
    public const COMPLETE = 'COMPLETE';
    public const EN_COURS = 'EN_COURS';
    public const CLOTUREE = 'CLOTUREE';
    public const ARCHIVEE = 'ARCHIVEE';
    public const ANNULEE = 'ANNULEE';
    public const STATUTS = [self::BROUILLON, self::OUVERTE, self::COMPLETE, self::EN_COURS, self::CLOTUREE, self::ARCHIVEE, self::ANNULEE];
    public const MODALITES = ['PRESENTIEL', 'DISTANCIEL', 'HYBRIDE'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sessions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La formation est obligatoire.')]
    private ?Formation $formation = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull(message: 'La date de début est obligatoire.')]
    private ?\DateTimeImmutable $dateDebut = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull(message: 'La date de fin est obligatoire.')]
    private ?\DateTimeImmutable $dateFin = null;

    #[ORM\Column]
    #[Assert\Positive(message: 'La capacité doit être au moins de 1.')]
    private int $capacite = 12;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Le lieu est obligatoire.')]
    private string $lieu = '';

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::MODALITES, message: 'Modalité inconnue.')]
    private string $modalite = 'PRESENTIEL';

    #[ORM\Column(length: 20)]
    private string $statut = self::BROUILLON;

    /** Formateurs animant la session (association ANIMER). */
    #[ORM\ManyToMany(targetEntity: Utilisateur::class, inversedBy: 'sessionsAnimees')]
    #[ORM\JoinTable(name: 'animer')]
    private Collection $formateurs;

    #[ORM\OneToMany(targetEntity: Inscription::class, mappedBy: 'session')]
    private Collection $inscriptions;

    public function __construct()
    {
        $this->formateurs = new ArrayCollection();
        $this->inscriptions = new ArrayCollection();
    }

    /** RG09 : date de fin strictement postérieure à la date de début. RG11 : animateurs = formateurs. */
    #[Assert\Callback]
    public function valider(ExecutionContextInterface $context): void
    {
        if (null !== $this->dateDebut && null !== $this->dateFin && $this->dateFin <= $this->dateDebut) {
            $context->buildViolation('La date de fin doit être postérieure à la date de début (RG09).')
                ->atPath('dateFin')->addViolation();
        }
        foreach ($this->formateurs as $f) {
            if (!$f->hasRole(Role::FORMATEUR)) {
                $context->buildViolation(sprintf('%s ne possède pas le rôle Formateur (RG11).', $f->getNomComplet()))
                    ->atPath('formateurs')->addViolation();
            }
        }
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): ?Formation { return $this->formation; }
    public function setFormation(?Formation $v): static { $this->formation = $v; return $this; }
    public function getDateDebut(): ?\DateTimeImmutable { return $this->dateDebut; }
    public function setDateDebut(?\DateTimeImmutable $v): static { $this->dateDebut = $v; return $this; }
    public function getDateFin(): ?\DateTimeImmutable { return $this->dateFin; }
    public function setDateFin(?\DateTimeImmutable $v): static { $this->dateFin = $v; return $this; }
    public function getCapacite(): int { return $this->capacite; }
    public function setCapacite(int $v): static { $this->capacite = $v; return $this; }
    public function getLieu(): string { return $this->lieu; }
    public function setLieu(string $v): static { $this->lieu = $v; return $this; }
    public function getModalite(): string { return $this->modalite; }
    public function setModalite(string $v): static { $this->modalite = $v; return $this; }
    public function getStatut(): string { return $this->statut; }

    /** Utilisé par le marking store du workflow (et les fixtures). */
    public function setStatut(string $v, array $context = []): static { $this->statut = $v; return $this; }

    /** @return Collection<int, Utilisateur> */
    public function getFormateurs(): Collection { return $this->formateurs; }
    public function addFormateur(Utilisateur $u): static
    {
        if (!$this->formateurs->contains($u)) {
            $this->formateurs->add($u);
        }
        return $this;
    }
    public function clearFormateurs(): static { $this->formateurs->clear(); return $this; }

    public function isAnimeePar(?Utilisateur $u): bool
    {
        if (null === $u) {
            return false;
        }
        foreach ($this->formateurs as $f) {
            if ($f->getId() === $u->getId()) {
                return true;
            }
        }
        return false;
    }

    /** @return Collection<int, Inscription> */
    public function getInscriptions(): Collection { return $this->inscriptions; }

    /** Inscriptions qui occupent une place (toutes sauf annulées). */
    public function getNbInscrits(): int
    {
        return $this->inscriptions->filter(fn (Inscription $i) => Inscription::ANNULEE !== $i->getStatut())->count();
    }

    public function getPlacesRestantes(): int
    {
        return max(0, $this->capacite - $this->getNbInscrits());
    }

    /** RG04 : la date de fin est dépassée. */
    public function isTerminee(?\DateTimeImmutable $aujourdhui = null): bool
    {
        $aujourdhui ??= new \DateTimeImmutable('today');
        return null !== $this->dateFin && $this->dateFin < $aujourdhui;
    }
}
