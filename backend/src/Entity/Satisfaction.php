<?php

namespace App\Entity;

use App\Repository\SatisfactionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * RG10 : une seule réponse par inscription (index unique sur inscription_id).
 */
#[ORM\Entity(repositoryClass: SatisfactionRepository::class)]
#[UniqueEntity('inscription', message: 'Vous avez déjà répondu à cette enquête (RG10).')]
class Satisfaction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'satisfaction')]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private Inscription $inscription;

    #[ORM\Column(type: 'smallint')]
    #[Assert\NotNull(message: 'La note est obligatoire.')]
    #[Assert\Range(notInRangeMessage: 'La note doit être comprise entre {{ min }} et {{ max }}.', min: 1, max: 5)]
    private ?int $note = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $commentaire = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateReponse;

    public function __construct(Inscription $inscription)
    {
        $this->inscription = $inscription;
        $this->dateReponse = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getInscription(): Inscription { return $this->inscription; }
    public function getNote(): ?int { return $this->note; }
    public function setNote(?int $v): static { $this->note = $v; return $this; }
    public function getCommentaire(): ?string { return $this->commentaire; }
    public function setCommentaire(?string $v): static { $this->commentaire = $v; return $this; }
    public function getDateReponse(): \DateTimeImmutable { return $this->dateReponse; }
    public function setDateReponse(\DateTimeImmutable $v): static { $this->dateReponse = $v; return $this; }
}
