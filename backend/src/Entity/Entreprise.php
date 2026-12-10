<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\EntrepriseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entreprise cliente. Exposée en lecture via API Platform ; le périmètre du client
 * entreprise (RG07) est appliqué par App\ApiPlatform\EntreprisePerimetreExtension.
 */
#[ORM\Entity(repositoryClass: EntrepriseRepository::class)]
#[UniqueEntity('siret')]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_ADMIN') or is_granted('ROLE_RESPONSABLE') or is_granted('ROLE_CLIENT')"),
        new Get(security: "is_granted('ENTREPRISE_VOIR', object)"),
    ],
    normalizationContext: ['groups' => ['entreprise:read']],
    order: ['raisonSociale' => 'ASC'],
)]
class Entreprise
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['entreprise:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Groups(['entreprise:read'])]
    private string $raisonSociale = '';

    #[ORM\Column(length: 14, unique: true)]
    #[Assert\Regex('/^\d{14}$/')]
    #[Groups(['entreprise:read'])]
    private string $siret = '';

    #[ORM\Column(length: 255)]
    #[Groups(['entreprise:read'])]
    private string $adresse = '';

    #[ORM\Column(length: 10)]
    #[Groups(['entreprise:read'])]
    private string $codePostal = '';

    #[ORM\Column(length: 100)]
    #[Groups(['entreprise:read'])]
    private string $ville = '';

    #[ORM\Column(length: 180)]
    #[Assert\Email]
    #[Groups(['entreprise:read'])]
    private string $emailContact = '';

    #[ORM\Column(length: 20)]
    #[Groups(['entreprise:read'])]
    private string $telephone = '';

    public function getId(): ?int { return $this->id; }
    public function getRaisonSociale(): string { return $this->raisonSociale; }
    public function setRaisonSociale(string $v): static { $this->raisonSociale = $v; return $this; }
    public function getSiret(): string { return $this->siret; }
    public function setSiret(string $v): static { $this->siret = $v; return $this; }
    public function getAdresse(): string { return $this->adresse; }
    public function setAdresse(string $v): static { $this->adresse = $v; return $this; }
    public function getCodePostal(): string { return $this->codePostal; }
    public function setCodePostal(string $v): static { $this->codePostal = $v; return $this; }
    public function getVille(): string { return $this->ville; }
    public function setVille(string $v): static { $this->ville = $v; return $this; }
    public function getEmailContact(): string { return $this->emailContact; }
    public function setEmailContact(string $v): static { $this->emailContact = $v; return $this; }
    public function getTelephone(): string { return $this->telephone; }
    public function setTelephone(string $v): static { $this->telephone = $v; return $this; }
}
