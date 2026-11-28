<?php

namespace App\Entity;

use App\Repository\DayRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DayRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['date', 'menu'], message: 'Cannot plan same day multiple times', errorPath: 'date')]
class Day implements HouseOwnedInterface
{
    use DefaultDatetimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTime $date = null;

    #[ORM\ManyToOne(targetEntity: Menu::class, inversedBy: 'days')]
    private ?Menu $menu = null;

    /** @var Collection<int, Meal> */
    #[ORM\OneToMany(targetEntity: Meal::class, mappedBy: 'day', cascade: ['persist', 'remove'])]
    #[Assert\Valid]
    private Collection $meals;

    public function __construct()
    {
        $this->meals = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTime
    {
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = \DateTime::createFromInterface($date);

        return $this;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function setMenu(?Menu $menu): static
    {
        $this->menu = $menu;

        return $this;
    }

    public function getHouse(): ?House
    {
        return $this->menu?->getHouse();
    }

    /** @return Collection<int, Meal> */
    public function getMeals(): Collection
    {
        return $this->meals;
    }

    public function addMeal(Meal $meal): static
    {
        if (!$this->meals->contains($meal)) {
            $this->meals->add($meal);
            $meal->setDay($this);
        }

        return $this;
    }

    public function removeMeal(Meal $meal): static
    {
        if ($this->meals->removeElement($meal) && $meal->getDay() === $this) {
            $meal->setDay(null);
        }

        return $this;
    }

    /**
     * A day is empty when none of its meals carries any information.
     */
    public function isEmpty(): bool
    {
        foreach ($this->meals as $meal) {
            if (!$meal->isEmpty()) {
                return false;
            }
        }

        return true;
    }
}
