<?php

namespace App\Entity;

use App\Enum\TypeDocument;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Edition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Oeuvre $oeuvre = null;

    #[ORM\Column(length: 13, unique: true, nullable: true)]
    private ?string $isbn = null;

    #[ORM\Column(length: 20, enumType: TypeDocument::class)]
    private TypeDocument $type = TypeDocument::LIVRE;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $editeur = null;

    #[ORM\Column(nullable: true)]
    private ?int $anneePublication = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $couvertureUrl = null;

    public function getId(): ?int { return $this->id; }
    public function getOeuvre(): ?Oeuvre { return $this->oeuvre; }
    public function setOeuvre(?Oeuvre $oeuvre): static { $this->oeuvre = $oeuvre; return $this; }
    public function getIsbn(): ?string { return $this->isbn; }
    public function setIsbn(?string $isbn): static { $this->isbn = $isbn; return $this; }
    public function getType(): TypeDocument { return $this->type; }
    public function setType(TypeDocument $type): static { $this->type = $type; return $this; }
    public function getEditeur(): ?string { return $this->editeur; }
    public function setEditeur(?string $editeur): static { $this->editeur = $editeur; return $this; }
    public function getAnneePublication(): ?int { return $this->anneePublication; }
    public function setAnneePublication(?int $anneePublication): static { $this->anneePublication = $anneePublication; return $this; }
    public function getCouvertureUrl(): ?string { return $this->couvertureUrl; }
    public function setCouvertureUrl(?string $couvertureUrl): static { $this->couvertureUrl = $couvertureUrl; return $this; }
    public function __toString(): string { return ($this->oeuvre?->getTitre() ?? 'Édition') . ' (' . $this->type->value . ')'; }
}