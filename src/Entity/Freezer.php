<?php

namespace App\Entity;

use App\Repository\FreezerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A physical freezer of the house, made of racks.
 */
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

    /** @var Collection<int, Rack> */
    #[ORM\OneToMany(targetEntity: Rack::class, mappedBy: 'freezer', cascade: ['persist'])]
    // SortDirection: PHP 8.6 enum, provided by symfony/polyfill-php86 until then
    #[ORM\OrderBy(['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $racks;

    public function __construct()
    {
        $this->racks = new ArrayCollection();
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

    /** @return Collection<int, Rack> */
    public function getRacks(): Collection
    {
        return $this->racks;
    }

    public function addRack(Rack $rack): static
    {
        if (!$this->racks->contains($rack)) {
            $rack->setPosition(\count($this->racks));
            $this->racks->add($rack);
            $rack->setFreezer($this);
        }

        return $this;
    }

    public function removeRack(Rack $rack): static
    {
        $this->racks->removeElement($rack);

        return $this;
    }

    /**
     * Items still in the freezer, all racks together.
     *
     * @return list<FreezerItem>
     */
    public function getActualItems(): array
    {
        $items = [];
        foreach ($this->racks as $rack) {
            array_push($items, ...$rack->getActualItems());
        }
        usort($items, static fn (FreezerItem $a, FreezerItem $b) => $a->getDateExpiry() <=> $b->getDateExpiry());

        return $items;
    }

    /**
     * Items to eat soon or already expired, all racks together.
     *
     * @return list<FreezerItem>
     */
    public function getItemsToEatSoon(): array
    {
        return array_values(array_filter(
            $this->getActualItems(),
            static fn (FreezerItem $item) => $item->expiresSoon() || $item->hasExpired(),
        ));
    }
}
