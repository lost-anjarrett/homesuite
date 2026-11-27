<?php

namespace App\Entity;

use App\Repository\RackRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One rack (drawer, shelf) of a freezer. Items always sit in a rack.
 */
#[ORM\Entity(repositoryClass: RackRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Rack implements HouseOwnedInterface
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

    /** Display order inside the freezer, from 0 */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    #[ORM\ManyToOne(targetEntity: Freezer::class, inversedBy: 'racks')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Freezer $freezer = null;

    /** @var Collection<int, FreezerItem> */
    #[ORM\OneToMany(targetEntity: FreezerItem::class, mappedBy: 'rack')]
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getFreezer(): ?Freezer
    {
        return $this->freezer;
    }

    public function setFreezer(?Freezer $freezer): static
    {
        $this->freezer = $freezer;

        return $this;
    }

    public function getHouse(): ?House
    {
        return $this->freezer?->getHouse();
    }

    /** @return Collection<int, FreezerItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Items still in the rack, soonest expiry first.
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
            $item->setRack($this);
        }

        return $this;
    }
}
