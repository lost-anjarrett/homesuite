<?php

namespace App\Entity;

use App\Repository\FreezerItemCategoryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FreezerItemCategoryRepository::class)]
#[ORM\HasLifecycleCallbacks]
class FreezerItemCategory
{
    use DefaultDatetimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    /** Validity in days */
    #[ORM\Column]
    private ?int $defaultValidity = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDefaultValidity(): ?int
    {
        return $this->defaultValidity;
    }

    public function setDefaultValidity(int $defaultValidity): static
    {
        $this->defaultValidity = $defaultValidity;

        return $this;
    }
}
