<?php

namespace App\Entity;

use App\Repository\DemandeRgpdRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DemandeRgpdRepository::class)]
class DemandeRgpd
{
    public const TYPES = ['ACCES', 'EFFACEMENT', 'LIMITATION', 'PORTABILITE'];
    public const OUVERTE = 'OUVERTE';
    public const TRAITEE = 'TRAITEE';
    public const REFUSEE_PARTIELLEMENT = 'REFUSEE_PARTIELLEMENT';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $utilisateur;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 30)]
    private string $statut = self::OUVERTE;

    #[ORM\Column]
    private \DateTimeImmutable $dateDemande;

    /** Délai légal d'un mois (art. 12 RGPD). */
    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $dateEcheance;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reponse = null;

    public function __construct(Utilisateur $utilisateur, string $type, ?\DateTimeImmutable $dateDemande = null)
    {
        $this->utilisateur = $utilisateur;
        $this->type = $type;
        $this->dateDemande = $dateDemande ?? new \DateTimeImmutable();
        $this->dateEcheance = $this->dateDemande->modify('+1 month')->setTime(0, 0);
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getType(): string { return $this->type; }
    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $v): static { $this->statut = $v; return $this; }
    public function getDateDemande(): \DateTimeImmutable { return $this->dateDemande; }
    public function getDateEcheance(): \DateTimeImmutable { return $this->dateEcheance; }
    public function getReponse(): ?string { return $this->reponse; }
    public function setReponse(?string $v): static { $this->reponse = $v; return $this; }
}
