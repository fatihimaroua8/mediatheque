<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Pret
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Exemplaire $exemplaire = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Adherent $adherent = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $dateDebut = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $dateEcheance = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateRetour = null;

    #[ORM\Column]
    private int $nbProlongations = 0;

    public function getId(): ?int { return $this->id; }
    public function getExemplaire(): ?Exemplaire { return $this->exemplaire; }
    public function setExemplaire(?Exemplaire $exemplaire): static { $this->exemplaire = $exemplaire; return $this; }
    public function getAdherent(): ?Adherent { return $this->adherent; }
    public function setAdherent(?Adherent $adherent): static { $this->adherent = $adherent; return $this; }
    public function getDateDebut(): ?\DateTimeImmutable { return $this->dateDebut; }
    public function setDateDebut(?\DateTimeImmutable $dateDebut): static { $this->dateDebut = $dateDebut; return $this; }
    public function getDateEcheance(): ?\DateTimeImmutable { return $this->dateEcheance; }
    public function setDateEcheance(?\DateTimeImmutable $dateEcheance): static { $this->dateEcheance = $dateEcheance; return $this; }
    public function getDateRetour(): ?\DateTimeImmutable { return $this->dateRetour; }
    public function setDateRetour(?\DateTimeImmutable $dateRetour): static { $this->dateRetour = $dateRetour; return $this; }
    public function getNbProlongations(): int { return $this->nbProlongations; }
    public function setNbProlongations(int $nbProlongations): static { $this->nbProlongations = $nbProlongations; return $this; }
    public function __toString(): string { return 'Prêt #' . $this->id; }
}