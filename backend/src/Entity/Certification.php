<?php

namespace App\Entity;

use App\Repository\CertificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Certificat ou attestation de participation (RG05). Le PDF est stocké hors webroot,
 * `documentUrl` contient un chemin interne relatif au répertoire de stockage.
 */
#[ORM\Entity(repositoryClass: CertificationRepository::class)]
class Certification
{
    public const CERTIFICAT = 'CERTIFICAT';
    public const ATTESTATION = 'ATTESTATION';
    public const VALIDE = 'VALIDE';
    public const INVALIDEE = 'INVALIDEE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'certifications')]
    #[ORM\JoinColumn(nullable: false)]
    private Inscription $inscription;

    #[ORM\Column(length: 40, unique: true)]
    private string $numero;

    #[ORM\Column(length: 20)]
    private string $typeDocument;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $dateObtention;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateExpiration = null;

    #[ORM\Column(length: 255)]
    private string $documentUrl = '';

    #[ORM\Column(length: 20)]
    private string $statut = self::VALIDE;

    public function __construct(Inscription $inscription, string $numero, string $typeDocument)
    {
        $this->inscription = $inscription;
        $this->numero = $numero;
        $this->typeDocument = $typeDocument;
        $this->dateObtention = new \DateTimeImmutable('today');
        $inscription->getCertifications()->add($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getInscription(): Inscription { return $this->inscription; }
    public function getNumero(): string { return $this->numero; }
    public function getTypeDocument(): string { return $this->typeDocument; }
    public function getDateObtention(): \DateTimeImmutable { return $this->dateObtention; }
    public function setDateObtention(\DateTimeImmutable $v): static { $this->dateObtention = $v; return $this; }
    public function getDateExpiration(): ?\DateTimeImmutable { return $this->dateExpiration; }
    public function setDateExpiration(?\DateTimeImmutable $v): static { $this->dateExpiration = $v; return $this; }
    public function getDocumentUrl(): string { return $this->documentUrl; }
    public function setDocumentUrl(string $v): static { $this->documentUrl = $v; return $this; }
    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $v): static { $this->statut = $v; return $this; }
}
