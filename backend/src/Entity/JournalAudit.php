<?php

namespace App\Entity;

use App\Repository\JournalAuditRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * RG15 : journal des actions sensibles. L'adresse IP est stockée en binaire (16 octets max, IPv4/IPv6).
 */
#[ORM\Entity(repositoryClass: JournalAuditRepository::class)]
#[ORM\Index(columns: ['horodatage'])]
class JournalAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $utilisateur;

    #[ORM\Column(length: 60)]
    private string $action;

    #[ORM\Column]
    private \DateTimeImmutable $horodatage;

    /** @var string|resource|null */
    #[ORM\Column(type: 'binary', length: 16, nullable: true)]
    private $adresseIp = null;

    #[ORM\Column(type: 'json')]
    private array $details = [];

    public function __construct(?Utilisateur $utilisateur, string $action, array $details = [], ?string $ip = null)
    {
        $this->utilisateur = $utilisateur;
        $this->action = $action;
        $this->details = $details;
        $this->horodatage = new \DateTimeImmutable();
        $this->adresseIp = $ip ? (@inet_pton($ip) ?: null) : null;
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): ?Utilisateur { return $this->utilisateur; }
    public function getAction(): string { return $this->action; }
    public function getHorodatage(): \DateTimeImmutable { return $this->horodatage; }
    public function setHorodatage(\DateTimeImmutable $v): static { $this->horodatage = $v; return $this; }
    public function getDetails(): array { return $this->details; }

    /** Adresse IP lisible (conversion depuis la forme binaire). */
    public function getAdresseIp(): ?string
    {
        $brut = is_resource($this->adresseIp) ? stream_get_contents($this->adresseIp, -1, 0) : $this->adresseIp;
        if (!$brut) {
            return null;
        }
        return @inet_ntop($brut) ?: null;
    }
}
