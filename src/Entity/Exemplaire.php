<?php

namespace App\Entity;

use App\Enum\StatutExemplaire;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Exemplaire
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $siteOrigine = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $siteActuel = null;

    #[ORM\Column(length: 30, unique: true)]
    private string $codeBarre = '';

    #[ORM\Column(length: 20, enumType: StatutExemplaire::class)]
    private StatutExemplaire $statut = StatutExemplaire::DISPONIBLE;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    public function getId(): ?int { return $this->id; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $edition): static { $this->edition = $edition; return $this; }
    public function getSiteOrigine(): ?Site { return $this->siteOrigine; }
    public function setSiteOrigine(?Site $siteOrigine): static { $this->siteOrigine = $siteOrigine; return $this; }
    public function getSiteActuel(): ?Site { return $this->siteActuel; }
    public function setSiteActuel(?Site $siteActuel): static { $this->siteActuel = $siteActuel; return $this; }
    public function getCodeBarre(): string { return $this->codeBarre; }
    public function setCodeBarre(string $codeBarre): static { $this->codeBarre = $codeBarre; return $this; }
    public function getStatut(): StatutExemplaire { return $this->statut; }
    public function setStatut(StatutExemplaire $statut): static { $this->statut = $statut; return $this; }
    public function getVersion(): int { return $this->version; }
    public function __toString(): string { return $this->codeBarre; }
}