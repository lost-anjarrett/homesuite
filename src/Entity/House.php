<?php

namespace App\Entity;

use App\Repository\HouseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: HouseRepository::class)]
#[ORM\HasLifecycleCallbacks]
class House implements HouseOwnedInterface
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

    #[ORM\OneToOne(targetEntity: Menu::class, mappedBy: 'house', cascade: ['persist', 'remove'])]
    private ?Menu $menu = null;

    /** @var Collection<int, Freezer> */
    #[ORM\OneToMany(targetEntity: Freezer::class, mappedBy: 'house')]
    private Collection $freezers;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'house')]
    private Collection $habitants;

    /** Manages the members: invites, removes, hands over ownership */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $owner = null;

    public function __construct()
    {
        $this->freezers = new ArrayCollection();
        $this->habitants = new ArrayCollection();
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner !== null && $this->owner->getId() === $user->getId();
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
        return $this;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function setMenu(Menu $menu): static
    {
        $this->menu = $menu;
        if ($menu->getHouse() !== $this) {
            $menu->setHouse($this);
        }

        return $this;
    }

    /** @return Collection<int, Freezer> */
    public function getFreezers(): Collection
    {
        return $this->freezers;
    }

    public function addFreezer(Freezer $freezer): static
    {
        if (!$this->freezers->contains($freezer)) {
            $this->freezers->add($freezer);
            $freezer->setHouse($this);
        }

        return $this;
    }

    public function removeFreezer(Freezer $freezer): static
    {
        $this->freezers->removeElement($freezer);

        return $this;
    }

    /** @return Collection<int, User> */
    public function getHabitants(): Collection
    {
        return $this->habitants;
    }

    public function addHabitant(User $habitant): static
    {
        if (!$this->habitants->contains($habitant)) {
            $this->habitants->add($habitant);
            $habitant->setHouse($this);
        }

        return $this;
    }

    public function removeHabitant(User $habitant): static
    {
        if ($this->habitants->removeElement($habitant) && $habitant->getHouse() === $this) {
            $habitant->setHouse(null);
        }

        return $this;
    }
}
