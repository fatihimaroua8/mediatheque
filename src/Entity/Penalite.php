<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Penalite
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Adherent $adherent = null;

    #[ORM\ManyToOne]
    private ?Pret $pret = null;

    /** RETARD, PERTE ou DEGRADATION */
    #[ORM\Column(length: 20)]
    private string $motif = 'RETARD';

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    private string $montant = '0.00';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $creeLe = null;

    #[ORM\Column]
    private bool $reglee = false;

    public function getId(): ?int { return $this->id; }
    public function getAdherent(): ?Adherent { return $this->adherent; }
    public function setAdherent(?Adherent $adherent): static { $this->adherent = $adherent; return $this; }
    public function getPret(): ?Pret { return $this->pret; }
    public function setPret(?Pret $pret): static { $this->pret = $pret; return $this; }
    public function getMotif(): string { return $this->motif; }
    public function setMotif(string $motif): static { $this->motif = $motif; return $this; }
    public function getMontant(): string { return $this->montant; }
    public function setMontant(string $montant): static { $this->montant = $montant; return $this; }
    public function getCreeLe(): ?\DateTimeImmutable { return $this->creeLe; }
    public function setCreeLe(?\DateTimeImmutable $creeLe): static { $this->creeLe = $creeLe; return $this; }
    public function isReglee(): bool { return $this->reglee; }
    public function setReglee(bool $reglee): static { $this->reglee = $reglee; return $this; }
    public function __toString(): string { return 'Pénalité #' . $this->id; }
}