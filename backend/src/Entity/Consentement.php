<?php

namespace App\Entity;

use App\Repository\ConsentementRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * RG14 : chaque action (recueil ou retrait) crée une ligne horodatée et versionnée,
 * l'état courant est la dernière ligne par finalité.
 */
#[ORM\Entity(repositoryClass: ConsentementRepository::class)]
#[ORM\Index(columns: ['finalite'])]
class Consentement
{
    /** Finalités soumises à consentement et version du texte présenté. */
    public const FINALITES = [
        'NEWSLETTER' => 'Recevoir la lettre d\'information et les nouveautés du catalogue',
        'ENQUETES' => 'Être sollicité(e) pour des enquêtes d\'amélioration de la plateforme',
        'PARTAGE_ENTREPRISE' => 'Partager ma progression détaillée avec mon entreprise',
    ];
    public const VERSION_TEXTE = 'v1.2-2026-01';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $utilisateur;

    #[ORM\Column(length: 50)]
    private string $finalite;

    #[ORM\Column]
    private bool $accorde;

    #[ORM\Column]
    private \DateTimeImmutable $dateAction;

    #[ORM\Column(length: 30)]
    private string $versionTexte;

    public function __construct(Utilisateur $utilisateur, string $finalite, bool $accorde, string $versionTexte = self::VERSION_TEXTE)
    {
        $this->utilisateur = $utilisateur;
        $this->finalite = $finalite;
        $this->accorde = $accorde;
        $this->versionTexte = $versionTexte;
        $this->dateAction = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getFinalite(): string { return $this->finalite; }
    public function isAccorde(): bool { return $this->accorde; }
    public function getDateAction(): \DateTimeImmutable { return $this->dateAction; }
    public function setDateAction(\DateTimeImmutable $v): static { $this->dateAction = $v; return $this; }
    public function getVersionTexte(): string { return $this->versionTexte; }
}
