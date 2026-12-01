<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Oeuvre
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $titre = '';

    /** Liste de {nom, role} : auteur, traducteur, illustrateur, réalisateur… */
    #[ORM\Column(type: 'json')]
    private array $contributeurs = [];

    public function getId(): ?int { return $this->id; }
    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $titre): static { $this->titre = $titre; return $this; }
    public function getContributeurs(): array { return $this->contributeurs; }
    public function setContributeurs(array $contributeurs): static { $this->contributeurs = $contributeurs; return $this; }
    public function __toString(): string { return $this->titre; }
}