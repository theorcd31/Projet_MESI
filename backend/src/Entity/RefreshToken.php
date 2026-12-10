<?php

namespace App\Entity;

use App\Repository\RefreshTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Jeton de rafraîchissement opaque (seul son empreinte SHA-256 est stockée).
 * Table technique hors MLD, nécessaire à la révocation (logout, rotation).
 */
#[ORM\Entity(repositoryClass: RefreshTokenRepository::class)]
class RefreshToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(length: 64, unique: true)]
    private string $empreinte;

    #[ORM\Column]
    private \DateTimeImmutable $expireLe;

    public function __construct(Utilisateur $utilisateur, string $empreinte, \DateTimeImmutable $expireLe)
    {
        $this->utilisateur = $utilisateur;
        $this->empreinte = $empreinte;
        $this->expireLe = $expireLe;
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getEmpreinte(): string { return $this->empreinte; }
    public function getExpireLe(): \DateTimeImmutable { return $this->expireLe; }
    public function isExpire(): bool { return $this->expireLe <= new \DateTimeImmutable(); }
}
