<?php

namespace App\Entity;

use App\Repository\FormationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: FormationRepository::class)]
class Formation
{
    public const STATUTS = ['BROUILLON', 'PUBLIEE', 'ARCHIVEE'];
    public const MODALITES = ['PRESENTIEL', 'DISTANCIEL', 'HYBRIDE'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(message: "L'intitulé est obligatoire.")]
    #[Assert\Length(max: 200)]
    private string $intitule = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'La description est obligatoire.')]
    private string $description = '';

    #[ORM\Column]
    #[Assert\Positive(message: 'La durée doit être positive.')]
    private int $dureeHeures = 7;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::MODALITES, message: 'Modalité inconnue.')]
    private string $modalite = 'PRESENTIEL';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $prerequis = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::STATUTS, message: 'Statut inconnu.')]
    private string $statut = 'PUBLIEE';

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'La catégorie est obligatoire.')]
    private string $categorie = '';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\PositiveOrZero(message: 'Le prix doit être positif ou nul.')]
    private string $prixHt = '0.00';

    /** Compétences visées (association VISER). */
    #[ORM\ManyToMany(targetEntity: Competence::class)]
    #[ORM\JoinTable(name: 'formation_competence')]
    private Collection $competences;

    #[ORM\OneToMany(targetEntity: Session::class, mappedBy: 'formation')]
    #[ORM\OrderBy(['dateDebut' => 'ASC'])]
    private Collection $sessions;

    public function __construct()
    {
        $this->dateCreation = new \DateTimeImmutable();
        $this->competences = new ArrayCollection();
        $this->sessions = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getIntitule(): string { return $this->intitule; }
    public function setIntitule(string $v): static { $this->intitule = $v; return $this; }
    public function getDescription(): string { return $this->description; }
    public function setDescription(string $v): static { $this->description = $v; return $this; }
    public function getDureeHeures(): int { return $this->dureeHeures; }
    public function setDureeHeures(int $v): static { $this->dureeHeures = $v; return $this; }
    public function getModalite(): string { return $this->modalite; }
    public function setModalite(string $v): static { $this->modalite = $v; return $this; }
    public function getPrerequis(): ?string { return $this->prerequis; }
    public function setPrerequis(?string $v): static { $this->prerequis = $v; return $this; }
    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $v): static { $this->statut = $v; return $this; }
    public function getDateCreation(): \DateTimeImmutable { return $this->dateCreation; }
    public function setDateCreation(\DateTimeImmutable $v): static { $this->dateCreation = $v; return $this; }
    public function getCategorie(): string { return $this->categorie; }
    public function setCategorie(string $v): static { $this->categorie = $v; return $this; }
    public function getPrixHt(): string { return $this->prixHt; }
    public function setPrixHt(string|float|int $v): static { $this->prixHt = number_format((float) $v, 2, '.', ''); return $this; }

    /** @return Collection<int, Competence> */
    public function getCompetences(): Collection { return $this->competences; }
    public function addCompetence(Competence $c): static
    {
        if (!$this->competences->contains($c)) {
            $this->competences->add($c);
        }
        return $this;
    }
    public function clearCompetences(): static { $this->competences->clear(); return $this; }

    /** @return Collection<int, Session> */
    public function getSessions(): Collection { return $this->sessions; }
}
