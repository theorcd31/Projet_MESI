<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\CompetenceRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compétence du référentiel (RNCP ou interne). CRUD simple géré par API Platform.
 */
#[ORM\Entity(repositoryClass: CompetenceRepository::class)]
#[UniqueEntity('code')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN') or is_granted('ROLE_RESPONSABLE')"),
        new Patch(security: "is_granted('ROLE_ADMIN') or is_granted('ROLE_RESPONSABLE')"),
    ],
    normalizationContext: ['groups' => ['competence:read']],
    denormalizationContext: ['groups' => ['competence:write']],
    order: ['code' => 'ASC'],
    paginationItemsPerPage: 50,
)]
class Competence
{
    public const TYPES = ['RNCP', 'INTERNE'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['competence:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Groups(['competence:read', 'competence:write'])]
    private string $code = '';

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Groups(['competence:read', 'competence:write'])]
    private string $libelle = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['competence:read', 'competence:write'])]
    private ?string $description = null;

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::TYPES)]
    #[Groups(['competence:read', 'competence:write'])]
    private string $typeReferentiel = 'INTERNE';

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function setCode(string $v): static { $this->code = $v; return $this; }
    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $v): static { $this->description = $v; return $this; }
    public function getTypeReferentiel(): string { return $this->typeReferentiel; }
    public function setTypeReferentiel(string $v): static { $this->typeReferentiel = $v; return $this; }
}
