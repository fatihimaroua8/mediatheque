<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Adherent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    private ?User $user = null;

    #[ORM\Column(length: 100)]
    private string $nom = '';

    #[ORM\Column(length: 100)]
    private string $prenom = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Formule $formule = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $finAbonnement = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $bloqueJusquau = null;

    public function getId(): ?int { return $this->id; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }
    public function getPrenom(): string { return $this->prenom; }
    public function setPrenom(string $prenom): static { $this->prenom = $prenom; return $this; }
    public function getFormule(): ?Formule { return $this->formule; }
    public function setFormule(?Formule $formule): static { $this->formule = $formule; return $this; }
    public function getFinAbonnement(): ?\DateTimeImmutable { return $this->finAbonnement; }
    public function setFinAbonnement(?\DateTimeImmutable $finAbonnement): static { $this->finAbonnement = $finAbonnement; return $this; }
    public function getBloqueJusquau(): ?\DateTimeImmutable { return $this->bloqueJusquau; }
    public function setBloqueJusquau(?\DateTimeImmutable $bloqueJusquau): static { $this->bloqueJusquau = $bloqueJusquau; return $this; }
    public function __toString(): string { return $this->prenom . ' ' . $this->nom; }
}