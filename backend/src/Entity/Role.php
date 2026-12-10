<?php

namespace App\Entity;

use App\Repository\RoleRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Rôle applicatif (RG01 : un et un seul rôle actif par utilisateur).
 */
#[ORM\Entity(repositoryClass: RoleRepository::class)]
class Role
{
    public const ADMIN = 'ROLE_ADMIN';
    public const RESPONSABLE = 'ROLE_RESPONSABLE';
    public const FORMATEUR = 'ROLE_FORMATEUR';
    public const APPRENANT = 'ROLE_APPRENANT';
    public const CLIENT = 'ROLE_CLIENT';

    public const TOUS = [self::ADMIN, self::RESPONSABLE, self::FORMATEUR, self::APPRENANT, self::CLIENT];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, unique: true)]
    private string $code;

    #[ORM\Column(length: 80)]
    private string $libelle;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    public function __construct(string $code, string $libelle, ?string $description = null)
    {
        $this->code = $code;
        $this->libelle = $libelle;
        $this->description = $description;
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function getLibelle(): string { return $this->libelle; }
    public function getDescription(): ?string { return $this->description; }
}
