<?php

namespace App\Entity;

use App\Repository\FreezerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: FreezerRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Freezer implements HouseOwnedInterface
{
    use DefaultDatetimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    #[ORM\ManyToOne(targetEntity: House::class, inversedBy: 'freezers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?House $house = null;

    /** @var Collection<int, FreezerItem> */
    #[ORM\OneToMany(targetEntity: FreezerItem::class, mappedBy: 'freezer')]
    private Collection $items;

    public function __construct()
    {
        $this->items = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getHouse(): ?House
    {
        return $this->house;
    }

    public function setHouse(?House $house): static
    {
        $this->house = $house;

        return $this;
    }

    /** @return Collection<int, FreezerItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Items still in the freezer, soonest expiry first.
     *
     * @return Collection<int, FreezerItem>
     */
    public function getActualItems(): Collection
    {
        $criteria = Criteria::create()
            ->where(Criteria::expr()->isNull('dateRemoval'))
            ->orderBy(['dateExpiry' => Order::Ascending]);

        return $this->items->matching($criteria);
    }

    public function addItem(FreezerItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setFreezer($this);
        }

        return $this;
    }

    public function removeItem(FreezerItem $item): static
    {
        if ($this->items->removeElement($item) && $item->getFreezer() === $this) {
            $item->setFreezer(null);
        }

        return $this;
    }
}
