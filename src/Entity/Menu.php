<?php

namespace App\Entity;

use App\Repository\MenuRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MenuRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Menu implements HouseOwnedInterface
{
    use DefaultDatetimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // No cascade here: deleting a menu must never delete its house.
    #[ORM\OneToOne(targetEntity: House::class, inversedBy: 'menu')]
    #[ORM\JoinColumn(nullable: false)]
    private ?House $house = null;

    /** @var Collection<int, Day> */
    #[ORM\OneToMany(targetEntity: Day::class, mappedBy: 'menu')]
    private Collection $days;

    public function __construct()
    {
        $this->days = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getHouse(): ?House
    {
        return $this->house;
    }

    public function setHouse(House $house): static
    {
        $this->house = $house;

        return $this;
    }

    /**
     * Days planned between $startFrom and $startFrom + 7 days (inclusive).
     *
     * @return Collection<int, Day>
     */
    public function getPlannedDays(\DateTimeInterface $startFrom): Collection
    {
        $start = \DateTime::createFromInterface($startFrom);
        $criteria = Criteria::create()
            ->where(Criteria::expr()->gte('date', $start))
            ->andWhere(Criteria::expr()->lte('date', (clone $start)->modify('+7 days')));

        return $this->days->matching($criteria);
    }

    public function addDay(Day $day): static
    {
        if (!$this->days->contains($day)) {
            $this->days->add($day);
            $day->setMenu($this);
        }

        return $this;
    }
}
