<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Formule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $nom = '';

    #[ORM\Column]
    private int $maxPrets = 3;

    #[ORM\Column]
    private int $dureePretJours = 21;

    #[ORM\Column]
    private int $maxProlongations = 1;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    private string $tarifAnnuel = '0.00';

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }
    public function getMaxPrets(): int { return $this->maxPrets; }
    public function setMaxPrets(int $maxPrets): static { $this->maxPrets = $maxPrets; return $this; }
    public function getDureePretJours(): int { return $this->dureePretJours; }
    public function setDureePretJours(int $dureePretJours): static { $this->dureePretJours = $dureePretJours; return $this; }
    public function getMaxProlongations(): int { return $this->maxProlongations; }
    public function setMaxProlongations(int $maxProlongations): static { $this->maxProlongations = $maxProlongations; return $this; }
    public function getTarifAnnuel(): string { return $this->tarifAnnuel; }
    public function setTarifAnnuel(string $tarifAnnuel): static { $this->tarifAnnuel = $tarifAnnuel; return $this; }
    public function __toString(): string { return $this->nom; }
}