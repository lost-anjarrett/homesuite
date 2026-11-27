<?php

namespace App\Entity;

use App\Repository\MealRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MealRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string')]
#[ORM\DiscriminatorMap(['breakfast' => Breakfast::class, 'lunch' => Lunch::class, 'dinner' => Dinner::class])]
abstract class Meal
{
    use DefaultDatetimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    protected ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Day::class, inversedBy: 'meals')]
    protected ?Day $day = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    protected ?User $creator = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(length: 2100, nullable: true)]
    #[Assert\Url(
        message: 'This is not a web address. Paste the link of the recipe page, e.g. https://www.marmiton.org/...',
        requireTld: true,
        tldMessage: 'This is not a web address. Paste the link of the recipe page, e.g. https://www.marmiton.org/...',
    )]
    #[Assert\Length(max: 2100)]
    private ?string $recipeUrl = null;

    abstract public function getType(): string;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCreator(): ?User
    {
        return $this->creator;
    }

    public function setCreator(?User $creator): static
    {
        $this->creator = $creator;

        return $this;
    }

    public function getDay(): ?Day
    {
        return $this->day;
    }

    public function setDay(?Day $day): static
    {
        $this->day = $day;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getRecipeUrl(): ?string
    {
        return $this->recipeUrl;
    }

    public function setRecipeUrl(?string $recipeUrl): static
    {
        $this->recipeUrl = $recipeUrl;

        return $this;
    }

    public function isEmpty(): bool
    {
        return trim((string) $this->description) === ''
            && trim((string) $this->notes) === ''
            && trim((string) $this->recipeUrl) === '';
    }
}
