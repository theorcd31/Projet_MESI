<?php

namespace App\Entity;

use App\Repository\UtilisateurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[UniqueEntity('email', message: 'Cette adresse e-mail est déjà utilisée.')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $nom = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $prenom = '';

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    #[ORM\Column(length: 255)]
    private string $motDePasseHash = '';

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[Assert\Regex('/^[0-9 +().-]*$/', message: 'Numéro de téléphone invalide.')]
    private ?string $telephone = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateNaissance = null;

    #[ORM\Column]
    private bool $actif = true;

    #[ORM\Column]
    private bool $anonymise = false;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateDerniereConnexion = null;

    /** RG01 : rôle obligatoire. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Role $role = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Entreprise $entreprise = null;

    #[ORM\Column]
    private int $tentativesEchouees = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $verrouilleJusqua = null;

    /** Habilitations du formateur (association ÊTRE_HABILITÉ). */
    #[ORM\ManyToMany(targetEntity: Competence::class)]
    #[ORM\JoinTable(name: 'habilitation')]
    private Collection $habilitations;

    /** Sessions animées (côté inverse d'ANIMER). */
    #[ORM\ManyToMany(targetEntity: Session::class, mappedBy: 'formateurs')]
    private Collection $sessionsAnimees;

    public function __construct()
    {
        $this->dateCreation = new \DateTimeImmutable();
        $this->habilitations = new ArrayCollection();
        $this->sessionsAnimees = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $v): static { $this->nom = $v; return $this; }
    public function getPrenom(): string { return $this->prenom; }
    public function setPrenom(string $v): static { $this->prenom = $v; return $this; }
    public function getNomComplet(): string { return trim($this->prenom.' '.$this->nom); }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $v): static { $this->email = mb_strtolower(trim($v)); return $this; }
    public function getMotDePasseHash(): string { return $this->motDePasseHash; }
    public function setMotDePasseHash(string $v): static { $this->motDePasseHash = $v; return $this; }
    public function getTelephone(): ?string { return $this->telephone; }
    public function setTelephone(?string $v): static { $this->telephone = $v; return $this; }
    public function getDateNaissance(): ?\DateTimeImmutable { return $this->dateNaissance; }
    public function setDateNaissance(?\DateTimeImmutable $v): static { $this->dateNaissance = $v; return $this; }
    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $v): static { $this->actif = $v; return $this; }
    public function isAnonymise(): bool { return $this->anonymise; }
    public function setAnonymise(bool $v): static { $this->anonymise = $v; return $this; }
    public function getDateCreation(): \DateTimeImmutable { return $this->dateCreation; }
    public function setDateCreation(\DateTimeImmutable $v): static { $this->dateCreation = $v; return $this; }
    public function getDateDerniereConnexion(): ?\DateTimeImmutable { return $this->dateDerniereConnexion; }
    public function setDateDerniereConnexion(?\DateTimeImmutable $v): static { $this->dateDerniereConnexion = $v; return $this; }
    public function getRole(): ?Role { return $this->role; }
    public function setRole(Role $v): static { $this->role = $v; return $this; }
    public function getRoleCode(): string { return $this->role?->getCode() ?? ''; }
    public function hasRole(string $code): bool { return $this->getRoleCode() === $code; }
    public function getEntreprise(): ?Entreprise { return $this->entreprise; }
    public function setEntreprise(?Entreprise $v): static { $this->entreprise = $v; return $this; }
    public function getTentativesEchouees(): int { return $this->tentativesEchouees; }
    public function setTentativesEchouees(int $v): static { $this->tentativesEchouees = $v; return $this; }
    public function getVerrouilleJusqua(): ?\DateTimeImmutable { return $this->verrouilleJusqua; }
    public function setVerrouilleJusqua(?\DateTimeImmutable $v): static { $this->verrouilleJusqua = $v; return $this; }

    public function isVerrouille(?\DateTimeImmutable $maintenant = null): bool
    {
        return null !== $this->verrouilleJusqua && $this->verrouilleJusqua > ($maintenant ?? new \DateTimeImmutable());
    }

    /** @return Collection<int, Competence> */
    public function getHabilitations(): Collection { return $this->habilitations; }
    public function addHabilitation(Competence $c): static
    {
        if (!$this->habilitations->contains($c)) {
            $this->habilitations->add($c);
        }
        return $this;
    }

    /** @return Collection<int, Session> */
    public function getSessionsAnimees(): Collection { return $this->sessionsAnimees; }

    // --- UserInterface -------------------------------------------------------

    public function getUserIdentifier(): string { return $this->email; }

    /** Un seul rôle, pas de hiérarchie implicite (un admin n'hérite pas du rôle formateur). */
    public function getRoles(): array { return [$this->getRoleCode()]; }

    public function getPassword(): ?string { return $this->motDePasseHash; }

    public function eraseCredentials(): void {}
}
